<?php

declare(strict_types=1);

use SymSvelCli\OptionalModuleCatalogue;

require dirname(__DIR__).'/vendor/autoload.php';
require dirname(__DIR__).'/src/OptionalModuleCatalogue.php';

$messages = OptionalModuleCatalogue::messages();
foreach (['fr_FR' => 'fr', 'en_US' => 'en', 'de_DE' => 'en'] as $locale => $language) {
    putenv('LC_ALL='.$locale);
    $translator = OptionalModuleCatalogue::translator();
    foreach (['image_platform' => '%os%', 'image_missing' => '%missing%', 'image_probe' => ''] as $key => $token) {
        $message = $messages[$language][$key] ?? '';
        if ($message === '' || $messages['fr'][$key] === $messages['en'][$key]
            || ($token !== '' && !str_contains($message, $token))
            || $translator->trans($key, ['%os%' => 'Darwin', '%missing%' => 'pcntl_alarm'])
                !== strtr($message, ['%os%' => 'Darwin', '%missing%' => 'pcntl_alarm'])) {
            throw new RuntimeException($locale.'/'.$key);
        }
    }
}

$root = sys_get_temp_dir().'/symsvel-doctor-'.bin2hex(random_bytes(8));
$worker = $root.'/vendor/symsvel-framework/module-documents/back/bin/image-worker.php';
mkdir(dirname($worker), 0700, true);
mkdir($root.'/bin', 0700);
file_put_contents($root.'/bin/console', '');
file_put_contents($root.'/composer.json', '{"require":{"symsvel-framework/core":"*"}}');
$run = static function () use ($root): array {
    $proc = proc_open([PHP_BINARY, dirname(__DIR__).'/bin/symsvel', 'doctor'], [1 => ['pipe','w']], $pipes, $root);
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    return [proc_close($proc), $output];
};
$darwin = dirname($worker, 2).'/src/Image/DarwinAddressSpace.php';
try {
    [$status, $before] = $run();
    file_put_contents($worker, '<?php exit(88);');
    [$after, $output] = $run();
    if ($status !== $after || str_contains($before, 'Documents') || !str_contains($output, 'Documents')
        || (PHP_OS_FAMILY !== 'Linux' && !str_contains($output, PHP_OS_FAMILY))) {
        throw new RuntimeException('doctor/images');
    }
    if (PHP_OS_FAMILY === 'Darwin' && PHP_INT_SIZE === 8) {
        mkdir(dirname($darwin), 0700, true);
        file_put_contents($darwin, '<?php exit(88);');
        [$updated, $native] = $run();
        if ($updated !== $status || $native === $output || !str_contains($native, 'Documents')) {
            throw new RuntimeException('doctor/images/darwin');
        }
    }
} finally {
    if (is_file($darwin)) {
        unlink($darwin);
        rmdir(dirname($darwin));
        rmdir(dirname($darwin, 2));
    }
    foreach ([$worker, $root.'/bin/console', $root.'/composer.json'] as $path) if (is_file($path)) unlink($path);
    for ($dir = dirname($worker), $i = 0; $i < 5; ++$i, $dir = dirname($dir)) rmdir($dir);
    rmdir($root.'/bin');
    rmdir($root);
}
