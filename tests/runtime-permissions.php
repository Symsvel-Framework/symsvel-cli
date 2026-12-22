<?php

declare(strict_types=1);

require dirname(__DIR__).'/src/RuntimePermissions.php';
require_once dirname(__DIR__).'/src/HttpAccountPreference.php';
require dirname(__DIR__).'/src/Cli.php';

use SymSvelCli\RuntimePermissions;
use SymSvelCli\HttpAccountPreference;

function check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function runAclTest(array $args): void
{
    $process = proc_open($args, [0 => STDIN, 1 => STDOUT, 2 => STDERR], $pipes);
    check(is_resource($process) && proc_close($process) === 0, 'Failed: '.implode(' ', $args));
}

// Fixtures use the exact two-column contract of ps -axww -o uid= -o args=.
// The Darwin CT reported UID 70 with the title "php-fpm: pool www";
// comm contained the truncated title "php-fpm: pool ww", so it is no longer requested.
check(RuntimePermissions::workerIds("    0 php-fpm: master process (/opt/homebrew/etc/php/8.4/php-fpm.conf)\n   70 php-fpm: pool www\n   70 php-fpm: pool www\n") === [70], 'Darwin Homebrew worker regression');
check(RuntimePermissions::workerIds("0 php-fpm: master process\n33 php-fpm: pool www\n33 php-fpm8.4: pool www\n999 bash php-fpm: pool bogus\n44 php-fpm: pool other\n") === [33, 44], 'Linux workers, deduplication and ambiguity');
check(RuntimePermissions::workerIds("0 php-fpm: master process\n0 php-fpm: pool root\n33 grep php-fpm: pool www\n") === [], 'Master, root and unrelated commands must not be selected');

check(RuntimePermissions::hasApacheWorkers("0 /usr/sbin/httpd -k start\n70 /opt/homebrew/opt/httpd/bin/httpd -k start\n"), 'Apache macOS worker');
check(RuntimePermissions::hasApacheWorkers("33 /usr/sbin/apache2 -k start\n"), 'Apache Linux worker');
check(!RuntimePermissions::hasApacheWorkers("0 /usr/sbin/httpd -k start\n42 grep apache2\n42 bash httpd\n"), 'Apache master and unrelated commands must not qualify');

// Native translator must provide complete and matching permission messages.
$catalogue = \SymSvelCli\OptionalModuleCatalogue::messages();
check(RuntimePermissions::apacheIds("0 httpd\n501 /opt/homebrew/opt/httpd/bin/httpd -D FOREGROUND\n501 httpd\n70 php-fpm: pool www\n") === [501], 'Use the actual Apache worker UIDs');
foreach (['acl_mixed_ambiguous', 'acl_choose_account', 'acl_other_account', 'acl_other_help', 'acl_account_uid', 'acl_last_choice', 'acl_manual_account', 'acl_number_prompt', 'acl_preference_unavailable', 'account_keys', 'acl_invalid_account', 'acl_apache_ambiguous', 'acl_fpm_ambiguous', 'acl_cli_only', 'acl_same_account', 'acl_applied'] as $key) {
    check(isset($catalogue['en'][$key], $catalogue['fr'][$key]) && $catalogue['en'][$key] !== $catalogue['fr'][$key], 'Missing localized ACL message: '.$key);
}

