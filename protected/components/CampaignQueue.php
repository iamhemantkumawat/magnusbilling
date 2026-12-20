<?php
/** Durable voice runs. All workers and web controls share the database lock. */
final class CampaignQueue
{
    private $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    public function sql($query, ...$args)
    {
        $stmt = $this->db->prepare($query);
        $stmt->execute($args);
        return $stmt;
    }

    public function locked($callback, $owner = 0, $timeout = 5)
    {
        if (!$this->sql("SELECT GET_LOCK(CONCAT(DATABASE(),'.voice.',?), ?)", (int)$owner, (int)$timeout)->fetchColumn()) {
            if ($timeout === 0) return false;
            throw new RuntimeException('Campaign worker busy. Try again.');
        }
        try {
            return $callback();
        } finally {
            $this->sql("SELECT RELEASE_LOCK(CONCAT(DATABASE(),'.voice.',?))", (int)$owner);
        }
    }

    public static function open($c, $now)
    {
        if ((int)$c->type !== 1 || (int)$c->status !== 1 || $c->frequency < 1) {
            return false;
        }
        if ($c->voice_mode === 'manual' || $c->voice_mode === 'always') {
            return true;
        }
        $day = strtolower(date('l', $now));
        $time = date('H:i:s', $now);
        return $c->voice_mode === 'scheduled' && $c->$day && strtotime($c->startingdate) !== false
            && strtotime($c->startingdate) <= $now && $now < strtotime($c->expirationdate)
            && $c->daily_start_time <= $time && $time < $c->daily_stop_time;
    }

