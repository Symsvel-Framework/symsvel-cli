<?php

declare(strict_types=1);

function expect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function executeCli(array $arguments, string $cwd): array
{
    $command = [PHP_BINARY, dirname(__DIR__).'/bin/symsvel', ...$arguments];
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd);
    expect(is_resource($process), 'Unable to start standalone CLI');
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return [proc_close($process), (string) $stdout, (string) $stderr];
}

function removeTree(string $path): void
{
    if (!is_dir($path)) {
        return;
    }
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($items as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($path);
}

// Runtime ACLs must precede Composer's first cache warmup.
$permissionSource = (string) file_get_contents(dirname(__DIR__).'/src/Cli.php');
$aclPosition = strpos($permissionSource, 'RuntimePermissions::prepare($backend, $httpName)');
$installPosition = strpos($permissionSource, "self::run(['composer', 'install'");
expect($aclPosition !== false && $installPosition !== false && $aclPosition < $installPosition, 'ACL preparation must precede Composer install');
expect(!str_contains($permissionSource, 'Run symsvel permissions:fix before HTTP use.'), 'ACL preparation failure must not be swallowed');
$identityPosition = strpos($permissionSource, 'RuntimePermissions::resolvePosixHttpAccount(null, true)');
$createPosition = strpos($permissionSource, 'self::run($create, getcwd());');
expect($identityPosition !== false && $createPosition !== false && $identityPosition < $createPosition, 'HTTP identity ambiguity must be refused before project creation');

// Regression: the explicit post-install module sync must remain inside the
// SYMSVEL_DEFER_BUILDS scope, otherwise it starts all Svelte builds before setup.
$cliSource = (string) file_get_contents(dirname(__DIR__).'/src/Cli.php');
expect(str_contains($cliSource, "\$create[] = 'dev-dev';"), 'Dev project skeleton must resolve Git dev branch');
expect(!str_contains($cliSource, "'--no-cache'"), 'Native VCS bootstrap must permit Composer GitDriver cache fallback');
expect(str_contains($cliSource, 'symsvel-framework/tooling:dev-dev'), 'Dev Tooling must resolve Git dev branch');
expect(str_contains($cliSource, 'symsvel-framework/core:dev-dev'), 'Dev Core must resolve Git dev branch');
expect(str_contains($cliSource, "\$package.':dev-dev'"), 'Native modules must resolve Git dev branch');
$deferStart = strpos($cliSource, "putenv('SYMSVEL_DEFER_BUILDS=1');");
$explicitSync = strpos($cliSource, "self::run([PHP_BINARY, 'scripts/symsvel-module-sync.php'], \$backend);", $deferStart ?: 0);
$deferRestore = strpos($cliSource, "putenv('SYMSVEL_DEFER_BUILDS');", $deferStart ?: 0);
expect($deferStart !== false && $explicitSync !== false && $deferRestore !== false && $deferStart < $explicitSync && $explicitSync < $deferRestore, 'Module sync must run before deferred-build environment is restored');

// All optional choices must precede project creation, not only module installation.
$selection = strpos($cliSource, 'OptionalModuleCatalogue::select(');
$creation = strpos($cliSource, "self::run(\$create, getcwd());");
expect($selection !== false && $creation !== false && $selection < $creation, 'Module selection must precede creation');
expect(!str_contains($cliSource, "require_once \$backend.'/vendor/autoload.php';"), 'CLI selection must not depend on a generated project');

// The local Setup wizard no longer uses a token and must be resumable
// after the database phase, including when a static build failed.
$setupStart = strpos($cliSource, 'private static function setup(');
$setupEnd = strpos($cliSource, 'private static function openBrowser(', $setupStart ?: 0);
expect($setupStart !== false && $setupEnd !== false, 'Setup entry point missing');
$setupSource = substr($cliSource, $setupStart, $setupEnd - $setupStart);
expect(!str_contains($setupSource, 'setup-token') && !str_contains($setupSource, 'Jeton'), 'Obsolete Setup token must not be required or displayed');
expect(str_contains($setupSource, "'database_ready'"), 'Setup wizard must resume after database phase');

expect(str_contains($setupSource, 'SYMSVEL_SETUP_NPM'), 'Wizard must propagate resolved npm to PHP server');
expect(str_contains($setupSource, '$environment,'), 'Wizard must pass explicit process environment');
$documentPreflight = strpos($setupSource, 'self::prepareLocalDocumentWriter($backend, $environment, $httpName)');
$wizardStart = strpos($setupSource, '$process = proc_open(');
expect($documentPreflight !== false && $wizardStart !== false && $documentPreflight < $wizardStart, 'Document storage must be qualified before the wizard opens');
expect(str_contains($setupSource, 'symsvel-local-document-storage.php'), 'CLI must delegate document preparation to Tooling');
expect(!str_contains($setupSource, 'npm-trace.log') && !str_contains($setupSource, "var_export(getenv('PATH')"), 'Setup must not persist local environment traces');

$temporary = sys_get_temp_dir().'/symsvel-cli-smoke-'.bin2hex(random_bytes(6));
mkdir($temporary, 0775, true);

try {
    // Doctor must report the native Documents PHP requirement.
    [$status, $out] = executeCli(['doctor'], $temporary);
    expect(extension_loaded('fileinfo') && str_contains($out, 'PHP ext-fileinfo'), 'Doctor must report native fileinfo prerequisite');
    // On PHP builds where fileinfo is a shared extension, -n disables it.
    // Prove the real CLI fails before creating a project or invoking Composer.
    $process = proc_open([PHP_BINARY, '-n', '-r', 'exit(extension_loaded("fileinfo") ? 1 : 0);'],
        [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
    expect(is_resource($process), 'Unable to inspect PHP without ini');
    if (proc_close($process) === 0) {
        $process = proc_open([PHP_BINARY, '-n', dirname(__DIR__).'/bin/symsvel', 'create-project', '--dev', '--components=bo'],
            [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $temporary);
        expect(is_resource($process), 'Unable to run missing-fileinfo test');
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        expect(proc_close($process) === 1 && str_contains($stderr, 'Missing prerequisite: PHP ext-fileinfo')
            && !file_exists($temporary.'/backend'), 'Missing fileinfo must fail before creating a project');
    }

    [$status, $out] = executeCli(['--version'], $temporary);
    expect($status === 0 && trim($out) === 'SymSvel CLI 0.5.0', 'Stable CLI must report the matching release version');

    [$status, $out] = executeCli(['--help'], $temporary);
    expect($status === 0 && str_contains($out, 'make:module'), 'Help must advertise make:module');
    expect(str_contains($out, '[--bootstrap]'), 'Help must advertise bootstrap require mode');
    expect(str_contains($out, 'update [back|bo|app|front|package]'), 'Help must advertise Back update');
    expect(str_contains($cliSource, "'--prefer-source', '--keep-vcs'"), 'Creation must preserve exact native source checkout');
    expect(str_contains($cliSource, "'record-back'"), 'Creation must record Back provenance before setup');

    [$status, , $error] = executeCli(['update', 'back', '--dev'], $temporary);
    expect($status !== 0 && str_contains($error, 'additional arguments'), 'Back update must reject options and extra targets');

    [$status, , $error] = executeCli(['make:module'], $temporary);
    expect($status !== 0 && str_contains($error, 'Name required'), 'Missing module name must fail');

    // Framework workspace: standalone CLI invokes the ModuleMaker source in Tooling.
    $framework = $temporary.'/framework-workspace';
    $toolingModule = $framework.'/framework/tools/src/Module';
    mkdir($toolingModule, 0775, true);
    file_put_contents($toolingModule.'/ModuleMaker.php', <<<'PHP'
<?php
namespace SymSvel\Tooling\Module;
final class ModuleMaker
{
    public function create(string $workspace, string $name, string $vendor = 'symsvel-framework', string $scopes = 'back'): string
    {
        $destination = $workspace.'/modules/'.$name;
        mkdir($destination, 0775, true);
        file_put_contents($destination.'/invocation.json', json_encode([
            'vendor' => $vendor, 'scopes' => $scopes,
        ], JSON_THROW_ON_ERROR));
        return $destination;
    }
}
PHP);
    mkdir($framework.'/nested', 0775, true);
    [$status, $out, $error] = executeCli(['make:module', 'documents', '--scopes=back,front', '--vendor=acme'], $framework.'/nested');
    expect($status === 0, 'Framework ModuleMaker invocation failed: '.$error);
    expect(str_contains($out, $framework.'/modules/documents'), 'Framework destination mismatch');
    $invocation = json_decode((string) file_get_contents($framework.'/modules/documents/invocation.json'), true, 512, JSON_THROW_ON_ERROR);
    expect($invocation === ['vendor' => 'acme', 'scopes' => 'back,front'], 'Framework arguments mismatch');

    // Current framework layout: independent sibling Git repositories.
    $sibling = $temporary.'/sibling-workspace';
    mkdir($sibling.'/symsvel-cli', 0775, true);
    mkdir($sibling.'/symsvel-tooling/src/Module', 0775, true);
    copy($toolingModule.'/ModuleMaker.php', $sibling.'/symsvel-tooling/src/Module/ModuleMaker.php');
    [$status, $out, $error] = executeCli(['make:module', 'mail', '--scopes=back,bo'], $sibling);
    expect($status === 0, 'Sibling workspace ModuleMaker invocation failed: '.$error);
    expect(str_contains($out, $sibling.'/modules/mail'), 'Sibling workspace destination mismatch');
    [$status, $out, $error] = executeCli(['make:module', 'mail-two', '--workspace='.$sibling], $temporary);
    expect($status === 0, 'Explicit sibling workspace resolution failed: '.$error);

    // Project workspace: the CLI delegates to the installed Symfony command.
    $project = $temporary.'/customer-project';
    $backend = $project.'/backend';
    mkdir($backend.'/bin', 0775, true);
    file_put_contents($backend.'/composer.json', json_encode([
        'require' => ['symsvel-framework/core' => '^1.0'],
    ], JSON_THROW_ON_ERROR));
    file_put_contents($backend.'/bin/console', <<<'PHP'
<?php
file_put_contents(__DIR__.'/../delegation.json', json_encode(array_slice($argv, 1), JSON_THROW_ON_ERROR));
PHP);
    // Module migrations must preserve the original cwd when delegating to Tooling.
    mkdir($project.'/modules/catalogue/back/src/Entity', 0775, true);
    [$status, , $error] = executeCli(['module:migrate'], $project.'/modules/catalogue/back/src/Entity');
    expect($status === 0, 'Module migration cwd delegation failed: '.$error);
    $delegatedMigration = json_decode((string) file_get_contents($backend.'/delegation.json'), true, 512, JSON_THROW_ON_ERROR);
    expect(in_array('symsvel:module:migrate', $delegatedMigration, true), 'Module migration must delegate to Tooling');
    expect(in_array('--workspace='.$project, $delegatedMigration, true), 'Module migration workspace mismatch');
    expect(in_array('--cwd='.$project.'/modules/catalogue/back/src/Entity', $delegatedMigration, true), 'Module migration original cwd mismatch');
    expect($delegatedMigration === [
        'symsvel:module:migrate',
        '--workspace='.$project,
        '--cwd='.$project.'/modules/catalogue/back/src/Entity',
        '--no-interaction',
    ], 'Module migration delegation must preserve exact Tooling contract');

    [$status, , $error] = executeCli(['module:migrate', '--workspace='.$project, '--workspace='.$project], $project);
    expect($status !== 0 && str_contains($error, 'Duplicate --workspace'), 'Duplicate workspace option must fail before delegation');

    [$status, , $error] = executeCli(['module:migrate', 'Catalogue', 'Unexpected'], $project);
    expect($status !== 0 && str_contains($error, 'Unknown argument'), 'Extra module argument must fail before delegation');


    [$status, , $error] = executeCli(['module:migrate', 'OtherModule'], $project);
    expect($status === 0, 'Explicit module migration delegation failed: '.$error);
    $delegatedMigration = json_decode((string) file_get_contents($backend.'/delegation.json'), true, 512, JSON_THROW_ON_ERROR);
    expect(in_array('OtherModule', $delegatedMigration, true), 'Explicit module argument not forwarded');

    [$status, , $error] = executeCli(['module:migrate', '--workspace='], $project);
    expect($status !== 0 && str_contains($error, 'Empty --workspace value'), 'Empty workspace option must fail');

    [$status, , $error] = executeCli(['make:module', 'catalogue', '--vendor=acme', '--scopes=bo,app'], $project);
    expect($status === 0, 'Project Tooling delegation failed: '.$error);
    $delegated = json_decode((string) file_get_contents($backend.'/delegation.json'), true, 512, JSON_THROW_ON_ERROR);
    expect($delegated === [
        'symsvel:make:module',
        'catalogue',
        '--workspace='.$project,
        '--scopes=bo,app',
        '--vendor=acme',
        '--no-interaction',
    ], 'Delegated Symfony command arguments mismatch');

    [$status, , $error] = executeCli(['setup:finalize', '--unexpected'], $project);
    expect($status !== 0 && str_contains($error, 'does not accept'), 'Setup finalization must reject unexpected arguments');
    [$status, , $error] = executeCli(['setup:finalize'], $project);
    expect($status === 0, 'Setup finalization delegation failed: '.$error);
    $delegated = json_decode((string) file_get_contents($backend.'/delegation.json'), true, 512, JSON_THROW_ON_ERROR);
    expect($delegated === ['symsvel:setup:finalize', '--no-interaction'], 'Setup finalization delegation mismatch');

    // Validate native manifest before invoking Composer.
    $manifest = $backend.'/config/symsvel-native-modules.json';
    mkdir(dirname($manifest), 0775, true);
    require_once dirname(__DIR__).'/src/Cli.php';
    $installNative = new ReflectionMethod(\SymSvelCli\Cli::class, 'installNativeModules');
    // --dev must drop release-only Satis without removing unrelated repositories.
    $removeSatis = new ReflectionMethod(\SymSvelCli\Cli::class, 'removeSatisRepository');
    file_put_contents($backend.'/composer.json', json_encode([
        'require' => ['symsvel-framework/core' => '^1.0'],
        'repositories' => [
            ['type' => 'composer', 'url' => 'https://packages.symsvel.com/'],
            ['type' => 'composer', 'url' => 'https://third-party.example/repository'],
            ['type' => 'vcs', 'url' => 'https://github.com/Symsvel-Framework/symsvel-core.git'],
        ],
    ], JSON_THROW_ON_ERROR));
    $removeSatis->invoke(null, $backend);
    $repositories = json_decode((string) file_get_contents($backend.'/composer.json'), true, 512, JSON_THROW_ON_ERROR)['repositories'];
    expect(count($repositories) === 2, 'Dev repository cleanup must remove only Satis');
    expect($repositories[0]['url'] === 'https://third-party.example/repository', 'Third-party Composer repository must remain');
    expect($repositories[1]['type'] === 'vcs', 'GitHub VCS repository must remain');
    $removeSatis->invoke(null, $backend);
    expect(count(json_decode((string) file_get_contents($backend.'/composer.json'), true, 512, JSON_THROW_ON_ERROR)['repositories']) === 2, 'Dev repository cleanup must be idempotent');

    foreach ([
        [['schema' => 99, 'modules' => []], 'Invalid native module manifest version'],
        [['schema' => 1, 'modules' => ['../../invalid']], 'Invalid native module'],
    ] as [$payload, $expectedError]) {
        file_put_contents($manifest, json_encode($payload, JSON_THROW_ON_ERROR));
        try {
            $installNative->invoke(null, $backend, false, 'bo');
            throw new RuntimeException('Invalid native manifest accepted');
        } catch (RuntimeException $error) {
            expect(str_contains($error->getMessage(), $expectedError), 'Native manifest validation failed');
        }
    }
    // Confirm that a valid manifest delegates each native module to the
    // transaction launcher with the bootstrap flag, without running Composer.
    mkdir($backend.'/scripts', 0775, true);
    $launcher = $backend.'/scripts/symsvel-composer-transaction.php';
    file_put_contents($launcher, <<<'PHP'
<?php
file_put_contents(__DIR__.'/../native-invocation.json', json_encode(array_slice($argv, 1), JSON_THROW_ON_ERROR));
PHP);
    file_put_contents($manifest, json_encode([
        'schema' => 1,
        'modules' => ['symsvel-framework/module-roles'],
    ], JSON_THROW_ON_ERROR));
    $installNative->invoke(null, $backend, false, 'bo');
    $invocation = json_decode((string) file_get_contents($backend.'/native-invocation.json'), true, 512, JSON_THROW_ON_ERROR);
    expect($invocation === ['require', 'symsvel-framework/module-roles', '--bootstrap'], 'Native bootstrap invocation mismatch');
    unlink($backend.'/native-invocation.json');
    $beforeBootstrapRepositories = (string) file_get_contents($backend.'/composer.json');
    $installNative->invoke(null, $backend, true, 'bo');
    $invocation = json_decode((string) file_get_contents($backend.'/native-invocation.json'), true, 512, JSON_THROW_ON_ERROR);
    expect($invocation === ['require', 'symsvel-framework/module-roles:dev-dev', '--bootstrap'], 'Native dev bootstrap invocation mismatch');
    expect(file_get_contents($backend.'/composer.json') === $beforeBootstrapRepositories, 'CLI bootstrap must not mutate Composer repositories outside Tooling transaction');
    unlink($backend.'/native-invocation.json');
    // All native modules must be sent in one Composer transaction.
    file_put_contents($manifest, json_encode([
        'schema' => 1,
        'modules' => ['symsvel-framework/module-admins', 'symsvel-framework/module-roles'],
    ], JSON_THROW_ON_ERROR));
    $installNative->invoke(null, $backend, true, 'bo');
    $invocation = json_decode((string) file_get_contents($backend.'/native-invocation.json'), true, 512, JSON_THROW_ON_ERROR);
    expect($invocation === ['require', 'symsvel-framework/module-admins:dev-dev', 'symsvel-framework/module-roles:dev-dev', '--bootstrap'], 'Native batch bootstrap invocation mismatch');
    unlink($backend.'/native-invocation.json');
    // Native first, optional second; failure in the first must stop the second.
    $guard = $backend.'/vendor/symsvel-framework/tooling/src/Composer/OptionalBootstrapGuard.php';
    mkdir(dirname($guard), 0775, true);
    file_put_contents($guard, '<?php // capability fixture');
    $originalLauncher = file_get_contents($launcher);
    file_put_contents($launcher, <<<'PHP'
<?php
$arguments = array_slice($argv, 1);
file_put_contents(dirname(__DIR__).'/bootstrap-invocations.jsonl', json_encode($arguments, JSON_THROW_ON_ERROR).PHP_EOL, FILE_APPEND);
if (file_exists(dirname(__DIR__).'/fail-native') && in_array('--bootstrap', $arguments, true)) exit(17);
PHP
    );
    $installProjectModules = new ReflectionMethod(\SymSvelCli\Cli::class, 'installProjectModules');
    foreach ([true, false] as $devMode) {
        $suffix = $devMode ? ':dev-dev' : '';
        $installProjectModules->invoke(null, $backend, $devMode, 'all', ['symsvel-framework/module-demo']);
        $calls = array_map(static fn (string $line): array => json_decode($line, true, 512, JSON_THROW_ON_ERROR), file($backend.'/bootstrap-invocations.jsonl', FILE_IGNORE_NEW_LINES));
        expect($calls === [
            ['require', 'symsvel-framework/module-admins'.$suffix, 'symsvel-framework/module-roles'.$suffix, '--bootstrap'],
            ['require', 'symsvel-framework/module-demo'.$suffix, '--bootstrap-optional'],
        ], 'Native and optional bootstrap stages must remain separate and ordered');
        unlink($backend.'/bootstrap-invocations.jsonl');
    }
    $installProjectModules->invoke(null, $backend, true, 'all', []);
    $calls = file($backend.'/bootstrap-invocations.jsonl', FILE_IGNORE_NEW_LINES);
    expect(count($calls) === 1 && str_contains($calls[0], '"--bootstrap"'), 'No optional transaction for an empty selection');
    unlink($backend.'/bootstrap-invocations.jsonl');
    touch($backend.'/fail-native');
    try {
        $installProjectModules->invoke(null, $backend, true, 'all', ['symsvel-framework/module-demo']);
        throw new LogicException('Native failure accepted');
    } catch (RuntimeException) {}
    expect(count(file($backend.'/bootstrap-invocations.jsonl', FILE_IGNORE_NEW_LINES)) === 1, 'Optional transaction started after failed native bootstrap');
    unlink($backend.'/fail-native');
    unlink($backend.'/bootstrap-invocations.jsonl');
    unlink($guard);
    file_put_contents($launcher, $originalLauncher);
    // App-specific modules must not be installed when App is absent.
    file_put_contents($manifest, json_encode([
        'schema' => 1,
        'modules' => [],
        'components' => ['app' => ['symsvel-framework/module-users']],
    ], JSON_THROW_ON_ERROR));
    $installNative->invoke(null, $backend, false, 'bo');
    expect(!is_file($backend.'/native-invocation.json'), 'Users must not install without App');
    $installNative->invoke(null, $backend, false, 'app');
    $invocation = json_decode((string) file_get_contents($backend.'/native-invocation.json'), true, 512, JSON_THROW_ON_ERROR);
    expect($invocation === ['require', 'symsvel-framework/module-users', '--bootstrap'], 'App must install Users');
    unlink($backend.'/native-invocation.json');
    // Documents is shared by every native project; only Users depends on App.
    // The fixture exercises the manifest-driven transaction, not a CLI list.
    file_put_contents($manifest, json_encode([
        'schema' => 1,
        'modules' => ['symsvel-framework/module-roles', 'symsvel-framework/module-documents'],
        'components' => ['app' => ['symsvel-framework/module-users']],
    ], JSON_THROW_ON_ERROR));
    foreach (['bo', 'front', 'app', 'all'] as $variant) {
        $installNative->invoke(null, $backend, true, $variant);
        $expected = ['require', 'symsvel-framework/module-roles:dev-dev', 'symsvel-framework/module-documents:dev-dev'];
        if (in_array($variant, ['app', 'all'], true)) {
            $expected[] = 'symsvel-framework/module-users:dev-dev';
        }
        $expected[] = '--bootstrap';
        $invocation = json_decode((string) file_get_contents($backend.'/native-invocation.json'), true, 512, JSON_THROW_ON_ERROR);
        expect($invocation === $expected, 'Native Documents bootstrap mismatch: '.$variant);
        unlink($backend.'/native-invocation.json');
    }
    unlink($launcher);
    rmdir($backend.'/scripts');
    require_once dirname(__DIR__).'/vendor/autoload.php';
    $reconcile = new ReflectionMethod(\SymSvelCli\Cli::class, 'reconcileOptionalModules');
    expect($reconcile->invoke(null, $backend, 'all', ['symsvel-framework/module-documents', 'symsvel-framework/module-demo']) === ['symsvel-framework/module-demo'], 'Active native package must not be added as optional');
    try {
        $reconcile->invoke(null, $backend, 'bo', ['symsvel-framework/module-users']);
        throw new LogicException('Inactive native package accepted as optional');
    } catch (RuntimeException) {}
    unlink($manifest);

    // Every maintenance command must reject missing or invalid provenance.
    [$status, , $error] = executeCli(['update', 'app'], $project);
    expect($status !== 0 && str_contains($error, 'SymSvel channel missing'), 'Component update must reject missing provenance');
    [$status, , $error] = executeCli(['update'], $project);
    expect($status !== 0 && str_contains($error, 'SymSvel channel missing'), 'Composer update must reject missing provenance');
    $projectChannel = new ReflectionMethod(\SymSvelCli\Cli::class, 'persistProjectChannel');
    $projectChannel->invoke(null, $backend, 'dev');
    $channelFile = $backend.'/.symsvel/project.json';
    expect(json_decode((string) file_get_contents($channelFile), true)['channel'] === 'dev', 'Dev channel must persist');
    try {
        $projectChannel->invoke(null, $backend, 'stable');
        throw new RuntimeException('Channel switch must be refused');
    } catch (RuntimeException $error) {
        expect(str_contains($error->getMessage(), 'already exists'), 'Channel switch rejection mismatch');
    }
    file_put_contents($channelFile, '{"schema":1,"channel":"invalid"}');
    [$status, , $error] = executeCli(['update', 'app'], $project);
    expect($status !== 0 && str_contains($error, 'Invalid SymSvel channel'), 'Component update must reject invalid provenance');
    file_put_contents($channelFile, json_encode(['schema' => 1, 'channel' => 'dev'], JSON_THROW_ON_ERROR));

    // Package require automatically inherits the persisted development channel.
    mkdir($backend.'/scripts', 0775, true);
    file_put_contents($launcher, <<<'PHP'
<?php
file_put_contents(__DIR__.'/../package-invocation.json', json_encode(array_slice($argv, 1), JSON_THROW_ON_ERROR));
PHP);
    [$status, , $error] = executeCli(['require', 'symsvel-framework/module-demo'], $project);
    expect($status === 0, 'Dev package require failed: '.$error);
    $invocation = json_decode((string) file_get_contents($backend.'/package-invocation.json'), true, 512, JSON_THROW_ON_ERROR);
    expect($invocation === ['require', 'symsvel-framework/module-demo', '--dev'], 'Dev require must inherit project channel');
    [$status, $out, $error] = executeCli(['require', 'psr/log', '--fixture-token=private-fixture-value'], $project);
    expect($status === 0 && !str_contains($out, 'private-fixture-value') && !str_contains($error, 'private-fixture-value'), 'CLI must not echo arbitrary transaction arguments');
    expect(json_decode((string) file_get_contents($backend.'/package-invocation.json'), true, 512, JSON_THROW_ON_ERROR) === ['require', 'psr/log', '--fixture-token=private-fixture-value'], 'CLI must forward arguments unchanged');
    [$status, , $error] = executeCli(['require', 'psr/log'], $project);
    expect($status === 0, 'Third-party package require failed: '.$error);
    $invocation = json_decode((string) file_get_contents($backend.'/package-invocation.json'), true, 512, JSON_THROW_ON_ERROR);
    expect($invocation === ['require', 'psr/log'], 'Third-party package must not inherit SymSvel dev-main');
    [$status, , $error] = executeCli(['require', 'symsvel-framework/module-demo:^1.0'], $project);
    expect($status === 0, 'Explicit package constraint failed: '.$error);
    $invocation = json_decode((string) file_get_contents($backend.'/package-invocation.json'), true, 512, JSON_THROW_ON_ERROR);
    expect($invocation === ['require', 'symsvel-framework/module-demo:^1.0'], 'Explicit constraint must remain unchanged by the CLI');
    [$status, , $error] = executeCli(['require', 'symsvel-framework/module-demo', '^1.0'], $project);
    expect($status === 0, 'Separate explicit constraint failed: '.$error);
    $invocation = json_decode((string) file_get_contents($backend.'/package-invocation.json'), true, 512, JSON_THROW_ON_ERROR);
    expect($invocation === ['require', 'symsvel-framework/module-demo', '^1.0'], 'Separate explicit constraint must not be overridden');
    [$status, , $error] = executeCli(['require', 'symsvel-framework/module-demo', '--no-interaction'], $project);
    expect($status === 0, 'Dev require with Composer option failed: '.$error);
    $invocation = json_decode((string) file_get_contents($backend.'/package-invocation.json'), true, 512, JSON_THROW_ON_ERROR);
    expect($invocation === ['require', 'symsvel-framework/module-demo', '--no-interaction', '--dev'], 'Composer option must not be mistaken for version constraint');
    [$status, , $error] = executeCli(['update', 'symsvel-framework/module-demo'], $project);
    expect($status === 0, 'Dev package update failed: '.$error);
    $invocation = json_decode((string) file_get_contents($backend.'/package-invocation.json'), true, 512, JSON_THROW_ON_ERROR);
    expect($invocation === ['update', 'symsvel-framework/module-demo'], 'Package update must preserve Composer lock constraints');
    [$status, , $error] = executeCli(['require', 'symsvel-framework/module-demo', '--dev'], $project);
    expect($status !== 0 && str_contains($error, 'reserved for create-project'), 'Per-command --dev must be rejected');
    unlink($backend.'/package-invocation.json');
    file_put_contents($channelFile, json_encode(['schema' => 1, 'channel' => 'stable'], JSON_THROW_ON_ERROR));
    [$status, , $error] = executeCli(['require', 'symsvel-framework/module-demo'], $project);
    expect($status === 0, 'Stable package require failed: '.$error);
    $invocation = json_decode((string) file_get_contents($backend.'/package-invocation.json'), true, 512, JSON_THROW_ON_ERROR);
    expect($invocation === ['require', 'symsvel-framework/module-demo'], 'Stable require must not select dev-main');
    [$status, , $error] = executeCli(['update', 'symsvel-framework/module-demo'], $project);
    expect($status === 0, 'Stable package update failed: '.$error);
    $invocation = json_decode((string) file_get_contents($backend.'/package-invocation.json'), true, 512, JSON_THROW_ON_ERROR);
    expect($invocation === ['update', 'symsvel-framework/module-demo'], 'Stable update must retain package target');
    [$status, , $error] = executeCli(['remove', 'symsvel-framework/module-demo'], $project);
    expect($status === 0, 'Stable package remove failed: '.$error);
    $invocation = json_decode((string) file_get_contents($backend.'/package-invocation.json'), true, 512, JSON_THROW_ON_ERROR);
    expect($invocation === ['remove', 'symsvel-framework/module-demo'], 'Remove must not rewrite package target');
    unlink($backend.'/package-invocation.json');
    unlink($launcher);
    rmdir($backend.'/scripts');
    file_put_contents($channelFile, json_encode(['schema' => 1, 'channel' => 'dev'], JSON_THROW_ON_ERROR));

    // Back uses the standalone Tooling launcher, not the Symfony kernel or a package named back.
    mkdir($backend.'/scripts');
    file_put_contents($launcher, <<<'PHP'
<?php
file_put_contents(__DIR__.'/../back-invocation.json', json_encode(array_slice($argv, 1), JSON_THROW_ON_ERROR));
PHP);
    [$status, , $error] = executeCli(['update', 'back'], $project);
    expect($status === 0, 'Back update delegation failed: '.$error);
    expect(json_decode((string) file_get_contents($backend.'/back-invocation.json'), true) === ['update-back'], 'Back update must delegate to native transaction');
    unlink($backend.'/back-invocation.json');
    unlink($launcher);
    rmdir($backend.'/scripts');

    // Component updates must reach Tooling, never Composer's package transaction.
    [$status, , $error] = executeCli(['update', 'app'], $project);
    expect($status === 0, 'Component update delegation failed: '.$error);
    $delegated = json_decode((string) file_get_contents($backend.'/delegation.json'), true, 512, JSON_THROW_ON_ERROR);
    expect($delegated === [
        'symsvel:component:update',
        'app',
        '--no-interaction',
    ], 'Component update must delegate to Tooling');

    // Documentation is an explicit maintenance command, never triggered by Setup.
    [$status, , $error] = executeCli(['documentation:sync'], $project);
    expect($status === 0, 'Documentation maintenance delegation failed: '.$error);
    $delegated = json_decode((string) file_get_contents($backend.'/delegation.json'), true, 512, JSON_THROW_ON_ERROR);
    expect($delegated === ['symsvel:documentation:sync', '--no-interaction'], 'Documentation must delegate solely to Tooling');
    [$status, , $error] = executeCli(['documentation:sync', '--unexpected'], $project);
    expect($status !== 0 && str_contains($error, 'does not accept'), 'Documentation must reject unapproved options');

    // The local developer site is a separate explicit operation.
    $builderCommand = $backend.'/vendor/symsvel-framework/tooling/src/Command';
    mkdir($builderCommand, 0775, true);
    file_put_contents($builderCommand.'/SymSvelDevDocumentationBuildCommand.php', '<?php');
    [$status, , $error] = executeCli(['documentation:build-dev'], $project);
    expect($status === 0, 'Developer documentation build delegation failed: '.$error);
    $delegated = json_decode((string) file_get_contents($backend.'/delegation.json'), true, 512, JSON_THROW_ON_ERROR);
    expect($delegated === ['symsvel:documentation:build-dev', '--no-interaction'], 'Developer documentation must delegate to Tooling');
    [$status, , $error] = executeCli(['documentation:build-dev', '--unexpected'], $project);
    expect($status !== 0 && str_contains($error, 'does not accept'), 'Developer documentation must reject unapproved options');

    // --workspace must work even when invoked outside the selected project.
    unlink($backend.'/delegation.json');
    [$status, , $error] = executeCli(['make:module', 'explicit', '--workspace='.$project], $temporary);
    expect($status === 0, 'Explicit project workspace failed: '.$error);
    $delegated = json_decode((string) file_get_contents($backend.'/delegation.json'), true, 512, JSON_THROW_ON_ERROR);
    expect($delegated[1] === 'explicit' && $delegated[2] === '--workspace='.$project, 'Explicit workspace not used');

    echo "CLI smoke tests: OK\n";
} finally {
    removeTree($temporary);
}
