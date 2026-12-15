<?php
final class CampaignSpeech
{
    private const REGIONS = [
        'en-US'=>['en','us','en-us'], 'en-GB'=>['en','co.uk','en-gb'],
        'en-IN'=>['en','co.in','en-in'], 'en-AU'=>['en','com.au','en-au'],
        'hi-IN'=>['hi','co.in','hi'], 'it-IT'=>['it','it','it'],
        'es-ES'=>['es','es','es'], 'de-DE'=>['de','de','de'],
        'pt-BR'=>['pt','com.br','pt-br'], 'pt-PT'=>['pt','pt','pt-pt'],
        'tr-TR'=>['tr','com.tr','tr']
    ];

    public static function ivr($text, $voice, $config, $preview = false)
    {
        $engine = $config['engine'] ?? '';
        if ($engine === 'local') return self::render($text);
        if ($engine !== 'gtts') throw new RuntimeException('Select gTTS or local speech for IVR.');
        $preset = $voice ?: ($config['voice'] ?: 'en-US');
        if (!self::valid($preset)) throw new InvalidArgumentException('Invalid IVR voice');
        return self::render($text,$preset,$preview);
    }

    public static function valid($preset)
    {
        return is_string($preset) && isset(self::REGIONS[$preset]);
    }

    public static function render($text, $preset = '', $preview = false)
    {
        $text = trim((string)$text);
        if ($text === '' || strlen($text) > 1600 || !is_executable('/usr/bin/espeak-ng') || !is_executable('/usr/bin/sox')) {
            throw new RuntimeException('Local speech unavailable or invalid text.');
        }
        $dir = sys_get_temp_dir().'/mbspeech-'.bin2hex(random_bytes(16));
        if (!mkdir($dir,0700)) {
            throw new RuntimeException('No speech workspace.');
        }
        register_shutdown_function(static function () use ($dir) {
            foreach (['raw.wav','raw.mp3','prompt.wav'] as $name) {
                if (is_file("$dir/$name")) unlink("$dir/$name");
            }
            rmdir($dir);
        });
        $voice = 'en';
        if ($preset !== '') {
            if (!self::valid($preset)) throw new InvalidArgumentException('Invalid speech preset');
            [$lang,$domain,$voice] = self::REGIONS[$preset];
            $python = <<<'PY'
import sys
from gtts import gTTS
gTTS(text=sys.stdin.buffer.read().decode('utf-8'),lang=sys.argv[1],tld=sys.argv[2]).save(sys.argv[3])
PY;
            $cmd = ['/usr/bin/timeout','-k','1','8','/usr/bin/python3','-I','-c',$python,$lang,$domain,"$dir/raw.mp3"];
            $convert = ['/usr/bin/sox',"$dir/raw.mp3",'-r','8000','-c','1','-b','16','-e','signed-integer',"$dir/prompt.wav"];
            $cache = '/var/cache/mbilling-gtts/'.hash('sha256',$preset."\0".$text).'.wav';
            $reuse = !$preview && is_writable(dirname($cache));
            if ($reuse && is_file($cache) && filemtime($cache)>time()-86400 && copy($cache,"$dir/prompt.wav")) {
                return "$dir/prompt";
            }
            if (self::execute($cmd,$text) && self::execute($convert,'') && filesize("$dir/prompt.wav")>44) {
                if ($reuse) {
                    $tmp = $cache.'.'.bin2hex(random_bytes(6));
                    if (@copy("$dir/prompt.wav",$tmp)) rename($tmp,$cache);
                }
                return "$dir/prompt";
            }
            error_log("Campaign gTTS failed for $preset");
            if ($preview) throw new RuntimeException('gTTS unavailable');
            // Keep calls audible during a provider outage.
        }
        $commands = [
            ['/usr/bin/espeak-ng','-v',$voice,'-s','150','-w',"$dir/raw.wav",'--stdin'],
            ['/usr/bin/sox',"$dir/raw.wav",'-r','8000','-c','1','-b','16','-e','signed-integer',"$dir/prompt.wav"]
        ];
        foreach ($commands as $i=>$cmd) {
            if (!self::execute($cmd,$i ? '' : $text)) throw new RuntimeException('Speech conversion failed');
        }
        if (filesize("$dir/prompt.wav") <= 44) throw new RuntimeException('Empty speech');
        return "$dir/prompt";
    }

    private static function execute($cmd,$text)
    {
        $process = proc_open($cmd,[0=>['pipe','r'],1=>['file','/dev/null','w'],2=>['file','/dev/null','w']],$pipes);
        if (!is_resource($process)) return false;
        fwrite($pipes[0],$text);
        fclose($pipes[0]);
        return proc_close($process) === 0;
    }
}