// The local preference is only a suggestion for current, matching candidates.
if (in_array(PHP_OS_FAMILY, ['Darwin', 'Linux'], true) && function_exists('posix_geteuid') && posix_geteuid() > 0) {
    $prefDir = sys_get_temp_dir().'/symsvel-http-preference-'.bin2hex(random_bytes(8));
    $pref = new HttpAccountPreference($prefDir);
    $file = $prefDir.'/http-account.json';
    try {
        check($pref->preferred(['worker' => 70]) === null, 'No remembered account initially');
        check($pref->remember('worker', 70), 'Save confirmed local account');
        check($pref->preferred(['worker' => 70]) === 'worker', 'Suggest last matching account');
        check($pref->preferred(['worker' => 71]) === null, 'Changed UID is not a suggestion');
        check($pref->preferred(['other' => 70]) === null, 'Missing account is not a suggestion');
        check($pref->preferred([]) === null, 'No detected candidate is not a suggestion');
        check(!$pref->remember('root', 0), 'Never remember root');
        check((fileperms($file) & 0777) === 0600, 'Private preference file');
        file_put_contents($file, 'invalid');
        check($pref->preferred(['worker' => 70]) === null, 'Corrupt preferences are ignored');
        check($pref->remember('other', 71), 'Replace corrupt but safe preference');
        check($pref->preferred(['other' => 71]) === 'other', 'Update preference only after confirmation');
        unlink($file);
        $target = $prefDir.'/target';
        file_put_contents($target, 'untouched');
        symlink($target, $file);
        check(!$pref->remember('worker', 70), 'Never follow preference symlink');
        check($pref->preferred(['worker' => 70]) === null, 'Never read preference symlink');
        check(file_get_contents($target) === 'untouched', 'Preference symlink target unchanged');
        unlink($target);
    } finally {
        if (is_file($file) || is_link($file)) unlink($file);
        if (is_dir($prefDir)) rmdir($prefDir);
    }
}

