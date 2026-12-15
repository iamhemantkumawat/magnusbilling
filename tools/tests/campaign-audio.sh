#!/usr/bin/env bash
set -eu
cd "$(dirname "$0")/../.."
# Run only the actual playback block with a fake AGI. No database or phone connection.
{
cat <<'PHP'
<?php
error_reporting(E_ALL);
set_error_handler(function ($level,$message) { throw new Exception($message); });
function play($key, $keys, $second = 'second.wav') {
    $agi = new class {
        public $keys, $events = [], $writes = [];
        function get_data($file,$timeout,$length) {
            $this->events[] = [$file,$timeout];
            return ['result'=>array_shift($this->keys) ?? ''];
        }
        function exec($sql) { $this->writes[] = $sql; }
    };
    $agi->keys = $keys;
    $modelCampaign = (object)['id'=>4,'voice_audio_key'=>$key,'tts_audio'=>'','tts_audio2'=>'','audio_2'=>$second];
    $modelPhoneNumber = (object)['name'=>''];
    $idPhonenumber=2; $idCampaign=4; $idCampaignRun=7; $voice=true;
    $uploaddir=''; $modelCampaignPoll=[]; $forward_number='sip|1';
PHP
sed -n '/^                \$trigger = /,/^                if (strlen(\$modelCampaign->asr_options)) {/ { /asr_options)) {/!p; }' resources/asterisk/MassiveCall.php
cat <<'PHP'
    return [$agi->events,$agi->writes,$forward_number,$res_dtmf['result']];
}
foreach ([
    ['1',['1','2'],2,2,'sip|1','2'],
    ['0',['0','0'],2,2,'sip|1','0'],
    ['1',['2'],1,1,'',''],
    ['1',[''],1,0,'',''],
    ['1',['-1'],1,0,'',''],
    ['', ['2'],1,1,'sip|1','2'],
    ['', ['', '3'],2,1,'sip|1','3']
] as [$trigger,$input,$plays,$writes,$route,$digit]) {
    [$events,$sql,$target,$result]=play($trigger,$input);
    if (count($events)!==$plays || count($sql)!==$writes || $target!==$route || $result!==$digit ||
        $events[0][1]!==($trigger==='' ? 100 : 5000)) throw new Exception('Playback mismatch');
    foreach ($sql as $query) {
        if (!str_contains($query,'id_campaign_run=7')) throw new Exception('Unscoped event');
    }
}
if (play('1',['1'],'')[2]!=='') throw new Exception('Missing audio forwarded');
echo "8 campaign audio checks passed\n";
PHP
} | php
