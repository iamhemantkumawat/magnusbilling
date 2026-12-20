<?php
// CLI only. Use an empty disposable schema. No production rows are read.
if (PHP_SAPI !== 'cli') exit;
class CConsoleCommand {}
require __DIR__.'/../../protected/commands/UpdateMysqlCommand.php';
require __DIR__.'/../../protected/components/CampaignQueue.php';
class Yii {
    static $connection;
    static function app() { return (object)['db'=>new self]; }
    function createCommand($sql) {
        $this->stmt = self::$connection->prepare($sql);
        return $this;
    }
    private $stmt;
    function bindValue(...$args) { $this->stmt->bindValue(...$args); }
    function queryScalar() { $this->stmt->execute(); return $this->stmt->fetchColumn(); }
}
class MigrationTest extends UpdateMysqlCommand {
    public function executeDB($sql) { return Yii::$connection->exec($sql); }
}
$dsn='mysql:dbname=mbilling_test_voice;host=localhost';
$db=Yii::$connection=new PDO($dsn,'root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if ($db->query('SHOW TABLES')->fetchColumn()) throw new Exception('Expected empty schema');
foreach (explode(' ','campaign campaign_poll campaign_report cdr cdr_failed ivr phonebook phonenumber user') as $table) {
    $db->exec("CREATE TABLE pkg_$table LIKE mbilling.pkg_$table");
}
$db->exec("INSERT INTO pkg_phonebook(id,id_user,name,status) VALUES(1,1,'test',1)");
$db->exec("INSERT INTO pkg_phonenumber(id_phonebook,number,status,voice_consent) VALUES(1,'+12025550101',1,2)");
$schema=new ReflectionMethod(UpdateMysqlCommand::class,'ensureCampaignRunSchema');
$schema->invoke(new MigrationTest);
$schema->invoke(new MigrationTest);
$db->exec("INSERT INTO pkg_phonenumber(id_phonebook,number,status,voice_consent) VALUES(1,'12025550102',1,2),(1,'12025550103',1,1)");
$db->exec("UPDATE pkg_phonenumber SET voice_consent=2");
$db->exec("DELETE FROM pkg_phonenumber");
if ($db->query("SELECT COUNT(*) FROM pkg_voice_suppression WHERE id_user=1 AND destination LIKE '12025550%'")->fetchColumn()!=3)
    throw new Exception('Missing durable suppression');
$db->exec("INSERT INTO pkg_campaign(id,id_user,name,voice_flow) VALUES(4,1,'source',NULL),(5,1,'target','{\"p\":\"play:4:1\"}')");
try {
    $db->exec("DELETE FROM pkg_campaign WHERE id=4");
    throw new Exception('Lost linked prompt');
} catch (PDOException $error) {
    if ($error->getCode()!='45000') throw $error;
}
$db->exec('DELETE FROM pkg_campaign WHERE id=5');
$db->exec('DELETE FROM pkg_campaign WHERE id=4');
$one=new CampaignQueue($db);
$two=new CampaignQueue(new PDO($dsn,'root',''));
$one->locked(function () use ($two) {
    if (!$two->locked(fn()=>true,2,0)) throw new Exception('Different owner blocked');
    if ($two->locked(fn()=>true,1,0)) throw new Exception('Same owner lock bypassed');
},1);
echo "PASS migration replay, durable suppression, linked prompt guard and owner locks\n";
