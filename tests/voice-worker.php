<?php
// CLI only. Run inside an isolated disposable MariaDB service with no network.
if (PHP_SAPI !== 'cli' || !isset($argv[1]) || !str_starts_with($argv[1], '/run/mb-voice-test/')) exit(2);
require dirname(__DIR__).'/protected/components/CampaignQueue.php';
require dirname(__DIR__).'/protected/components/CampaignManagerDial.php';
function checkCase($ok) {
    if (!$ok) throw new RuntimeException('Check failed on line '.debug_backtrace()[0]['line']);
}
$dsn = 'mysql:unix_socket='.$argv[1];
$pdo = new PDO($dsn,'root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
checkCase($pdo->query('SELECT @@socket')->fetchColumn()===$argv[1]);
$pdo->exec('CREATE DATABASE voice_test');
$dsn .= ';dbname=voice_test';
$pdo->exec('USE voice_test');
$pdo->exec("CREATE TABLE pkg_campaign_run_contact(id INT PRIMARY KEY,user_id INT,run_id INT,state varchar(16),attempts INT DEFAULT 0)");
for ($i=0;$i<100;$i++) {
    $pdo->exec("INSERT INTO pkg_campaign_run_contact VALUES($i,1,".(1+$i%2).",'pending',0)");
}
$pdo = null;
$children = [];
for ($i=0;$i<10;$i++) {
    $pid=pcntl_fork();
    checkCase($pid>=0);
    if (!$pid) {
        $q=new CampaignQueue(new PDO($dsn,'root'));
        for ($n=0;$n<5;$n++) {
            $run=1+($i+$n)%2;
            $q->locked(function () use ($q,$run) {
                if ($q->availableCapacity(1,$run,6,10)===false) return;
                $id=$q->sql("SELECT id FROM pkg_campaign_run_contact WHERE state='pending' AND run_id=? LIMIT 1",$run)->fetchColumn();
                usleep(10000);
                checkCase($q->sql("UPDATE pkg_campaign_run_contact SET state='active',attempts=attempts+1 WHERE id=? AND state='pending'",$id)->rowCount()===1);
            },1);
        }
        exit;
    }
    $children[]=$pid;
}
foreach ($children as $pid) {
    pcntl_waitpid($pid,$status);
    checkCase(pcntl_wifexited($status) && pcntl_wexitstatus($status)===0);
}
$q=new CampaignQueue(new PDO($dsn,'root'));
$counts=$q->sql("SELECT COUNT(*) FROM pkg_campaign_run_contact WHERE state='active' GROUP BY run_id")->fetchAll(PDO::FETCH_COLUMN);
checkCase(array_sum($counts)===10 && max($counts)<=6);
checkCase($q->sql('SELECT MAX(attempts) FROM pkg_campaign_run_contact')->fetchColumn()==1);
checkCase($q->availableCapacity(2,3,6,10)===0);
echo "PASS 10 workers, 50 claims attempted, 10 active, no duplicates, per-run and owner limits enforced\n";

// Simulate ten in-flight AMI channels. No TCP connection or credentials.
$class = new ReflectionClass(CampaignManagerDial::class);
for ($i=0;$i<10;$i++) {
    $dial=$class->newInstanceWithoutConstructor();
    [$client,$server]=stream_socket_pair(STREAM_PF_UNIX,STREAM_SOCK_STREAM,0);
    $class->getProperty('socket')->setValue($dial,$client);
    $class->getProperty('endpoint')->setValue($dial,'test');
    $dial->prepare('1234567','12345',1,'1234567',['CAMPAIGN_ID'=>1,'VOICE_TOKEN'=>'test'.$i]);
    $dial->send();
    checkCase(str_contains(fread($server,4096),'Variable: VOICE_TOKEN=test'.$i));
    checkCase($dial->result()===null);
    $pending[]=[$dial,$server];
}
foreach (array_reverse($pending,true) as $i=>[$dial,$server]) {
    fwrite($server,"Response: ".($i%2?'Success':'Error')."\r\n");
    checkCase($dial->result()===null);
    fwrite($server,"\r\n");
    checkCase($dial->result()===(bool)($i%2));
    try { $dial->send(); checkCase(false); } catch (LogicException $expected) {}
}
echo "PASS 10 simulated AMI channels, split replies, no resend\n";

class ConsoleCommand {}
require dirname(__DIR__).'/protected/commands/MassiveCallCommand.php';
$q->sql("CREATE TABLE pkg_campaign (id INT PRIMARY KEY,id_user INT,status INT,type INT,frequency INT,voice_mode VARCHAR(20))");
$q->sql("CREATE TABLE pkg_campaign_run (id INT PRIMARY KEY,id_campaign INT,id_user INT,status VARCHAR(20))");
$q->sql("INSERT INTO pkg_campaign VALUES (1,1,1,1,1,'always'),(2,1,1,1,1,'scheduled'),(3,1,1,1,1,'manual'),
    (4,1,1,1,1,'manual'),(5,1,1,1,1,'always'),(6,1,1,1,1,'scheduled'),(7,1,0,1,1,'always'),(8,1,1,1,1,'manual')");
$q->sql("INSERT INTO pkg_campaign_run VALUES (1,2,1,'queued'),(2,3,1,'running'),(3,4,1,'queued'),(4,6,1,'completed')");
$eligible=MassiveCallCommand::eligibleCampaigns($q,3,2);
ksort($eligible);
checkCase(array_keys($eligible)===[4,5]);
$q->sql("INSERT INTO pkg_campaign_run VALUES (5,3,1,'queued')");
checkCase(isset(MassiveCallCommand::eligibleCampaigns($q,3,2)[3]));
echo "PASS old automatic schedules and pre-deployment runs excluded, explicit new runs accepted\n";
