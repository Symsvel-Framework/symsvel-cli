<?php

declare(strict_types=1);

namespace SymSvelCli;

/** Local, optional suggestion only. Never an unattended account authority. */
final class HttpAccountPreference
{
    public function __construct(private readonly string $directory)
    {
    }

    public static function local(): ?self
    {
        $uid = posix_geteuid();
        $home = posix_getpwuid($uid)['dir'] ?? '';
        $base = getenv('XDG_CONFIG_HOME') ?: ($home === '' ? '' : $home.'/.config');
        return $uid > 0 && str_starts_with($base, '/') ? new self(rtrim($base, '/').'/symsvel') : null;
    }

    /** @param array<string, int> $candidates Currently detected account names and UIDs. */
    public function preferred(array $candidates): ?string
    {
        $path = $this->directory.'/http-account.json';
        if (!$this->safeDirectory() || !($node = $this->safeFile($path))) {
            return null;
        }
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return null;
        }
        try {
            $opened = fstat($handle);
            if ($opened === false || $opened['dev'] !== $node['dev'] || $opened['ino'] !== $node['ino']) {
                return null;
            }
            $raw = stream_get_contents($handle, 1025);
            if ($raw === false || strlen($raw) > 1024) {
                return null;
            }
            $saved = json_decode($raw, true);
            $name = $saved['account'] ?? null;
            $uid = $saved['uid'] ?? null;
            return ($saved['schema'] ?? null) === 1 && is_string($name) && is_int($uid)
                && $uid > 0 && ($candidates[$name] ?? null) === $uid ? $name : null;
        } finally {
            fclose($handle);
        }
    }

    public function remember(string $name, int $uid): bool
    {
        if ($uid <= 0 || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_.-]*[$]?$/D', $name)) {
            return false;
        }
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            return false;
        }
        if (!$this->safeDirectory()) {
            return false;
        }
        $path = $this->directory.'/http-account.json';
        clearstatcache(true, $path);
        if (@lstat($path) !== false && !$this->safeFile($path)) {
            return false;
        }
        $temp = $this->directory.'/.http-account-'.bin2hex(random_bytes(12));
        $handle = @fopen($temp, 'xb');
        if ($handle === false) {
            return false;
        }
        try {
            $bytes = json_encode(['schema' => 1, 'account' => $name, 'uid' => $uid], JSON_THROW_ON_ERROR);
            if (!@chmod($temp, 0600) || @fwrite($handle, $bytes) !== strlen($bytes) || !@fflush($handle)) {
                return false;
            }
            fclose($handle);
            return @rename($temp, $path);
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
            if (file_exists($temp)) {
                @unlink($temp);
            }
        }
    }

    private function safeDirectory(): bool
    {
        clearstatcache(true, $this->directory);
        $node = @lstat($this->directory);
        return $node !== false && posix_geteuid() > 0 && $node['uid'] === posix_geteuid()
            && ($node['mode'] & 0170000) === 0040000 && ($node['mode'] & 0022) === 0;
    }

    private function safeFile(string $path): array|false
    {
        clearstatcache(true, $path);
        $node = @lstat($path);
        return $node !== false && $node['uid'] === posix_geteuid() && $node['nlink'] === 1
            && ($node['mode'] & 0170000) === 0100000 && ($node['mode'] & 0077) === 0
            ? $node : false;
    }
}
