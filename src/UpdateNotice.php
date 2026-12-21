<?php

declare(strict_types=1);

namespace SymSvelCli;

final class UpdateNotice
{
    private const URL = 'https://raw.githubusercontent.com/Symsvel-Framework/symsvel-releases/main/versions.json';
    private const VERSION = '/^v?\d{1,9}\.\d{1,9}\.\d{1,9}$/D';

    public static function enabled(): bool
    {
        return getenv('SYMSVEL_NO_UPDATE_CHECK') !== '1' && !getenv('CI')
            && function_exists('stream_isatty') && stream_isatty(STDERR);
    }

    public static function show(?string $backend, string $cliVersion): void
    {
        $base = getenv('XDG_CACHE_HOME') ?: (getenv('LOCALAPPDATA') ?: null);
        if (!$base && getenv('HOME')) {
            $base = getenv('HOME').'/.cache';
        }
        if (!$base || !preg_match('~^(?:/|[A-Za-z]:[\\\\/])~', $base)) {
            return;
        }
        $installed = $backend.'/vendor/composer/installed.json';
        $data = $backend === null ? [] : json_decode((string) @file_get_contents($installed), true);
        $packages = $data['packages'] ?? [];
        $packages[] = ['name' => 'symsvel-framework/cli', 'version' => $cliVersion];
        $latest = self::cached($base.'/symsvel', static function (): string {
            $context = stream_context_create(['http' => [
                'timeout' => 1.0, 'follow_location' => 0, 'user_agent' => 'SymSvel-CLI',
            ]]);
            return (string) @file_get_contents(self::URL, false, $context, 0, 65536);
        });
        $lines = self::changes($packages, $latest);
        if ($lines) {
            fwrite(STDERR, "SymSvel · New stable versions available\n".implode("\n", $lines)
                ."\nhttps://github.com/Symsvel-Framework/symsvel-releases/releases\n");
        }
    }

    public static function cached(string $dir, callable $fetch): array
    {
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            return [];
        }
        $file = $dir.'/versions.json';
        $handle = @fopen($file, 'c+');
        if (!$handle) {
            return [];
        }
        try {
            if (!flock($handle, LOCK_EX | LOCK_NB)) {
                return [];
            }
            $cache = json_decode((string) stream_get_contents($handle, 65536), true);
            if (is_array($cache['versions'] ?? null) && ($cache['until'] ?? 0) > time()) {
                return $cache['versions'];
            }
            try {
                $versions = json_decode($fetch(), true);
            } catch (\Throwable) {
                $versions = null;
            }
            $versions = is_array($versions) ? $versions : [];
            rewind($handle);
            ftruncate($handle, 0);
            fwrite($handle, json_encode(['until' => time() + 86400, 'versions' => $versions], JSON_THROW_ON_ERROR));
            return $versions;
        } finally {
            fclose($handle);
        }
    }

    public static function changes(array $packages, array $latest): array
    {
        $lines = [];
        foreach ($packages as $package) {
            if (!preg_match('~^symsvel-framework/([a-z0-9-]+)$~D', $package['name'] ?? '', $match)) {
                continue;
            }
            $name = $match[1];
            $old = $package['version'] ?? '';
            $new = $latest[$name] ?? null;
            if (is_string($new) && preg_match(self::VERSION, $old) && preg_match(self::VERSION, $new)
                && version_compare(ltrim($old, 'v'), ltrim($new, 'v'), '<')) {
                $lines[] = "  $name  $old → $new";
            }
        }
        return $lines;
    }
}
