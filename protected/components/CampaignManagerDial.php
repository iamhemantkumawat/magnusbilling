<?php
// One synchronous AMI originate per socket. Poll sockets concurrently so events
// and caller data from other channels are never needed. Never resubmit on EOF.
final class CampaignManagerDial
{
    private $socket;
    private $buffer = '';
    private $deadline;
    private $request;
    private $endpoint;

    public function __construct()
    {
        $ini = file_get_contents('/etc/asterisk/manager.conf');
        preg_match_all('/^\[([^\]\r\n]+)\]([^\[]*)/m', $ini, $sections, PREG_SET_ORDER);
        $accounts = [];
        foreach ($sections as $section) {
            if (preg_match('/^write\s*=.*\boriginate\b/im', $section[2])
                && preg_match('/^\s*secret\s*=\s*([^;\r\n]+)/im', $section[2], $match)) {
                $accounts[] = "Username: ".$section[1]."\r\nSecret: ".trim($match[1]);
            }
        }
        if (count($accounts) !== 1) throw new DomainException('Check local AMI account configuration.');
        $this->socket = fsockopen('127.0.0.1', 5038, $errno, $error, 2);
        if (!$this->socket) throw new RuntimeException('AMI offline');
        stream_set_timeout($this->socket, 2);
        if (!str_starts_with((string)fgets($this->socket), 'Asterisk Call Manager')) throw new RuntimeException('AMI greeting');
        $this->query("Action: Login\r\n".$accounts[0]."\r\nEvents: off");
    }

    private function write($msg)
    {
        $msg .= "\r\n\r\n";
        if (fwrite($this->socket, $msg) !== strlen($msg)) throw new RuntimeException('Incomplete AMI request');
    }

    private function query($msg)
    {
        $this->write($msg);
        $reply = '';
        while (($line = fgets($this->socket)) !== false && strlen($reply)<8192) {
            if ($line === "\r\n") {
                if (preg_match('/^Response: Success\r?$/mi', $reply)) {
                    return preg_match('/^Value: ([^\r\n]*)/mi', $reply, $m) ? $m[1] : '';
                }
                if (str_contains($reply, 'Event:')) {
                    $reply = '';
                    continue;
                }
                break;
            }
            $reply .= $line;
        }
        throw new RuntimeException('Local AMI check failed');
    }

    public function resolve($name)
    {
        if (!preg_match('/^[a-zA-Z0-9_.-]{1,80}$/D', $name)) throw new DomainException('Invalid broadcast endpoint name.');
        if ($this->query("Action: Getvar\r\nVariable: DIALPLAN_EXISTS(mbcast-g711,s,1)") !== '1') {
            throw new DomainException('Campaign audio handler missing.');
        }
        foreach (['mbcast-'.$name, $name] as $id) {
            $formats = $this->query("Action: Getvar\r\nVariable: PJSIP_ENDPOINT($id,allow)");
            if (preg_match('/\b(alaw|ulaw)\b/', $formats)) return $this->endpoint = $id;
        }
        throw new DomainException('No configured G.711 PJSIP endpoint for the selected trunk.');
    }

    public function prepare($number, $caller, $phone, $extension, $vars)
    {
        if (!$this->endpoint || !preg_match('/^[+*0-9#]+$/D', $number)
            || !preg_match('/^[0-9]+$/D', $extension) || !preg_match('/^\+?[0-9]{1,20}$/D', $caller)) {
            throw new DomainException('Invalid broadcast destination or caller ID.');
        }
        $msg = "Action: Originate\r\nChannel: PJSIP/$number@".$this->endpoint
            ."\r\nCallerID: $caller\r\nAccount: MC!".(int)$vars['CAMPAIGN_ID']."!".(int)$phone
            ."\r\nContext: billing\r\nExten: $extension\r\nPriority: 1\r\nTimeout: 30000"
            ."\r\nCodecs: alaw,ulaw\r\nPreDialGoSub: mbcast-g711,s,1\r\nAsync: false";
        foreach ($vars as $key=>$value) {
            if (!preg_match('/^[A-Z_]+$/D',$key) || preg_match('/[,\x00-\x1f\x7f]/',(string)$value) || strlen((string)$value)>512) {
                throw new DomainException('Unsupported campaign variable.');
            }
            $msg .= "\r\nVariable: $key=$value";
        }
        $this->request = $msg;
    }

    public function send()
    {
        if (!$this->request) throw new LogicException('No prepared call');
        $msg = $this->request;
        $this->request = null;
        $this->write($msg);
        stream_set_blocking($this->socket, false);
        $this->deadline = microtime(true)+40;
    }

    public function result()
    {
        $this->buffer .= (string)fread($this->socket, 8192);
        while (($pos = strpos($this->buffer, "\r\n\r\n")) !== false) {
            $block = substr($this->buffer, 0, $pos);
            $this->buffer = substr($this->buffer, $pos+4);
            if (preg_match('/^Response: (Success|Error)\r?$/mi', $block, $m)) return strtolower($m[1])==='success';
        }
        if (feof($this->socket) || microtime(true)>$this->deadline || strlen($this->buffer)>16384) {
            throw new RuntimeException('Unknown AMI outcome');
        }
        return null;
    }
}
