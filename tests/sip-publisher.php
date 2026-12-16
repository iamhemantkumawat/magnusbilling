<?php
require __DIR__ . '/../protected/components/SipConfigPublisher.php';

$dir = sys_get_temp_dir() . '/sip-test-' . bin2hex(random_bytes(8));
mkdir($dir, 0700);
try {
    $publisher = new SipConfigPublisher($dir);
    $reloads = 0;
    foreach (['[desktop]', '[desktop]' . PHP_EOL . '[mbweb-1]', '[global]'] as $config) {
        $files = ['voicemail_magnus.conf' => '[billing]', 'pjsip_magnus_user.conf' => $config];
        $publisher->generate(fn() => $files, function () use (&$reloads, $dir, $files) {
            foreach ($files as $name => $expected) {
                if (file_get_contents("$dir/$name") !== $expected) {
                    throw new RuntimeException("Unexpected contents at reload for $name");
                }
            }
            ++$reloads;
            return true;
        });
    }
    if ($reloads !== 3 || glob("$dir/.*-*")) {
        throw new RuntimeException('Unexpected reload count or leftover staging files');
    }
} finally {
    foreach (array_merge(glob("$dir/*"), glob("$dir/.*-*")) as $file) unlink($file);
    rmdir($dir);
}
