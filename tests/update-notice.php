<?php

declare(strict_types=1);

use SymSvelCli\UpdateNotice;

require_once dirname(__DIR__).'/src/UpdateNotice.php';

$dir = sys_get_temp_dir().'/symsvel-notice-'.bin2hex(random_bytes(8));
try {
    $calls = 0;
    $fetch = static function () use (&$calls): string {
        ++$calls;
        return '{"core":"1.10.0","module-users":"1.1.0"}';
    };
    $versions = UpdateNotice::cached($dir, $fetch);
    UpdateNotice::cached($dir, $fetch);
    $lines = UpdateNotice::changes([
        ['name' => 'symsvel-framework/core', 'version' => 'v1.9.9'],
        ['name' => 'symsvel-framework/module-users', 'version' => 'dev-dev'],
        ['name' => 'other/core', 'version' => '1.0.0'],
    ], $versions);
    if ($calls !== 1 || $lines !== ['  core  v1.9.9 → 1.10.0']) {
        throw new RuntimeException('Cache or version comparison failed');
    }
    file_put_contents($dir.'/versions.json', '{"until":0,"versions":[]}');
    if ([] !== UpdateNotice::cached($dir, static fn () => throw new RuntimeException('offline'))) {
        throw new RuntimeException('Offline check failed');
    }
    if ([] !== UpdateNotice::cached($dir, $fetch) || $calls !== 1) {
        throw new RuntimeException('Offline backoff failed');
    }
} finally {
    @unlink($dir.'/versions.json');
    @rmdir($dir);
}
