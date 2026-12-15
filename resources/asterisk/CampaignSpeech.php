<?php
final class CampaignSpeech
{
    public static function render($text)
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
            foreach (['raw.wav','prompt.wav'] as $name) {
                if (is_file("$dir/$name")) unlink("$dir/$name");
            }
            rmdir($dir);
        });
        $commands = [
            ['/usr/bin/espeak-ng','-v','en','-s','150','-w',"$dir/raw.wav",'--stdin'],
            ['/usr/bin/sox',"$dir/raw.wav",'-r','8000','-c','1','-b','16','-e','signed-integer',"$dir/prompt.wav"]
        ];
        foreach ($commands as $i=>$cmd) {
            $process = proc_open($cmd,[0=>['pipe','r'],1=>['file','/dev/null','w'],2=>['file','/dev/null','w']],$pipes);
            if (!is_resource($process)) throw new RuntimeException('Speech engine unavailable');
            if (!$i) fwrite($pipes[0],$text);
            fclose($pipes[0]);
            if (proc_close($process)!==0) throw new RuntimeException('Speech conversion failed');
        }
        if (filesize("$dir/prompt.wav") <= 44) throw new RuntimeException('Empty speech');
        return "$dir/prompt";
    }
}
