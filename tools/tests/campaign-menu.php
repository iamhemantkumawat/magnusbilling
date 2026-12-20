<?php
require_once __DIR__.'/../../resources/asterisk/MassiveCall.php';
foreach (['', 0, '0', 'error', -1, 1, '9'] as $previous) {
    $enabled = (object)['skip_after_positive'=>1];
    if (MassiveCall::skipPoll($enabled,$previous) !== in_array($previous,[1,'9'],true)
        || MassiveCall::skipPoll((object)['id'=>18],$previous)) throw new Exception('Poll rule');
}
echo "7 poll rule cases passed\n";
class MenuAgi {
    public $found = true, $digits, $writes = [], $played = [];
    public function query($query) {
        if (!str_contains($query, 'id_user=7')) throw new Exception('Unscoped recording');
        return $this;
    }
    public function fetchColumn() { return $this->found; }
    public function get_data($file,$timeout,$length) {
        $this->played[] = $file;
        return ['result'=>array_shift($this->digits) ?? ''];
    }
    public function stream_file($file,$keys) { $this->played[] = $file; }
    public function exec($sql) { $this->writes[] = $sql; }
}
$dir = sys_get_temp_dir().'/campaign-menu-'.bin2hex(random_bytes(8)).'/';
mkdir($dir,0700);
touch($dir.'idCampaign_5_2.wav');
try {
    $campaign = (object)['id'=>8,'id_user'=>7,'voice_flow'=>json_encode([
        'p0'=>'play:5:2','p01'=>'queue:11','p02'=>'ivr:12','p03'=>'pjsip:13',
        'p04'=>'end','p05'=>'play:6:1','p9'=>'play:5:2'
    ])];
    foreach (['01'=>'queue|11','02'=>'ivr|12','03'=>'pjsip|13','04'=>'','05'=>'','9'=>'',''=>'','7'=>'','0'=>''] as $digits=>$expected) {
        $agi = new MenuAgi();
        $agi->digits = str_split((string)$digits);
        $route = MassiveCall::voiceMenu($agi,$campaign,$dir,2,1,'opening');
        if ($route !== $expected || count($agi->writes)!==strlen((string)$digits)) throw new Exception("Route $digits");
        if ($digits !== '' && !str_contains(end($agi->writes),"key_path='$digits'")) throw new Exception('Key history');
    }
    foreach (['queue|11','ivr|12','pjsip|13'] as $target) {
        $agi->found = false;
        if (MassiveCall::ownedRoute($agi,$campaign,$target) !== '') throw new Exception('Unavailable destination');
        $agi->found = true;
        if (MassiveCall::ownedRoute($agi,$campaign,$target) !== $target) throw new Exception('Valid destination');
    }
    echo "6 destination checks passed\n";
    echo "9 menu cases passed\n";
} finally {
    unlink($dir.'idCampaign_5_2.wav');
    rmdir($dir);
}