    // Resolve the campaign override once, then verify the same identity on every attempt.
    public function origin($owner, $sipId, $caller, $run = null)
    {
        $sip = $this->sql("SELECT id,name,callerid,calllimit FROM pkg_sip
            WHERE id=? AND id_user=? AND status=1", (int)$sipId,(int)$owner)->fetch(PDO::FETCH_OBJ);
        if (!$sip || !preg_match('/^[a-zA-Z0-9_.-]{1,40}$/D', $sip->name)) {
            throw new DomainException('Select an active outbound SIP account belonging to the campaign owner.');
        }
        $caller = trim((string)$caller);
        $sip->callerid = $caller === '' ? trim((string)$sip->callerid) : $caller;
        if (!preg_match('/^[+]?[0-9]{1,20}$/D', $sip->callerid)) {
            throw new DomainException('Enter a numeric Caller ID or set one on the SIP account.');
        }
        if ($run && !$this->sql("SELECT 1 FROM pkg_campaign_run WHERE id=? AND id_user=?
            AND voice_sip_id=? AND BINARY voice_sip_name=? AND BINARY voice_caller=?",
            $run,$owner,$sip->id,$sip->name,$sip->callerid)->fetchColumn()) {
            throw new DomainException('Outbound SIP identity changed. Stop this run and start a new one.');
        }
        return $sip;
    }

    public function start($c, $automatic = false, $book = null, $contacts = null)
    {
        $last = $this->sql("SELECT * FROM pkg_campaign_run WHERE id_campaign=? ORDER BY id DESC LIMIT 1", $c->id)->fetch(PDO::FETCH_OBJ);
        if ($last && (int)$last->id_user !== (int)$c->id_user) {
            throw new DomainException('Campaign owner changed. Create a separate campaign.');
        }
        if ($last && in_array($last->status, ['queued','running','paused'], true)) {
            if (!$automatic) {
                throw new DomainException('A run already exists. Resume it instead.');
            }
            if (!$this->sql('SELECT 1 FROM pkg_campaign_run_contact WHERE run_id=? LIMIT 1', $last->id)->fetchColumn()) {
                return 0; // Never take over a legacy run lacking an isolated contact snapshot.
            }
            return $last->status === 'paused' ? 0 : (int)$last->id;
        }
        // Never restart completed or stopped campaigns on the next cron tick.
        if ($automatic && ($last || $c->voice_mode === 'manual')) {
            return 0;
        }
        if (!self::open($c, time())) {
            throw new DomainException('Check campaign status, frequency and schedule.');
        }
        if ($this->sql("SELECT COUNT(*) FROM pkg_campaign_run_contact j JOIN pkg_campaign_run r ON r.id=j.run_id
            WHERE r.id_campaign=? AND j.state='active'", $c->id)->fetchColumn()) {
            throw new DomainException('Wait for in-flight calls to finish.');
        }
        $sip = $this->origin($c->id_user, $c->voice_sip_id, $c->callerid);
        $this->db->beginTransaction();
        try {
            $this->sql("INSERT INTO pkg_campaign_run(id_campaign,id_user,status,started_at,last_error,
                voice_sip_id,voice_sip_name,voice_caller,voice_budget)
                VALUES(?,?,'queued',NOW(),'',?,?,?,?)", $c->id,$c->id_user,$sip->id,$sip->name,$sip->callerid,$c->voice_budget);
            $id = (int)$this->db->lastInsertId();
            if ($contacts !== null) {
                // Reuse only the last CSV snapshot for this campaign. Lock and
                // compare every row so a renamed, edited or disabled list stays untouched.
                $book = $last && $last->quick_csv_book
                    ? $this->matchingBook($last, $contacts) : null;
                if (!$book) {
                    $this->sql("INSERT INTO pkg_phonebook(id_user,name,status) VALUES(?,?,1)", $c->id_user, 'Quick run ' . $id);
                    $book = (int)$this->db->lastInsertId();
                    foreach (array_chunk($contacts, 250) as $batch) {
                        $values = [];
                        foreach ($batch as $contact) {
                            array_push($values, $book, $contact['number'], $contact['name']);
                        }
                        $this->sql("INSERT INTO pkg_phonenumber(id_phonebook,number,name,voice_consent,status) VALUES "
                            . implode(',', array_fill(0, count($batch), '(?,?,?,1,1)')), ...$values);
                    }
                }
                $this->sql('UPDATE pkg_campaign_run SET quick_csv_book=? WHERE id=?', $book,$id);
            }
            $this->sql("INSERT INTO pkg_campaign_run_contact(run_id,user_id,run_phonebook,phone_id,destination)
                SELECT ?,?,?,phone_id,destination FROM (" . self::candidates() . ") voice_candidates
                WHERE " . self::permitted(), $id,$c->id_user,$book,$book,$c->id,$book,$c->id_user);
            $count = $this->sql("SELECT COUNT(*) FROM pkg_campaign_run_contact WHERE run_id=?", $id)->fetchColumn();
            if (!$count) {
                throw new DomainException('No eligible contacts with recorded consent.');
            }
            $this->sql('UPDATE pkg_campaign_run SET remaining_count=?,total_numbers=? WHERE id=?', $count,$count,$id);
            $this->db->commit();
            return $id;
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    private function matchingBook($last, $contacts)
    {
        $book = (int)$last->quick_csv_book;
        if (!$this->sql("SELECT id FROM pkg_phonebook WHERE id=? AND id_user=? AND status=1
            AND BINARY name=CONCAT('Quick run ',(SELECT MIN(id) FROM pkg_campaign_run
                WHERE id_campaign=? AND id_user=? AND quick_csv_book=?)) FOR UPDATE",
            $book,$last->id_user,$last->id_campaign,$last->id_user,$book)->fetchColumn()) {
            return null;
        }
        $rows = $this->sql("SELECT number,name,(status=1 AND voice_consent=1 AND creationdate<=NOW()) valid
            FROM pkg_phonenumber WHERE id_phonebook=? ORDER BY id FOR UPDATE", $book);
        foreach ($contacts as $contact) {
            $row = $rows->fetch(PDO::FETCH_ASSOC);
            if (!$row || !$row['valid'] || $row['number'] !== $contact['number'] || $row['name'] !== $contact['name']) {
                return null;
            }
        }
        return $rows->fetch() ? null : $book;
    }

    private static function candidates()
    {
        return "SELECT MIN(p.id) phone_id,b.id_user user_id,TRIM(LEADING '+' FROM p.number) destination
            FROM pkg_phonenumber p JOIN pkg_phonebook b ON b.id=p.id_phonebook
            WHERE ((? IS NULL AND EXISTS (SELECT 1 FROM pkg_campaign_phonebook cp
                WHERE cp.id_phonebook=b.id AND cp.id_campaign=?)) OR b.id=?)
            AND b.id_user=? AND b.status=1 AND p.status=1 AND p.creationdate<=NOW()
            AND p.voice_consent=1 AND p.number REGEXP '^[+]?[1-9][0-9]{6,14}$'
            GROUP BY b.id_user,TRIM(LEADING '+' FROM p.number)";
    }

    // The same exclusion checks apply to previews, snapshots and live dispatch.
    private static function exclusion()
    {
        return "CASE WHEN EXISTS (SELECT 1 FROM pkg_voice_suppression sup WHERE sup.id_user=voice_candidates.user_id AND sup.destination=voice_candidates.destination)
            OR EXISTS (SELECT 1 FROM pkg_phonenumber o FORCE INDEX (voice_opted_out) JOIN pkg_phonebook ob ON ob.id=o.id_phonebook
                WHERE ob.id_user=voice_candidates.user_id AND o.voice_consent=2 AND TRIM(LEADING '+' FROM o.number)=voice_candidates.destination)
            THEN 'optedOut' WHEN EXISTS (SELECT 1 FROM pkg_campaign_restrict_phone x WHERE TRIM(LEADING '+' FROM x.number)=voice_candidates.destination)
            OR EXISTS (SELECT 1 FROM pkg_restrict_phone x WHERE x.id_user IN (0,voice_candidates.user_id) AND TRIM(LEADING '+' FROM x.number)=voice_candidates.destination)
            THEN 'restricted' ELSE 'ready' END";
    }

    private static function permitted()
    {
        return '(' . self::exclusion() . ")='ready'";
    }

    public function preview($campaign, $book, $contacts, $duplicates = 0)
    {
        $owner = (int)$campaign->id_user;
        $rows = [];
        $counts = ['duplicate'=>$duplicates,'invalid'=>0,'inactive'=>0,'missingConsent'=>0,
            'optedOut'=>0,'restricted'=>0,'ready'=>0];
        if ($contacts !== null) {
            $input = count($contacts) + $duplicates;
            foreach (array_chunk($contacts, 250) as $chunk) {
                $source = implode(' UNION ALL ', array_fill(0,count($chunk),
                    "SELECT $owner user_id,CAST(? AS CHAR) destination"));
                $reasons = $this->sql("SELECT destination,".self::exclusion()." FROM ($source) voice_candidates",
                    ...array_column($chunk,'number'))->fetchAll(PDO::FETCH_KEY_PAIR);
                foreach ($chunk as $contact) {
                    $reason = $reasons[$contact['number']];
                    $counts[$reason]++;
                    if ($reason === 'ready' && count($rows)<100) $rows[] = $contact;
                }
            }
        } else {
            $input = 0;
            $raw = $this->sql("SELECT CASE
                WHEN p.number IS NULL OR p.number NOT REGEXP '^[+]?[1-9][0-9]{6,14}$' THEN 'invalid'
                WHEN p.voice_consent=2 THEN 'optedOut'
                WHEN COALESCE(p.voice_consent,0)<>1 THEN 'missingConsent'
                WHEN COALESCE(p.status,0)<>1 OR p.creationdate IS NULL OR p.creationdate>NOW() THEN 'inactive'
                ELSE 'duplicate' END reason,COUNT(*) n FROM pkg_phonenumber p JOIN pkg_phonebook b
                ON b.id=p.id_phonebook WHERE b.id=? AND b.id_user=? AND b.status=1 GROUP BY reason",$book,$owner);
            foreach ($raw as $group) {
                $counts[$group['reason']] += (int)$group['n'];
                $input += (int)$group['n'];
            }
            $args = [$book,$campaign->id,$book,$owner];
            $from = " FROM (".self::candidates().") voice_candidates JOIN pkg_phonenumber n
                ON n.id=phone_id WHERE ".self::permitted();
            // Each unique candidate consumes one valid row. The rest are duplicates.
            $groups = $this->sql("SELECT ".self::exclusion()." reason,COUNT(*) n FROM ("
                .self::candidates().") voice_candidates GROUP BY reason",...$args);
            foreach ($groups as $group) {
                $counts[$group['reason']] += (int)$group['n'];
                $counts['duplicate'] -= (int)$group['n'];
            }
            $counts['duplicate'] = max(0,$counts['duplicate']);
            $rows = $this->sql("SELECT destination AS number,n.name".$from." ORDER BY phone_id LIMIT 100",
                ...$args)->fetchAll(PDO::FETCH_ASSOC);
        }
        $total = $counts['ready'];
        return ['success'=>true,'counts'=>$counts,'total'=>$total,'input'=>$input,'excluded'=>max(0,$input-$total),
            'rows'=>$rows];
    }

    // Recheck list membership, consent and account-wide opt-outs immediately before every attempt.
    private static function eligible()
    {
        return "EXISTS (SELECT 1 FROM pkg_phonenumber p JOIN pkg_phonebook b ON b.id=p.id_phonebook
            WHERE ((run_phonebook IS NULL AND EXISTS (SELECT 1 FROM pkg_campaign_phonebook cp
                WHERE cp.id_phonebook=b.id AND cp.id_campaign=?)) OR b.id=run_phonebook)
            AND b.id_user=user_id AND b.status=1 AND p.id=phone_id
            AND TRIM(LEADING '+' FROM p.number)=destination AND p.status=1 AND p.voice_consent=1)" . " AND " . self::permitted();
    }

    // Called under the same database lock as the claim. Count paused/draining runs too.
    public function availableCapacity($owner, $run, $campaignLimit, $userLimit)
    {
        $counts = $this->sql("SELECT COUNT(*) total, COALESCE(SUM(run_id=?),0) current_run
            FROM pkg_campaign_run_contact WHERE user_id=? AND state='active'", $run, $owner)->fetch(PDO::FETCH_OBJ);
        if ($counts->total >= (int)$userLimit || $counts->current_run >= (int)$campaignLimit) {
            return false;
        }
        return (int)$counts->total;
    }

    public function next($run, $campaign)
    {
        $row = $this->sql("SELECT *,(" . self::eligible() . ") AS allowed FROM pkg_campaign_run_contact voice_candidates
            WHERE run_id=? AND state='pending' AND due<=NOW() ORDER BY due,id LIMIT 1", $campaign,$run)->fetch(PDO::FETCH_OBJ);
        if ($row && !$row->allowed) {
            $this->sql("UPDATE pkg_campaign_run_contact SET state='excluded' WHERE id=?", $row->id);
            $this->refresh($run);
            return false;
        }
        return $row;
    }

    public function refresh($run)
    {
        $this->sql("UPDATE pkg_campaign_run r JOIN (SELECT run_id,SUM(state='active') live,
            SUM(state='cancelled') cancelled,SUM(state IN ('pending','active')) remaining,SUM(attempts) sent,SUM(GREATEST(attempts-1,0)) retries,
            SUM(state='answered') answered,SUM(state='failed') failed FROM pkg_campaign_run_contact
            WHERE run_id=? GROUP BY run_id) t ON t.run_id=r.id SET r.active_count=t.live,r.queued_count=t.sent,
            r.retry_count=t.retries,r.answered_count=t.answered,r.failed_count=t.failed,
            r.cancelled_count=t.cancelled,r.remaining_count=t.remaining,r.completed_at=IF(t.remaining=0,COALESCE(r.completed_at,NOW()),r.completed_at),
            r.status=IF(t.remaining=0 AND r.status IN ('running','queued','paused'),'completed',r.status)", $run);
    }

    public function transition($id, $status)
    {
        $allowed = ['paused'=>['queued','running'], 'running'=>['paused'], 'stopped'=>['queued','running','paused']];
        $from = $this->sql('SELECT status FROM pkg_campaign_run WHERE id=?',$id)->fetchColumn();
        if (!in_array($from,$allowed[$status] ?? [],true)) {
            return false;
        }
        $now = date('Y-m-d H:i:s');
        $this->sql("UPDATE pkg_campaign_run SET status=?,paused_at=?,stopped_at=?,completed_at=?,last_error='' WHERE id=?",
            $status,$status === 'paused' ? $now : null,$status === 'stopped' ? $now : null,$status === 'stopped' ? $now : null,$id);
        if ($status === 'stopped') {
            $this->sql("UPDATE pkg_campaign_run_contact SET state='cancelled' WHERE run_id=? AND state='pending'", $id);
        }
        $this->refresh($id);
        return true;
    }

    public function failed($token)
    {
        $this->db->beginTransaction();
        try {
            $j = $this->sql("SELECT j.*,r.id_campaign,r.status,r.voice_caller,r.voice_sip_name,c.voice_interval,c.voice_retries
                FROM pkg_campaign_run_contact j JOIN pkg_campaign_run r ON r.id=j.run_id
                JOIN pkg_campaign c ON c.id=r.id_campaign WHERE j.token=? AND j.state='active' FOR UPDATE",
                $token)->fetch(PDO::FETCH_OBJ);
            if ($j) {
                // An expired call file has no reliable SIP response code. Keep hangupcause NULL.
                $this->sql("INSERT INTO pkg_cdr_failed(id_user,id_plan,id_trunk,id_prefix,id_campaign,id_campaign_run,
                    uniqueid,starttime,calledstation,sipiax,src,callerid,terminatecauseid)
                    VALUES(?,?,?,?,?,?,?,?,?,5,?,?,0)", $j->user_id,$j->voice_plan,$j->voice_trunk,$j->voice_prefix,
                    $j->id_campaign,$j->run_id,$token,$j->dispatched,$j->destination,$j->voice_sip_name,$j->voice_caller);
                $retry = $j->attempts <= min(5,$j->voice_retries) && in_array($j->status,['running','paused'],true);
                $this->sql("UPDATE pkg_campaign_run_contact SET state=?,due=DATE_ADD(NOW(),INTERVAL ? MINUTE)
                    WHERE id=?", $retry ? 'pending' : 'failed',max(1,(int)$j->voice_interval),$j->id);
                $this->refresh($j->run_id);
            }
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
}