// Real multi-user test on CI; no sudo or account creation in product code.
$http = getenv('SYMSVEL_ACL_TEST_HTTP_USER');
if ($http === false || $http === '') {
    echo "Worker parsing OK; real ACL test requires SYMSVEL_ACL_TEST_HTTP_USER.\n";
    exit(0);
}
$root = '/tmp/symsvel-acl-'.bin2hex(random_bytes(8));
mkdir($root, 0755);
chmod($root, 0755);
try {
    mkdir($root.'/var', 0755);
    mkdir($root.'/var/cache', 0755);
    mkdir($root.'/var/cache/dev', 0755);
    mkdir($root.'/var/cache/dev/twig', 0755);
    file_put_contents($root.'/var/cache/dev/twig/old.php', '<?php // old');
    file_put_contents($root.'/var/app.sqlite', 'private');
    chmod($root.'/var/app.sqlite', 0600);
    // Exercise automatic selection, not only the explicit-account path.
    // A fixture ps verifies the actual arguments and returns native worker titles;
    // ACL mutations below remain real on each OS.
    $account = posix_getpwnam($http);
    check($account !== false && $account['uid'] > 0, 'HTTP test account missing');
    mkdir($root.'/bin', 0755);
    $ps = $root.'/bin/ps';
    file_put_contents($ps, "#!/bin/sh\n[ \"\$#\" -eq 5 ] && [ \"\$1\" = '-axww' ] && [ \"\$2\" = '-o' ] && [ \"\$3\" = 'uid=' ] && [ \"\$4\" = '-o' ] && [ \"\$5\" = 'args=' ] || exit 64\nprintf '%s\\n' '0 php-fpm: master process' '".$account['uid']." php-fpm: pool www' '".$account['uid']." php-fpm: pool www'\n");
    chmod($ps, 0755);
    $oldPath = getenv('PATH');
    $oldHttpUser = getenv('SYMSVEL_HTTP_USER');
    try {
        putenv('PATH='.$root.'/bin'.PATH_SEPARATOR.(string) $oldPath);
        putenv('SYMSVEL_HTTP_USER');
        check(RuntimePermissions::resolvePosixHttpAccount()['uid'] === $account['uid'], 'Setup writer detection must reuse the native FPM account resolver');
        file_put_contents($ps, "#!/bin/sh\nprintf '%s\\n' '".$account['uid']." php-fpm: pool www' '".$account['uid']." /usr/sbin/apache2'\n");
        check(RuntimePermissions::resolvePosixHttpAccount()['uid'] === $account['uid'], 'Matching HTTP identities should not prompt');
        $message = RuntimePermissions::prepare($root);
        check(str_contains($message, ' / '.$http.' ('), 'Automatic detection must actually apply ACLs: '.$message);
        file_put_contents($ps, "#!/bin/sh\nprintf '%s\\n' '0 /usr/sbin/httpd -k start' '".$account['uid']." /usr/sbin/httpd -k start'\n");
        $refused = false;
        try {
            RuntimePermissions::resolvePosixHttpAccount();
        } catch (RuntimeException $error) {
            $refused = str_contains($error->getMessage(), 'SYMSVEL_HTTP_USER');
        }
        check($refused, 'Apache-only detection must require an explicit PHP identity');
        $developer = posix_getpwuid(posix_geteuid());
        file_put_contents($ps, "#!/bin/sh\nprintf '%s\\n' '0 php-fpm: master process' '".$account['uid']." php-fpm: pool www' '".$developer['uid']." /opt/homebrew/opt/httpd/bin/httpd -D FOREGROUND'\n");
        try {
            RuntimePermissions::resolvePosixHttpAccount();
            throw new LogicException('Mixed Apache and FPM accounts must never select FPM silently');
        } catch (RuntimeException $error) {
            check(str_contains($error->getMessage(), 'SYMSVEL_HTTP_USER'), 'Mixed detection must explain the override');
        }
        putenv('SYMSVEL_HTTP_USER='.$developer['name']);
        check(RuntimePermissions::resolvePosixHttpAccount()['uid'] === $developer['uid'], 'Explicit mod_php identity must win');
        putenv('SYMSVEL_HTTP_USER='.$http);
        check(RuntimePermissions::resolvePosixHttpAccount()['uid'] === $account['uid'], 'Explicit account must override Apache ambiguity');
        putenv('SYMSVEL_HTTP_USER');
        file_put_contents($ps, "#!/bin/sh\nexit 0\n");
        check(RuntimePermissions::resolvePosixHttpAccount() === null, 'No HTTP worker must preserve CLI-only setup');
        $cliOnly = $root.'/cli-only';
        mkdir($cliOnly);
        RuntimePermissions::prepare($cliOnly);
        check(is_dir($cliOnly.'/var/cache') && is_dir($cliOnly.'/var/log'), 'CLI-only setup must create runtime anchors');
    } finally {
        putenv($oldPath === false ? 'PATH' : 'PATH='.$oldPath);
        putenv($oldHttpUser === false ? 'SYMSVEL_HTTP_USER' : 'SYMSVEL_HTTP_USER='.$oldHttpUser);
    }
    RuntimePermissions::prepare($root, $http);
    // The Setup adapter must delegate to the native launcher before returning
    // a trusted qualification indication. No actual privilege operation here;
    // Tooling's own two-account fixture exercises the physical handoff.
    $backend = $root.'/backend';
    $documents = $backend.'/vendor/symsvel-framework/module-documents/back/src';
    $tooling = $backend.'/vendor/symsvel-framework/tooling/bin';
    mkdir($documents, 0755, true);
    mkdir($tooling, 0755, true);
    file_put_contents($documents.'/DocumentsBundle.php', '<?php');
    $launcher = $tooling.'/symsvel-local-document-storage.php';
    file_put_contents($launcher, '<?php file_put_contents($argv[1]."/writer.json", json_encode(array_slice($argv, 1)));');
    $method = new ReflectionMethod(\SymSvelCli\Cli::class, 'prepareLocalDocumentWriter');
    $previous = getenv('SYMSVEL_HTTP_USER');
    try {
        putenv('SYMSVEL_HTTP_USER='.$http);
        $environment = $method->invoke(null, $backend, [
            'SYMSVEL_SETUP_DOCUMENT_WRITER_UID' => '0',
            'SYMSVEL_SETUP_DOCUMENT_WRITER_QUALIFIED' => 'untrusted',
        ]);
        check(json_decode(file_get_contents($backend.'/writer.json'), true) === [$backend, (string) $account['uid']], 'Native launcher delegation');
        check($environment['SYMSVEL_HTTP_USER'] === $account['name'], 'Wizard must receive the selected name');
        check($environment['SYMSVEL_SETUP_DOCUMENT_WRITER_UID'] === (string) $account['uid'], 'Trusted selected writer UID');
        check($environment['SYMSVEL_SETUP_DOCUMENT_WRITER_QUALIFIED'] === '1', 'Qualification flag only after successful native launcher');
        file_put_contents($launcher, '<?php exit(1);');
        $failed = false;
        try {
            $method->invoke(null, $backend, []);
        } catch (RuntimeException) {
            $failed = true;
        }
        check($failed, 'Failed native qualification must prevent the wizard');
        unlink($launcher);
        $environment = $method->invoke(null, $backend, ['SYMSVEL_SETUP_DOCUMENT_WRITER_QUALIFIED' => '1']);
        check(!isset($environment['SYMSVEL_SETUP_DOCUMENT_WRITER_QUALIFIED']), 'Older Tooling cannot advertise qualification');
    } finally {
        putenv($previous === false ? 'SYMSVEL_HTTP_USER' : 'SYMSVEL_HTTP_USER='.$previous);
    }
    // Existing warmed cache and new directories created after initial ACLs.
    runAclTest(['sudo', '-n', '-u', $http, 'mkdir', $root.'/var/cache/dev/twig/7d']);
    runAclTest(['sudo', '-n', '-u', $http, 'touch', $root.'/var/cache/dev/twig/old.php']);
    runAclTest(['sudo', '-n', '-u', $http, 'sh', '-c', 'printf "HTTP" >> "$1"', 'sh', $root.'/var/cache/dev/twig/old.php']);
    check(str_ends_with((string) file_get_contents($root.'/var/cache/dev/twig/old.php'), 'HTTP'), 'HTTP must write existing cache');
    // Symfony/Twig mkdir requests 0777; Linux default ACLs are masked
    // by the requested group bits, not by umask when a default ACL exists.
    mkdir($root.'/var/cache/dev_new', 0777);
    runAclTest(['sudo', '-n', '-u', $http, 'mkdir', $root.'/var/cache/dev_new/twig']);
    runAclTest(['sudo', '-n', '-u', $http, 'touch', $root.'/var/log/dev.log']);
    check(file_put_contents($root.'/var/log/dev.log', "CLI\n", FILE_APPEND) !== false, 'CLI must write HTTP-created log');
    check(mkdir($root.'/var/cache/dev_new/twig/cli'), 'CLI must write HTTP-created directory');
    // Mimic Twig's temporary-file publication and cross-user invalidation.
    runAclTest(['sudo', '-n', '-u', $http, 'sh', '-c', 'p=$(mktemp "$1/cache.XXXXXX") && printf "compiled" > "$p" && mv "$p" "$1/compiled.php" && chmod 644 "$1/compiled.php"', 'sh', $root.'/var/cache/dev_new/twig']);
    check(file_get_contents($root.'/var/cache/dev_new/twig/compiled.php') === 'compiled', 'CLI must read HTTP-published cache');
    check(unlink($root.'/var/cache/dev_new/twig/compiled.php'), 'CLI must invalidate HTTP-published cache');
    if (PHP_OS_FAMILY === 'Linux') {
        mkdir($root.'/var/cache/restricted', 0755);
        runAclTest(['sudo', '-n', '-u', $http, 'test', '!', '-w', $root.'/var/cache/restricted']);
    }
    runAclTest(['sudo', '-n', '-u', $http, 'test', '!', '-w', $root.'/var/app.sqlite']);
    symlink($root.'/var/app.sqlite', $root.'/var/cache/outside');
    $refused = false;
    try {
        RuntimePermissions::prepare($root, $http);
    } catch (RuntimeException $e) {
        $refused = str_contains($e->getMessage(), 'Symbolic link refused');
    }
    check($refused, 'Symlink must be rejected before ACL mutation');
    unlink($root.'/var/cache/outside');
    runAclTest(['sudo', '-n', '-u', $http, 'test', '!', '-w', $root.'/var/app.sqlite']);
    echo "Real cross-user ACL test OK.\n";
} finally {
    runAclTest(['sudo', '-n', 'rm', '-rf', '--', $root]);
}
