<?php

/**
 * =======================================
 * ###################################
 * MagnusBilling
 *
 * @package MagnusBilling
 * @author Adilson Leffa Magnus.
 * @copyright Copyright (C) 2005 - 2023 MagnusSolution. All rights reserved.
 * ###################################
 *
 * This software is released under the terms of the GNU Lesser General Public License v2.1
 * A copy of which is available from http://www.gnu.org/copyleft/lesser.html
 *
 * Please submit bug reports, patches, etc to https://github.com/magnusbilling/mbilling/issues
 * =======================================
 * Magnusbilling.com <info@magnusbilling.com>
 *
 */
class MassiveCallCommand extends ConsoleCommand
{
    public function run($args)
    {
        Yii::app()->db->setActive(true);
        $q = new CampaignQueue(Yii::app()->db->getPdoInstance());
        $config = LoadConfig::getConfig();
        if ($args) {
            throw new InvalidArgumentException('Use the campaign dashboard to start individual runs.');
        }
        $end = time() + 59;
        $lastScan = 0;
        $next = [];
        do {
            $busy = false;
            if (time() - $lastScan >= 5) {
                $lastScan = time();
                $q->locked(function () use ($q) {
                    $this->reconcile($q);
                }, 0, 0);
            }
            $ids = $q->sql("SELECT id,id_user FROM pkg_campaign WHERE status=1 AND type=1 AND frequency>0
                AND (voice_mode<>'manual' OR EXISTS
                (SELECT 1 FROM pkg_campaign_run WHERE id_campaign=pkg_campaign.id AND status IN ('queued','running')))")->fetchAll(PDO::FETCH_KEY_PAIR);
            foreach ($ids as $id=>$owner) {
                if (($next[$id] ?? 0) > microtime(true)) {
                    $busy = true;
                    continue;
                }
                try {
                    $delay = $q->locked(function () use ($q,$id,$config,$owner) {
                        $c = Campaign::model()->findByPk($id);
                        if (!$c || (int)$owner !== (int)$c->id_user || !CampaignQueue::open($c,time())) {
                            return 0;
                        }
                        $run = $q->start($c,true);
                        if (!$run) {
                            return 0;
                        }
                        try {
                            return $this->dispatch($q,$c,$run,$config);
                        } catch (Throwable $e) {
                            $q->sql("UPDATE pkg_campaign_run SET status='paused', paused_at=NOW(),last_error=? WHERE id=?",
                                $e instanceof DomainException ? $e->getMessage() : 'Dispatch error. Review worker log.', $run);
                            throw $e;
                        }
                    }, $owner, 0);
                    if ($delay > 0) {
                        $busy = true;
                        $next[$id] = microtime(true) + $delay;
                    }
                } catch (Throwable $e) {
                    error_log("Campaign $id: " . $e->getMessage());
                }
            }
            if ($busy) {
                usleep(250000);
            } else {
                // Keep the minute cron worker available without rescanning idle campaigns.
                while (time() < $end) {
                    sleep(2);
                    if ($q->sql("SELECT 1 FROM pkg_campaign_run WHERE status IN ('queued','running') OR active_count>0 LIMIT 1")->fetchColumn()) {
                        break;
                    }
                }
            }
        } while (time() < $end);
    }

    private function dispatch($q,$campaign,$run,$config)
    {
        $user = $campaign->idUser;
        $id_user = (int)$campaign->id_user;

        if (!$user || (int)$user->active !== 1 || !UserCreditManager::checkGlobalCredit($id_user)) {
            throw new DomainException('Account inactive or insufficient credit.');
        }
        // A limit stops new dispatches based on settled charges. Never truncate an active call.
        if ($q->sql("SELECT 1 FROM pkg_campaign_run WHERE id=? AND voice_budget>0
            AND voice_spent>=voice_budget", $run)->fetchColumn()) {
            throw new DomainException('Run spending threshold reached. Stop the run to start a new budget.');
        }
        $sip = $q->origin($id_user,$campaign->voice_sip_id,$campaign->callerid,$run);
        $id_plan = (int)$user->id_plan;
        if ($id_plan < 1) {
            throw new DomainException('The campaign owner needs a billing plan.');
        }
        $id_agent = (int)$user->id_user;
        $id_plan_agent = 0;
        if ($id_agent > 1) {
            $id_plan_agent = $id_plan;
            $id_plan = (int)User::model()->findByPk($id_agent)->id_plan;
        }
        $frequency = (int)$campaign->frequency;
        $limit = (int)($config['global']['campaign_user_limit'] ?? 0);
        $cap = (int)$campaign->max_frequency;
        $frequency = min($frequency,$cap > 0 ? $cap : $frequency,$limit > 0 ? $limit : $frequency);
        if ((int)$campaign->enable_max_call === 1 && $campaign->secondusedreal <= 0) {
            throw new DomainException('Campaign completion limit reached.');
        }
        $q->sql("UPDATE pkg_campaign_run SET status='running',last_error='' WHERE id=? AND status='queued'", $run);
        $stats = $q->sql("SELECT COUNT(*) perUser,SUM(run_id=?) perRun,
            SUM(dispatched>NOW()-INTERVAL 1 SECOND) cps,MAX(IF(run_id=?,UNIX_TIMESTAMP(dispatched),0)) latest
            FROM pkg_campaign_run_contact WHERE user_id=? AND dispatched>NOW()-INTERVAL 60 SECOND", $run,$run,$id_user)->fetch(PDO::FETCH_OBJ);
        if ($stats->perRun >= $frequency || ($limit > 0 && $stats->perUser >= $limit)) {
            return 0;
        }
        if ($stats->latest && $frequency <= 60 && time() < $stats->latest + 60/$frequency) {
            return 1;
        }
        if ($user->cpslimit > 0 && $stats->cps >= $user->cpslimit) {
            return 1;
        }
        $active = $q->availableCapacity($id_user, $run, $campaign->voice_concurrency, $user->campaign_concurrency);
        if ($active === false) {
            return 0;
        }
        $calls = $q->sql("SELECT COUNT(*) FROM pkg_call_online WHERE id_user=?", $id_user)->fetchColumn() + $active;
        if ($user->calllimit > 0 && $calls >= $user->calllimit) {
            return 0;
        }
        if ($sip->calllimit > 0) {
            $lines = $q->sql("SELECT COUNT(*) FROM pkg_call_online WHERE id_user=? AND sip_account=?",
                $id_user,$sip->name)->fetchColumn();
            $lines += $q->sql("SELECT COUNT(*) FROM pkg_campaign_run_contact j JOIN pkg_campaign_run r ON r.id=j.run_id
                WHERE j.user_id=? AND j.state='active' AND r.voice_sip_id=?", $id_user,$sip->id)->fetchColumn();
            if ($lines >= $sip->calllimit) {
                return 0;
            }
        }
        $job = $q->next($run,$campaign->id);
        if (!$job) {
            return 0;
        }
        $phone = PhoneNumber::model()->findByPk($job->phone_id);
        $destination = Portabilidade::getDestination($job->destination, $id_plan);
        $rates = Plan::model()->searchTariff($id_plan, $destination);
        $rate = $rates[1][0] ?? null;
        if (!$rate) {
            $q->sql("UPDATE pkg_campaign_run_contact SET state='failed' WHERE id=?", $job->id);
            $q->refresh($run);
            return 1;
        }
        $order = [1=>'g.id',2=>'RAND()',3=>'price IS NULL,price'][(int)$rate['trunk_group_type']] ?? 'g.id';
        $trunk = $q->sql("SELECT t.*,(SELECT buyrate FROM pkg_rate_provider WHERE id_provider=t.id_provider
            AND id_prefix=? LIMIT 1) price FROM pkg_trunk_group_trunk g JOIN pkg_trunk t ON t.id=g.id_trunk
            WHERE g.id_trunk_group=? AND t.status=1 ORDER BY $order LIMIT 1",
            $rate['id_prefix'],$rate['id_trunk_group'])->fetch(PDO::FETCH_OBJ);
        if (!$trunk) {
            throw new DomainException('No active trunk for this route.');
        }
        if (substr($destination,0,4)==='1111') {
            $destination = substr($destination,7);
        }
        $extension = $destination;
        $remove = (string)$trunk->removeprefix;
        if (stripos($remove,'X') === 0 || strpos($destination,$remove) === 0) {
            $destination = substr($destination,strlen($remove));
        }
        $destination = $trunk->trunkprefix . $destination;
        if (file_exists(__DIR__.'/MassiveCallBeforeDial.php')) {
            include __DIR__.'/MassiveCallBeforeDial.php';
        }
        $token = bin2hex(random_bytes(12));
        $endpoint = strcasecmp($trunk->providertech, 'pjsip') === 0
            ? 'mbcast-' . $trunk->trunkcode : $trunk->trunkcode;
        $call = AsteriskAccess::buildCallFile([
            // Start the outgoing offer with G.711 for campaign prompt playback.
            'Codecs'=>'!all,alaw,ulaw',
            'Channel'=>"$trunk->providertech/$destination@$endpoint",
            'Callerid'=>$sip->callerid,'Account'=>'MC!'.$campaign->name.'!'.$phone->id,
            'Context'=>'billing','Extension'=>$extension,'Priority'=>1,'Archive'=>'yes','MaxRetries'=>0
        ],[
            'CALLED'=>$extension,'USERNAME'=>$user->username,'IDUSER'=>$id_user,
            'PHONENUMBER_ID'=>$phone->id,'PHONENUMBER_CITY'=>(string)$phone->city,
            'CAMPAIGN_ID'=>$campaign->id,'CAMPAIGN_RUN_ID'=>$run,'VOICE_TOKEN'=>$token,
            'RATE_ID'=>$rate['id_rate'],'TRUNK_ID'=>$trunk->id,'AGENT_ID'=>$id_agent,
            'AGENT_ID_PLAN'=>$id_plan_agent,'SIPDOMAIN'=>$config['global']['ip_servers']
        ]);
        // Persist the claim before handing anything to Asterisk. Never replay an ambiguous handoff.
        $claim = $q->sql("UPDATE pkg_campaign_run_contact j JOIN pkg_campaign_run r ON r.id=j.run_id
            SET r.active_count=r.active_count+1,r.queued_count=r.queued_count+1,
            r.retry_count=r.retry_count+?,j.state='active',j.attempts=j.attempts+1,j.dispatched=NOW(),
            j.token=?,j.voice_plan=?,j.voice_trunk=?,j.voice_prefix=? WHERE j.id=? AND j.state='pending'
            AND r.status='running' AND (r.voice_budget=0 OR r.voice_spent<r.voice_budget)",
            (int)($job->attempts>0),$token,$id_plan,$trunk->id,$rate['id_prefix'],$job->id);
        if (!$claim->rowCount()) {
            return 0;
        }
        $q->sql("INSERT INTO pkg_campaign_report(id_campaign,id_phonenumber,id_user,id_trunk,unix_timestamp,id_campaign_run)
            VALUES(?,?,?,?,UNIX_TIMESTAMP(),?)",$campaign->id,$phone->id,$id_user,$trunk->id,$run);
        $file = AsteriskAccess::generateCallFile($call,0);
        $q->sql('UPDATE pkg_campaign_run_contact SET spool=? WHERE token=?',$file,$token);
        return 60/$frequency;
    }

    private function reconcile($q)
    {
        foreach ($q->sql("SELECT r.id,r.id_user FROM pkg_campaign_run r WHERE r.active_count>0
            AND r.active_count<>(SELECT COUNT(*) FROM pkg_campaign_run_contact j WHERE j.run_id=r.id AND j.state='active')
            ")->fetchAll(PDO::FETCH_KEY_PAIR) as $run=>$owner) {
            $q->locked(function () use ($q,$run) { $q->refresh($run); }, $owner, 0);
        }
        // A worker may have crashed after the claim but before persisting the file name.
        // Hold the run for reconciliation. An unknown outcome is never safe to retry.
        $q->sql("UPDATE pkg_campaign_run r JOIN pkg_campaign_run_contact j ON j.run_id=r.id
            SET r.status='paused', r.paused_at=NOW(), r.last_error='Unknown dispatch outcome. Review Asterisk before resuming.'
            WHERE r.status IN ('running','queued') AND j.state='active' AND j.spool IS NULL
            AND j.dispatched < NOW()-INTERVAL 1 MINUTE");
        $rows = $q->sql("SELECT j.user_id,j.id,j.token,j.spool,j.run_id,UNIX_TIMESTAMP(j.dispatched) started FROM pkg_campaign_run_contact j
            WHERE state='active' AND spool IS NOT NULL")->fetchAll(PDO::FETCH_OBJ);
        foreach ($rows as $row) {
            $path = '/var/spool/asterisk/outgoing_done/'.basename($row->spool);
            $data = is_readable($path) ? file_get_contents($path) : false;
            if ($data && strpos($data,'VOICE_TOKEN='.$row->token) !== false && preg_match('/^Status: (Expired|Failed)\s*$/mi',$data)) {
                $q->locked(function () use ($q,$row) { $q->failed($row->token); }, $row->user_id, 0);
            } elseif (time() - $row->started > 7200) {
                $q->sql("UPDATE pkg_campaign_run SET status='paused',paused_at=NOW(),last_error='Missing call result. Review Asterisk.'
                    WHERE id=? AND status='running'", $row->run_id);
            }
        }
    }
}
