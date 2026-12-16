<?php
// CLI only. Uses empty, connection-local copies of MB8 tables and a fake call-file writer.
if (PHP_SAPI !== 'cli') { exit; }
require __DIR__.'/../../protected/components/CampaignQueue.php';
class ConsoleCommand {}
require __DIR__.'/../../protected/commands/MassiveCallCommand.php';
function check($condition, $message) {
    if (!$condition) throw new Exception($message);
    echo "PASS $message\n";
}
class PhoneNumber {
    static function model() { return new self; }
    function findByPk($id) { return (object)['id'=>$id,'city'=>'']; }
}
class Portabilidade { static function getDestination($d,$p) { return $d; } }
class Plan {
    static function model() { return new self; }
    static $plan;
    function searchTariff($p,$d) {
        self::$plan=$p;
        return [null,[['id_rate'=>11,'id_prefix'=>1,'id_trunk_group'=>1,'trunk_group_type'=>1]]];
    }
}
class UserCreditManager {
    static $credit = true;
    static function checkGlobalCredit($u) { return self::$credit; }
}
class AsteriskAccess {
    static $headers;
    static $calls=[];
    static function buildCallFile($headers,$vars) { self::$headers=$headers; return $vars; }
    static function generateCallFile($call,$delay) { self::$calls[]=$call; return 'mock.call'; }
}
$db = new PDO('mysql:dbname=mbilling_test_voice;host=localhost','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$q = new CampaignQueue($db);
foreach (explode(' ','campaign campaign_run campaign_report campaign_phonebook phonebook phonenumber campaign_restrict_phone restrict_phone call_online cdr_failed') as $table) {
    $db->exec("CREATE TEMPORARY TABLE pkg_$table LIKE mbilling.pkg_$table");
}
$source = file_get_contents(__DIR__.'/../../protected/commands/UpdateMysqlCommand.php');
preg_match('/CREATE TABLE IF NOT EXISTS pkg_campaign_run_contact .*?ENGINE=InnoDB/s',$source,$m);
$db->exec(str_replace('CREATE TABLE IF NOT EXISTS','CREATE TEMPORARY TABLE',$m[0]));
preg_match_all('/ALTER TABLE pkg_\w+ ADD (?:voice_\w+|remaining_count|run_phonebook) [^"]+/',$source,$m);
foreach ($m[0] as $ddl) {
    preg_match('/ALTER TABLE (pkg_\w+) ADD (\w+)/',$ddl,$column);
    if (!$db->query("SHOW COLUMNS FROM $column[1] LIKE '$column[2]'")->fetchColumn()) {
        $db->exec($ddl);
    }
}
$db->exec("CREATE TEMPORARY TABLE pkg_sip AS SELECT 7 id,1 id_user,1 status,'extension-7' name,'12025550100' callerid,2 calllimit");
$db->exec("ALTER TABLE pkg_sip MODIFY callerid VARCHAR(40)");
$db->exec("CREATE TEMPORARY TABLE pkg_trunk AS SELECT 1 id,1 status,1 id_provider,'TEST' trunkcode,'PJSIP' providertech,'' removeprefix,'' trunkprefix");
$db->exec("CREATE TEMPORARY TABLE pkg_rate_provider AS SELECT 1 id_provider,1 id_prefix,0 buyrate");
$db->exec("CREATE TEMPORARY TABLE pkg_trunk_group_trunk AS SELECT 1 id,1 id_trunk,1 id_trunk_group");
$db->exec("INSERT INTO pkg_campaign(id,id_user,name,type,status,frequency,voice_mode,voice_retries) VALUES(1,1,'test',1,1,10,'manual',1),(2,1,'test2',1,1,10,'always',0)");
$db->exec("INSERT INTO pkg_phonebook(id,id_user,name,status) VALUES(1,1,'a',1),(2,1,'b',1),(3,2,'foreign',1)");
$db->exec("INSERT INTO pkg_campaign_phonebook(id_campaign,id_phonebook) VALUES(1,1),(1,2),(1,3),(2,1)");
$db->exec("INSERT INTO pkg_phonenumber(id_phonebook,number,status,voice_consent,creationdate) VALUES
 (1,'12025550101',1,1,NOW()),(2,'+12025550101',1,1,NOW()),(1,'12025550102',1,0,NOW()),
 (1,'12025550103',1,1,NOW()),(2,'12025550103',1,2,NOW()),(3,'12025550104',1,1,NOW())");
$db->exec("UPDATE pkg_campaign SET voice_sip_id=7,callerid='+12025550117',id_plan=99");
$c=$q->sql('SELECT * FROM pkg_campaign WHERE id=1')->fetch(PDO::FETCH_OBJ);
$c->idUser=(object)['active'=>1,'campaign_concurrency'=>10,'id_user'=>0,'id_plan'=>1,'calllimit'=>1,'cpslimit'=>1,'username'=>'fake'];
$q->locked(function () use ($q,$c) {
    check(!$q->start($c,true),'manual waits for Start');
    check($q->origin(1,7,'')->callerid==='12025550100','blank uses SIP Caller ID');
    check($q->origin(1,7,'00123')->callerid==='00123','preserve leading zeroes');
    foreach ([[2,7,'123'],[1,98,'123'],[1,7,"123\n456"]] as $bad) {
        try { $q->origin(...$bad); throw new Exception('bad origin accepted'); }
        catch (DomainException $e) { check(true,'reject invalid identity'); }
    }
    $q->sql("UPDATE pkg_sip SET status=0");
    try { $q->start($c); throw new Exception('inactive SIP'); }
    catch (DomainException $e) { check(true,'inactive SIP blocked'); }
    $q->sql("UPDATE pkg_sip SET status=1");
    $id=$q->start($c);
    try { $q->origin(1,7,'12345',$id); throw new Exception('identity changed'); }
    catch (DomainException $e) { check(true,'identity frozen during run'); }
    $run=fn()=>$q->sql('SELECT * FROM pkg_campaign_run WHERE id=?',$id)->fetch(PDO::FETCH_OBJ);
    check($run()->total_numbers==1,'deduplicate, consent, opt-out and owner scope');
    check($q->start($c,true)==$id,'cron continues same run');
    try { $q->start($c); throw new Exception('duplicate start'); } catch (DomainException $e) { check(true,'duplicate start blocked'); }
    check($q->transition($id,'paused') && !$q->start($c,true),'pause');
    check($q->transition($id,'running') && !$q->transition($id,'running'),'resume and invalid transition');
    $worker=new MassiveCallCommand;
    $dispatch=new ReflectionMethod($worker,'dispatch');
    $tick=fn()=>$dispatch->invoke($worker,$q,$c,$id,['global'=>['campaign_user_limit'=>10,'ip_servers'=>'localhost']]);
    UserCreditManager::$credit=false;
    try { $tick(); throw new Exception('credit'); } catch (DomainException $e) { check(true,'credit guard'); }
    UserCreditManager::$credit=true;
    $tick();
    $q->refresh($id);
    check(str_ends_with(AsteriskAccess::$headers['Channel'],'@mbcast-TEST'),'dedicated PJSIP broadcast endpoint');
    check(AsteriskAccess::$headers['Codecs']==='!all,alaw,ulaw','broadcast prefers ALAW then ULAW');
    check(AsteriskAccess::$headers['Callerid']==='+12025550117','custom Caller ID passed to Asterisk');
    check(Plan::$plan===1,'campaign cannot override owner plan');
    check(count(AsteriskAccess::$calls)===1 && $run()->active_count==1,'simulated dispatch');
    $q->sql('UPDATE pkg_campaign_run_contact SET dispatched=NOW()-INTERVAL 2 MINUTE');
    check($tick()===0,'account concurrency cap');
    $c->idUser->calllimit=3;
    $q->sql("UPDATE pkg_sip SET calllimit=1");
    check($tick()===0,'SIP concurrency cap');
    $token=AsteriskAccess::$calls[0]['VOICE_TOKEN'];
    $q->failed($token);
    $q->failed($token);
    check($q->sql("SELECT COUNT(*) FROM pkg_cdr_failed WHERE id_campaign_run=? AND sipiax=5
        AND src='extension-7' AND uniqueid=? AND callerid='+12025550117'", $id,$token)->fetchColumn()==1,
        'exactly one failed CDR for duplicate callbacks');
    check(!$q->next($id,1) && $run()->remaining_count==1,'retry delay and duplicate callback');
    $q->sql('UPDATE pkg_campaign_run SET voice_spent=1.25,voice_budget=1.25 WHERE id=?',$id);
    try { $tick(); throw new Exception('budget exceeded'); }
    catch (DomainException $e) { check(strpos($e->getMessage(),'threshold')!==false,'spend threshold blocks dispatch'); }
    $q->sql('UPDATE pkg_campaign_run SET voice_budget=0 WHERE id=?',$id);
    $q->sql('UPDATE pkg_campaign_run_contact SET due=NOW()');
    $tick();
    $q->failed(AsteriskAccess::$calls[1]['VOICE_TOKEN']);
    check($run()->status==='completed' && $run()->failed_count==1 && $run()->retry_count==1 && !$run()->remaining_count,'bounded retry and completion');
    $other=$q->sql('SELECT * FROM pkg_campaign WHERE id=2')->fetch(PDO::FETCH_OBJ);
    $two=$q->start($other,true);
    check($two!=$id && $q->next($two,2),'always and independent phonebook reuse');
    $q->sql("UPDATE pkg_phonenumber SET voice_consent=2 WHERE number='12025550101'");
    check(!$q->next($two,2),'late opt-out');
    check($q->transition($two,'stopped') && !$q->start($other,true) && !$q->transition($two,'running'),'stop stays stopped');
    $q->sql("UPDATE pkg_phonenumber SET voice_consent=1 WHERE number='12025550101'");
    $q->sql("INSERT INTO pkg_campaign_restrict_phone(number) VALUES('12025550101')");
    try { $q->start($c); throw new Exception('suppression missed'); } catch (DomainException $e) { check(true,'global restriction enforced'); }
    $q->sql("DELETE FROM pkg_campaign_restrict_phone WHERE number='12025550101'");
    $new=$q->start($c);
    $q->sql("INSERT INTO pkg_restrict_phone(id_user,number) VALUES(1,'12025550101')");
    check(!$q->next($new,1),'user-level restriction enforced');
    $q->sql("DELETE FROM pkg_restrict_phone WHERE id_user=1");
    $q->sql("UPDATE pkg_campaign_run_contact SET state='active',dispatched=NOW()-INTERVAL 2 MINUTE,attempts=1 WHERE run_id=?", $new);
    $q->refresh($new);
    $scan=new ReflectionMethod($worker,'reconcile');
    $scan->invoke($worker,$q);
    check(!$q->start($c,true) && !$q->next($new,1),'interrupted dispatch held without redial');
    $q->sql("UPDATE pkg_campaign_run_contact SET state='answered' WHERE run_id=?", $new);
    $scan->invoke($worker,$q);
    $result=$q->sql("SELECT * FROM pkg_campaign_run WHERE id=?",$new)->fetch(PDO::FETCH_OBJ);
    check($result->answered_count==1 && !$result->remaining_count && $result->status==='completed','answer reconciliation');
    $c->voice_mode='scheduled'; $c->monday=1; $c->startingdate='2026-12-01'; $c->expirationdate='2027-01-01';
    $c->daily_start_time='09:00:00'; $c->daily_stop_time='17:00:00';
    check(CampaignQueue::open($c,strtotime('2026-12-14 09:00')) && !CampaignQueue::open($c,strtotime('2026-12-14 17:00')),'schedule boundaries');
});

$db->exec("INSERT INTO pkg_campaign(id,id_user,name,type,status,frequency,voice_mode,voice_sip_id,callerid) VALUES(9,1,'quick',1,1,10,'manual',7,'12025550117')");
$db->exec("INSERT INTO pkg_campaign_phonebook(id_campaign,id_phonebook) VALUES(9,1)");
$db->exec("INSERT INTO pkg_phonebook(id,id_user,name,status) VALUES(8,1,'new',1)");
$db->exec("INSERT INTO pkg_phonenumber(id_phonebook,number,status,voice_consent,creationdate) VALUES(8,'12025550188',1,1,NOW()),(8,'12025550189',1,0,NOW())");
$quick=$q->sql('SELECT * FROM pkg_campaign WHERE id=9')->fetch(PDO::FETCH_OBJ);
try { $q->start($quick,false,3); throw new Exception('Foreign list accepted'); }
catch (DomainException $e) { check(true,'foreign list rejected'); }
$rid=$q->start($quick,false,8);
check($q->next($rid,9)->destination==='12025550188' && (int)$q->sql('SELECT COUNT(*) FROM pkg_campaign_run_contact WHERE run_id=?',$rid)->fetchColumn()===1,'quick run uses only consented numbers on selected list');
check((int)$q->sql('SELECT id_phonebook FROM pkg_campaign_phonebook WHERE id_campaign=9')->fetchColumn()===1,'default phonebook retained');
$q->sql('UPDATE pkg_phonenumber SET voice_consent=2 WHERE id_phonebook=8');
check(!$q->next($rid,9),'quick run rechecks opt-out');
