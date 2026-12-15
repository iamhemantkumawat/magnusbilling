<?php
// Run only against an empty, disposable mbilling_test_voice database.
if (PHP_SAPI !== 'cli') { exit; }
require __DIR__.'/../../resources/asterisk/VoiceSettlement.php';
require __DIR__.'/../../resources/asterisk/CalcAgi.php';
class TestVoiceDb extends PDO {
    public function verbose(...$args) {}
    public function get_variable(...$args) { return ''; }
}
function verifyVoice($ok, $label) {
    if (!$ok) throw new Exception($label);
    echo "PASS $label\n";
}
$db=new TestVoiceDb('mysql:dbname=mbilling_test_voice;host=localhost','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if ($db->query('SHOW TABLES')->fetchColumn()) throw new Exception('Need an empty test database');
$db->exec("CREATE TABLE pkg_cdr LIKE mbilling.pkg_cdr");
$db->exec("CREATE TABLE pkg_user (id INT PRIMARY KEY,id_user INT, credit DECIMAL(18,6)) ENGINE=InnoDB");
$db->exec("INSERT INTO pkg_user VALUES(11,1,10),(12,11,10)");
$trigger=$db->query("SELECT action_statement FROM information_schema.triggers WHERE trigger_schema='mbilling'
    AND trigger_name='update_user_credit_after_insert'")->fetchColumn();
if (!$trigger || preg_match('/mbilling[.`]/i',$trigger)) throw new Exception('Check trigger before testing');
$db->exec("CREATE TRIGGER test_charge AFTER INSERT ON pkg_cdr FOR EACH ROW ".$trigger);
$db->exec("CREATE TEMPORARY TABLE pkg_queue_status (callId VARCHAR(40))");
$db->exec("CREATE TEMPORARY TABLE pkg_campaign_run (id INT, id_user INT, id_campaign INT,voice_spent DECIMAL(18,6)) ENGINE=InnoDB");
$db->exec("CREATE TEMPORARY TABLE pkg_campaign_run_contact(token VARCHAR(24),run_id INT,user_id INT,state VARCHAR(20)) ENGINE=InnoDB");
$db->exec("INSERT INTO pkg_campaign_run VALUES(1,11,4,0),(2,12,4,0)");
$campaign=(object)['id'=>4];
$calc=(new ReflectionClass(CalcAgi::class))->newInstanceWithoutConstructor();
$calc->id_campaign_run=1; $calc->id_campaign=4; $calc->sessionbill=0.12; $calc->buycost=0.08;
$calc->sipiax=5; $calc->terminatecauseid=1; $calc->starttime=date('Y-m-d H:i:s');
$calc->sessiontime=60; $calc->real_sessiontime=60;
$call=(object)['id_user'=>11,'uniqueid'=>'100.1','destination'=>'12025550100','id_plan'=>1,
    'sip_account'=>'ext-11','CallerID'=>'+12025550101','id_trunk'=>null];
$balance=fn($id)=>(float)$db->query("SELECT credit FROM pkg_user WHERE id=$id")->fetchColumn();
$db->exec("INSERT INTO pkg_campaign_run_contact VALUES('first',1,11,'active'),('second',2,12,'active'),('rollback',1,11,'active')");
verifyVoice(VoiceSettlement::answer($db,$calc,$call,'first',$campaign),'answered CDR');
verifyVoice(!VoiceSettlement::answer($db,$calc,$call,'first',$campaign) && $balance(11)==9.88,'duplicate ignored and charged once');
verifyVoice($db->query("SELECT COUNT(*) FROM pkg_cdr WHERE ROUND(sessionbill-buycost,6)=0.04 AND src='ext-11' AND callerid='+12025550101' AND id_campaign_run=1")->fetchColumn()==1,'profit and attribution');
$call->uniqueid='100.2'; $call->id_user=12; $calc->id_campaign_run=2; $calc->agent_bill=0.17;
VoiceSettlement::answer($db,$calc,$call,'second',$campaign);
verifyVoice($balance(11)==9.76 && $balance(12)==9.83 && (float)$db->query('SELECT voice_spent FROM pkg_campaign_run WHERE id=2')->fetchColumn()==0.17,'reseller and client billed separately');
$call->uniqueid='100.3'; $call->id_user=11; $calc->id_campaign_run=1; $calc->agent_bill=0;
$db->exec("INSERT INTO pkg_campaign_run_contact VALUES('free',1,11,'active')");
$calc->sessionbill=0; $calc->buycost=0;
verifyVoice(VoiceSettlement::answer($db,$calc,$call,'free',$campaign) && $balance(11)==9.76,
    'zero-cost answer recorded without debit');
$calc->sessionbill=0.12; $call->uniqueid='100.4';
$db->exec("CREATE TRIGGER test_failure BEFORE UPDATE ON pkg_user FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='test rollback'");
try { VoiceSettlement::answer($db,$calc,$call,'rollback',$campaign); throw new Exception('rollback expected'); }
catch (PDOException $e) { verifyVoice($e->getCode()==='45000' && $balance(11)==9.76 &&
    $db->query("SELECT state FROM pkg_campaign_run_contact WHERE token='rollback'")->fetchColumn()==='active','database failure rolls back claim and debit'); }
$db->exec('DROP TABLE pkg_cdr,pkg_user');
