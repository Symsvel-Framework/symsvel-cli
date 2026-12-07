<?php

declare(strict_types=1);

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function callRecovery(string $cwd, array $args, string $locale = 'en'): array
{
    $env = array_merge(getenv() ?: [], ['LC_ALL' => $locale]);
    $process = proc_open([PHP_BINARY, dirname(__DIR__).'/bin/symsvel', ...$args],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd, $env);
    check(is_resource($process), 'Cannot launch CLI');
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return [proc_close($process), $out, $err];
}

$root = sys_get_temp_dir().'/symsvel-recovery-cli-'.bin2hex(random_bytes(8));
$backend = $root.'/backend';
mkdir($backend.'/scripts', 0700, true);
$launcher = $backend.'/scripts/symsvel-composer-transaction.php';
$identity = bin2hex(random_bytes(16));
file_put_contents($backend.'/recovery-fixture-id', $identity);
file_put_contents($launcher, <<<'FIXTURE'
<?php
$arguments = array_slice($argv, 1);
echo json_encode(['cwd' => getcwd(), 'identity' => is_file('recovery-fixture-id') ? file_get_contents('recovery-fixture-id') : null, 'args' => $arguments, 'locale' => getenv('LC_ALL')], JSON_THROW_ON_ERROR);
fwrite(STDERR, 'child diagnostic');
exit(match ($arguments) {
    ['recovery:status'] => 1,
    ['recovery:status', '--invalid'] => 2,
    default => 0,
});
FIXTURE);
try {
    // Deliberately no project manifests, provenance, Symfony console or project vendor.
    [$code, $out, $err] = callRecovery($root, ['recovery:status'], 'fr_FR');
    $result = json_decode($out, true, 16, JSON_THROW_ON_ERROR);
    check($code === 1 && $err === 'child diagnostic', 'Status and child stderr must be preserved');
    // Windows may spell the same working directory differently from realpath()
    // (separator, drive-letter or directory case). Prove the fixture identity
    // through a relative read, rather than comparing platform-dependent strings.
    check($result['identity'] === $identity, 'Root delegation selected the wrong backend: '.json_encode($result['cwd']));
    check($result['args'] === ['recovery:status'], 'Root delegation changed the arguments: '.json_encode($result['args']));
    check($result['locale'] === 'fr_FR', 'Root delegation changed the locale: '.json_encode($result['locale']));

    $arguments = ['recovery:finalize', '--transaction='.str_repeat('a', 32), '--writers-stopped', '--verified-workspace', '--verified-database'];
    [$code, $out, $err] = callRecovery($backend, $arguments);
    check($code === 0 && $err === 'child diagnostic', 'Finalize must preserve successful child status');
    $result = json_decode($out, true, 16, JSON_THROW_ON_ERROR);
    check($result['identity'] === $identity, 'Direct delegation selected the wrong backend');
    check($result['args'] === $arguments, 'Confirmation arguments changed');
    [$code, $out] = callRecovery($backend, ['recovery:status', '--invalid']);
    check($code === 2, 'Usage exit code must be preserved');
    check(json_decode($out, true, 16, JSON_THROW_ON_ERROR)['args'] === ['recovery:status', '--invalid'], 'Usage validation belongs to Tooling');
    [$code, $out] = callRecovery($root, ['--help']);
    check($code === 0 && str_contains($out, 'symsvel recovery:status') && str_contains($out, '--verified-database'), 'Help missing recovery');

    foreach (['en', 'fr_FR', 'de_DE'] as $locale) {
        [$code, $out, $err] = callRecovery($root, ['update', 'back', '--invalid'], $locale);
        check($code === 1 && $out === '' && str_contains($err, '[cli.maintenance_back_usage]'), 'Maintenance usage identity missing');
        check(str_contains($err, $locale === 'fr_FR' ? 'aucun argument' : 'additional arguments'), 'Maintenance usage locale mismatch');
    }

    mkdir($backend.'/nested');
    [$code, $out, $err] = callRecovery($backend.'/nested', ['recovery:status'], 'fr_FR');
    check($code === 1 && $out === '' && str_contains($err, 'lanceur transactionnel'), 'Do not select enclosing project; French diagnostic required');
    [$code, $out, $err] = callRecovery($backend.'/nested', ['recovery:status'], 'de_DE');
    check($code === 1 && $out === '' && str_contains($err, 'transaction launcher'), 'English fallback required');

    mkdir($root.'/scripts');
    copy($launcher, $root.'/scripts/symsvel-composer-transaction.php');
    [$code, $out, $err] = callRecovery($root, $arguments);
    check($code === 1 && $out === '' && str_contains($err, 'exactly one'), 'Ambiguous launchers must not be executed');

    require_once dirname(__DIR__).'/vendor/autoload.php';
    require_once dirname(__DIR__).'/src/OptionalModuleCatalogue.php';
    $messages = \SymSvelCli\OptionalModuleCatalogue::messages();
    foreach (['recovery_cli_runtime_unavailable', 'recovery_project_unavailable', 'recovery_launch_failed'] as $key) {
        check(!empty($messages['fr'][$key]) && !empty($messages['en'][$key]) && $messages['fr'][$key] !== $messages['en'][$key], 'Missing bilingual recovery key: '.$key);
    }
} finally {
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($items as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($root);
}

echo "Recovery CLI tests passed.\n";
