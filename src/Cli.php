<?php

declare(strict_types=1);

namespace SymSvelCli;

require_once __DIR__.'/OptionalModuleCatalogue.php';

final class Cli
{
    private const VERSION = '0.5.0';

    public static function main(array $args): int
    {
        $command = array_shift($args) ?? 'help';
        try {
            $result = match ($command) {
                'help', '--help', '-h' => self::help(),
                '--version', '-V', 'version' => self::version(),
                'doctor' => self::doctor($args),
                'permissions:fix' => self::fixPermissions($args),
                'create-project' => self::createProject($args),
                'setup' => self::setup($args),
                'setup:finalize' => self::finalizeSetup($args),
                'documentation:sync' => self::syncDocumentation($args),
                'documentation:build-dev' => self::buildDeveloperDocumentation($args),
                'make:module' => self::makeModule($args),
                'module:migrate' => self::moduleMigrate($args),
                'update' => self::update($args),
                'recovery:status', 'recovery:finalize' => self::recovery($command, $args),
                'require', 'remove' => self::composer($command, $args),
                default => throw new \RuntimeException("Unknown command: $command"),
            };
            if ($result === 0 && !in_array($command, ['--version', '-V', 'version', 'setup:finalize'], true)) {
                try {
                    require_once __DIR__.'/UpdateNotice.php';
                    if (UpdateNotice::enabled()) {
                        UpdateNotice::show(self::findBackend(getcwd()), self::VERSION);
                    }
                } catch (\Throwable) {
                    // An optional notice must never affect command status.
                }
            }
            return $result;
        } catch (OptionalSelectionCancelled $e) {
            return 130;
        } catch (\Throwable $e) {
            fwrite(STDERR, "[symsvel] ".$e->getMessage().PHP_EOL);
            return 1;
        }
    }

    private static function help(): int
    {
        echo <<<'HELP'
SymSvel CLI (development)

Usage:
  symsvel doctor
  symsvel permissions:fix [--http-user=ACCOUNT]  # Local cache/log ACLs
  symsvel setup               # Starts the local wizard as the CLI user
  symsvel setup:finalize
  symsvel documentation:sync   # Private BO index, manual maintenance
  symsvel documentation:build-dev # Rebuild the local MkDocs site
  symsvel create-project --components=all|bo|app|front [--directory=backend] [--dev] [--modules=none|slug,slug]
  symsvel make:module <name> [--scopes=back,bo,app,front] [--vendor=symsvel-framework] [--workspace=path]
  symsvel module:migrate [MyModule] [--workspace=path]
  symsvel require <package> [constraint] [--bootstrap]
  symsvel update [back|bo|app|front|package]
  symsvel remove <package>
  symsvel recovery:status
  symsvel recovery:finalize --transaction=ID --writers-stopped --verified-workspace [--verified-database]
  symsvel --version

The CLI requires PHP, Composer and Git. create-project requires Node.js, npm and Python 3 (MkDocs)
for frontend components. The Symfony CLI is not required.
Run require/update/remove from a SymSvel project or its backend directory.
HELP;
        echo PHP_EOL;
        return 0;
    }

    private static function version(): int
    {
        echo "SymSvel CLI ".self::VERSION.PHP_EOL;
        return 0;
    }

    private static function doctor(array $args): int
    {
        if ($args !== []) {
            throw new \RuntimeException('doctor does not accept arguments.');
        }
        $requirements = [
            'PHP >= 8.4' => PHP_VERSION_ID >= 80400,
            'PHP ext-fileinfo' => extension_loaded('fileinfo'),
            'Composer' => self::available('composer'),
            'Git' => self::available('git'),
            'Node.js' => self::available('node'),
            'npm' => self::available('npm'),
            'Python 3 (MkDocs)' => self::available(PHP_OS_FAMILY === 'Windows' ? 'python' : 'python3'),
        ];
        $colors = self::supportsAnsiColors();
        foreach ($requirements as $name => $ok) {
            $label = $ok ? '[OK]' : '[KO]';
            if ($colors) {
                $label = ($ok ? "\033[32m" : "\033[31m").$label."\033[0m";
            }
            echo $label.' '.$name.PHP_EOL;
        }
        echo "Symfony CLI : ".(self::available('symfony') ? 'available (optional)' : 'not installed (optional)').PHP_EOL;
        $backend = self::findBackend(getcwd() ?: '.');
        if ($backend !== null && is_file($backend.'/vendor/symsvel-framework/module-documents/back/bin/image-worker.php')) {
            $autoload = dirname(__DIR__).'/vendor/autoload.php';
            if (is_file($autoload)) require_once $autoload;
            $missing = [];
            foreach (['imagecreatefromstring', 'imagecreatetruecolor', 'finfo_open', 'posix_getrlimit', 'posix_setrlimit',
                'pcntl_signal', 'pcntl_signal_get_handler', 'pcntl_sigprocmask', 'pcntl_alarm'] as $function) {
                if (!function_exists($function)) $missing[] = $function;
            }
            foreach (['POSIX_RLIMIT_AS', 'POSIX_RLIMIT_CPU', 'POSIX_RLIMIT_FSIZE', 'POSIX_RLIMIT_CORE'] as $constant) {
                if (!defined($constant)) $missing[] = $constant;
            }
            $supported = PHP_OS_FAMILY === 'Linux'
                || (PHP_OS_FAMILY === 'Darwin' && PHP_INT_SIZE === 8
                    && is_file($backend.'/vendor/symsvel-framework/module-documents/back/src/Image/DarwinAddressSpace.php'));
            $key = !$supported ? 'image_platform' : ($missing === [] ? 'image_probe' : 'image_missing');
            $parameters = ['%os%' => PHP_OS_FAMILY, '%missing%' => implode(', ', $missing)];
            if (class_exists(\Symfony\Component\Translation\Translator::class)) {
                echo OptionalModuleCatalogue::translator()->trans($key, $parameters).PHP_EOL;
            } else {
                $messages = OptionalModuleCatalogue::messages();
                echo strtr($messages[OptionalModuleCatalogue::locale()][$key] ?? $messages['en'][$key], $parameters).PHP_EOL;
            }
        }
        return in_array(false, $requirements, true) ? 1 : 0;
    }

    private static function fixPermissions(array $args): int
    {
        if (count($args) > 1 || ($args !== [] && !str_starts_with($args[0], '--http-user='))) {
            throw new \RuntimeException('Usage: symsvel permissions:fix [--http-user=ACCOUNT]');
        }
        $backend = self::findBackend(getcwd());
        if ($backend === null) {
            throw new \RuntimeException('SymSvel project not found.');
        }
        $user = $args === [] ? null : substr($args[0], strlen('--http-user='));
        self::prepareSelectionRuntime();
        echo '[symsvel] '.RuntimePermissions::prepare($backend, $user).PHP_EOL;
        return 0;
    }

    private static function supportsAnsiColors(): bool
    {
        if (getenv('NO_COLOR') !== false || getenv('TERM') === 'dumb') {
            return false;
        }
        if (function_exists('stream_isatty')) {
            return stream_isatty(STDOUT);
        }
        return function_exists('posix_isatty') && posix_isatty(STDOUT);
    }

    private static function createProject(array $args): int
    {
        $components = 'all';
        $directory = 'backend';
        $dev = false;
        $requestedModules = null;
        foreach ($args as $arg) {
            if ($arg === '--dev') {
                $dev = true;
            } elseif (str_starts_with($arg, '--components=')) {
                $components = substr($arg, 13);
            } elseif (str_starts_with($arg, '--directory=')) {
                $directory = substr($arg, 12);
            } elseif (str_starts_with($arg, '--modules=') && $requestedModules === null) {
                $requestedModules = substr($arg, 10);
            } else {
                throw new \RuntimeException('Unknown option: '.$arg);
            }
        }
        if (!in_array($components, ['all', 'bo', 'app', 'front'], true)) {
            throw new \RuntimeException('Invalid components: '.$components);
        }
        if ($directory === '' || $directory === '.' || str_starts_with($directory, '-') || str_contains($directory, '..')) {
            throw new \RuntimeException('Invalid destination directory.');
        }
        if (file_exists($directory)) {
            throw new \RuntimeException('Destination already exists: '.$directory.' (no automatic deletion).');
        }
        self::assertRequirements(true, true);
        self::prepareSelectionRuntime();
        // Refuse ambiguous HTTP identity before creating the destination.
        $httpName = RuntimePermissions::resolvePosixHttpAccount(null, true)['name'] ?? null;
        // Gather all optional choices before creating or installing anything in the project.
        $optional = [];
        if ($requestedModules !== 'none' && ($requestedModules !== null || OptionalModuleCatalogue::interactive())) {
            $optional = OptionalModuleCatalogue::select($dev, $components, [], $requestedModules);
        }
        $create = ['composer', 'create-project', '--prefer-source', '--keep-vcs', '--no-install'];
        if ($dev) {
            // Resolve the skeleton directly from GitHub, bypassing potentially stale Satis metadata.
            $create[] = '--repository={"type":"vcs","url":"https://github.com/Symsvel-Framework/symsvel-back.git"}';
            // Keep Composer's VCS cache available for its native GitDriver fallback.
        }
        array_push($create, 'symsvel-framework/back', $directory);
        if ($dev) {
            $create[] = 'dev-dev';
        }
        self::run($create, getcwd());
        $backend = realpath($directory);
        if ($backend === false || !is_file($backend.'/bin/console')) {
            throw new \RuntimeException('Project created, but bin/console not found. Destination retained: '.$directory);
        }
        try {
            // Catalogue metadata is an explicit opt-in, not the native module
            // authority. Reconcile with the actual checked-out Back manifest.
            $optional = self::reconcileOptionalModules($backend, $components, $optional);
            // Install inheritable runtime ACLs before Composer can warm the cache.
            echo '[symsvel] '.RuntimePermissions::prepare($backend, $httpName).PHP_EOL;
            // Keep only the skeleton as a source checkout. Dependencies retain
            // normal dist installation rather than cloning every Git repository.
            self::run(['composer', 'install', '--prefer-dist', '--no-interaction'], $backend);
            self::persistProjectChannel($backend, $dev ? 'dev' : 'stable');
            if ($dev) {
                // The initial skeleton has already been created. Further Composer
                // operations must resolve SymSvel from GitHub, not release-only Satis.
                self::removeSatisRepository($backend);
                // The skeleton pins stable versions; explicitly resolve the current
                // development branches before booting Symfony in the dev environment.
                self::run(['composer', 'config', 'repositories.symsvel-tooling-dev', 'vcs', 'https://github.com/Symsvel-Framework/symsvel-tooling.git'], $backend);
                self::run(['composer', 'config', 'repositories.symsvel-core-dev', 'vcs', 'https://github.com/Symsvel-Framework/symsvel-core.git'], $backend);
                self::run(['composer', 'require', '--dev', '--with-all-dependencies', 'symsvel-framework/tooling:dev-dev'], $backend);
                self::run(['composer', 'require', '--with-all-dependencies', 'symsvel-framework/core:dev-dev'], $backend);
                if (!is_file($backend.'/vendor/symsvel-framework/tooling/bin/symsvel-composer-transaction.php')) {
                    throw new \RuntimeException('Tooling development checkout missing Composer transaction launcher.');
                }
            }
            // The original Composer source checkout is still available, even
            // after Composer has generated project-specific files and constraints.
            self::run([PHP_BINARY, 'scripts/symsvel-composer-transaction.php', 'record-back'], $backend);
            // Only this newly created directory can contain the upstream Git.
            // The maintenance command never removes application Git metadata.
            if (file_exists($backend.'/.git') || is_link($backend.'/.git')) {
                if (!is_dir($backend.'/.git') || is_link($backend.'/.git')) {
                    throw new \RuntimeException('Untrusted native Back Git metadata.');
                }
                self::removeUpstreamGit($backend.'/.git');
            }
            // Defer builds from component cloning through both installation stages.
            $previousDefer = getenv('SYMSVEL_DEFER_BUILDS');
            putenv('SYMSVEL_DEFER_BUILDS=1');
            try {
                self::run([PHP_BINARY, 'bin/console', 'symsvel:install', '--components='.$components], $backend);
                self::installProjectModules($backend, $dev, $components, $optional);
                // Composer's post-update hook and this explicit synchronization
                // both use the same deferred-build contract during bootstrap.
                self::run([PHP_BINARY, 'scripts/symsvel-module-sync.php'], $backend);
                // Native module docs become available only after Composer/Flex.
                // Older stable Tooling releases do not yet provide this command:
                // keep their installations compatible until Tooling is released.
                $developerBuildCommand = $backend.'/vendor/symsvel-framework/tooling/src/Command/SymSvelDevDocumentationBuildCommand.php';
                if ($dev || is_file($developerBuildCommand)) {
                    self::run([PHP_BINARY, 'bin/console', 'symsvel:documentation:build-dev', '--no-interaction'], $backend);
                }
            } finally {
                if ($previousDefer === false) {
                    putenv('SYMSVEL_DEFER_BUILDS');
                } else {
                    putenv('SYMSVEL_DEFER_BUILDS='.$previousDefer);
                }
            }
        } catch (\Throwable $e) {
            throw new \RuntimeException('Partial project creation: '.$e->getMessage().'. Project retained in '.$backend);
        }
        echo "[symsvel] Project created: ".$backend.PHP_EOL;
        echo "[symsvel] Starting the Setup Wizard...".PHP_EOL;
        $previousDirectory = getcwd();
        if (!chdir($backend)) {
            throw new \RuntimeException("Unable to open the backend for the Setup Wizard.");
        }
        try {
            return self::setup([], $httpName);
        } finally {
            chdir($previousDirectory);
        }
    }

    /** CLI-owned Symfony components are independent of every generated project. */
    private static function prepareSelectionRuntime(): void
    {
        $root = dirname(__DIR__);
        $autoload = $root.'/vendor/autoload.php';
        if (!is_file($autoload)) {
            // Existing git installations need no extra manual step on first use.
            // Composer is already required; no CLI plugins or scripts run.
            self::run(['composer', 'install', '--no-interaction', '--no-plugins', '--no-scripts', '--prefer-dist', '--no-progress'], $root, [
                'COMPOSER' => $root.'/composer.json',
                'COMPOSER_VENDOR_DIR' => $root.'/vendor',
            ]);
        }
        require_once $autoload;
        if (!class_exists(\Symfony\Component\Console\Terminal::class)
            || !class_exists(\Symfony\Component\HttpClient\HttpClient::class)
            || !class_exists(\Symfony\Component\Translation\Translator::class)) {
            throw new \RuntimeException(OptionalModuleCatalogue::runtimeUnavailable());
        }
    }

    /** @param list<string> $optional @return list<string> */
    private static function reconcileOptionalModules(string $backend, string $components, array $optional): array
    {
        if ($optional === []) {
            return [];
        }
        $active = self::nativeModules($backend, $components);
        $inactive = array_diff(self::nativeModules($backend, 'all'), $active);
        if (array_intersect($optional, $inactive) !== []) {
            throw new \RuntimeException(OptionalModuleCatalogue::incompatible());
        }
        return array_values(array_diff($optional, $active));
    }

    /**
     * Set once at project creation; never infer the channel from APP_ENV.
     * The Tooling resolver reads the same backend/.symsvel/project.json contract.
     */
    private static function persistProjectChannel(string $backend, string $channel): void
    {
        if (!in_array($channel, ['stable', 'dev'], true)) {
            throw new \InvalidArgumentException('Unknown SymSvel channel.');
        }
        $directory = $backend.'/.symsvel';
        $path = $directory.'/project.json';
        if (is_link($directory) || (file_exists($directory) && !is_dir($directory)) || is_link($path) || file_exists($path)) {
            throw new \RuntimeException('Provenance configuration already exists or is untrusted.');
        }
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new \RuntimeException('Unable to create SymSvel configuration.');
        }
        $temporary = tempnam($directory, '.project-');
        if ($temporary === false) {
            throw new \RuntimeException('Unable to prepare provenance.');
        }
        try {
            $content = json_encode(['schema' => 1, 'channel' => $channel], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n";
            if (file_put_contents($temporary, $content) === false || !rename($temporary, $path)) {
                throw new \RuntimeException('Unable to write provenance.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    /** The project provenance is mandatory for every maintenance operation. */
    private static function readProjectChannel(string $backend): string
    {
        $directory = $backend.'/.symsvel';
        $path = $directory.'/project.json';
        if (is_link($directory) || is_link($path) || !is_file($path)) {
            throw new \RuntimeException(self::maintenanceMessage('maintenance_channel_missing', ['%path%'=>$path]));
        }
        $configuration = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($configuration) || ($configuration['schema'] ?? null) !== 1
            || !in_array($configuration['channel'] ?? null, ['stable', 'dev'], true)) {
            throw new \RuntimeException(self::maintenanceMessage('maintenance_channel_invalid', ['%path%'=>$path]));
        }
        return $configuration['channel'];
    }

    /**
     * Native modules are declared by the skeleton, never hard-coded in the CLI.
     * Composer/Flex installs each package; migrations wait for the Setup Wizard.
     */
    /** Remove only the SymSvel release repository, preserving third-party repositories. */
    private static function removeSatisRepository(string $backend): void
    {
        $path = $backend.'/composer.json';
        $configuration = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $repositories = $configuration['repositories'] ?? [];
        if (!is_array($repositories)) {
            throw new \RuntimeException('Invalid Composer repository configuration.');
        }
        foreach ($repositories as $key => $repository) {
            if (!is_array($repository) || ($repository['type'] ?? null) !== 'composer') {
                continue;
            }
            $url = rtrim((string) ($repository['url'] ?? ''), '/');
            if ($url === 'https://packages.symsvel.com') {
                unset($repositories[$key]);
            }
        }
        $configuration['repositories'] = array_is_list($repositories)
            ? $repositories : array_values($repositories);
        $encoded = json_encode($configuration, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (file_put_contents($path, $encoded."\n", LOCK_EX) === false) {
            throw new \RuntimeException('Unable to update Composer repositories.');
        }
    }

    /** @return list<string> */
    private static function nativeModules(string $backend, string $components): array
    {
        $manifest = $backend.'/config/symsvel-native-modules.json';
        if (!is_file($manifest)) {
            return [];
        }
        $config = json_decode((string) file_get_contents($manifest), true, 512, JSON_THROW_ON_ERROR);
        if (($config['schema'] ?? null) !== 1) {
            throw new \RuntimeException('Invalid native module manifest version.');
        }
        $modules = $config['modules'] ?? null;
        if (!is_array($modules) || !array_is_list($modules)) {
            throw new \RuntimeException('Invalid native module configuration.');
        }
        $componentModules = $config['components'] ?? [];
        if (!is_array($componentModules)) {
            throw new \RuntimeException('Invalid component module configuration.');
        }
        if (in_array($components, ['all', 'app'], true)) {
            foreach ($componentModules['app'] ?? [] as $package) {
                $modules[] = $package;
            }
        }
        $modules = array_values(array_unique($modules));
        foreach ($modules as $package) {
            if (!is_string($package) || !preg_match('~^symsvel-framework/module-[a-z][a-z0-9-]*$~D', $package)) {
                throw new \RuntimeException('Invalid native module in manifest.');
            }
        }
        return $modules;
    }

    /** @param list<string> $optional */
    private static function installProjectModules(string $backend, bool $dev, string $components, array $optional): void
    {
        self::installNativeModules($backend, $dev, $components);
        self::installOptionalModules($backend, $dev, $optional);
    }

    private static function installNativeModules(string $backend, bool $dev, string $components): void
    {
        $modules = self::nativeModules($backend, $components);
        foreach ($modules as $package) {
            if (!is_string($package) || !preg_match('~^symsvel-framework/module-[a-z][a-z0-9-]*$~D', $package)) {
                throw new \RuntimeException('Invalid native module in manifest.');
            }
        }
        if ($modules === []) {
            return;
        }
        $launcher = $backend.'/scripts/symsvel-composer-transaction.php';
            if (!is_file($launcher)) {
                throw new \RuntimeException('Transaction launcher not found for native modules.');
            }
        $constraints = array_map(static fn (string $package): string => $dev ? $package.':dev-dev' : $package, $modules);
        self::run(array_merge([PHP_BINARY, $launcher, 'require'], $constraints, ['--bootstrap']), $backend);
    }

    /** @param list<string> $modules */
    private static function installOptionalModules(string $backend, bool $dev, array $modules): void
    {
        if ($modules === []) {
            return;
        }
        // Old stable Tooling must never be given an unsupported bootstrap mode.
        $guard = $backend.'/vendor/symsvel-framework/tooling/src/Composer/OptionalBootstrapGuard.php';
        $launcher = $backend.'/scripts/symsvel-composer-transaction.php';
        if (!is_file($guard) || !is_file($launcher)) {
            throw new \RuntimeException(OptionalModuleCatalogue::translator()->trans('optional_bootstrap_unavailable'));
        }
        foreach ($modules as $package) {
            if (!is_string($package) || !preg_match('~^symsvel-framework/module-[a-z][a-z0-9]*(?:-[a-z0-9]+)*$~D', $package)) {
                throw new \RuntimeException(OptionalModuleCatalogue::incompatible());
            }
        }
        $constraints = array_map(static fn (string $package): string => $dev ? $package.':dev-dev' : $package, array_values(array_unique($modules)));
        self::run(array_merge([PHP_BINARY, $launcher, 'require'], $constraints, ['--bootstrap-optional']), $backend);
    }

    /**
     * Run the browser wizard under the same OS identity as the installer.
     * This avoids requiring Apache, Nginx or PHP-FPM to write project files.
     */
    private static function setup(array $args, ?string $httpName = null): int
    {
        if ($args !== []) {
            throw new \RuntimeException('setup does not accept arguments.');
        }
        $backend = self::findBackend(getcwd());
        if ($backend === null) {
            throw new \RuntimeException('Run setup from a SymSvel project.');
        }
        $workspace = dirname($backend);
        $stateFile = $workspace.'/.symsvel/setup.json';
        if (!is_file($stateFile) || is_link($stateFile)) {
            throw new \RuntimeException('Setup not initialized. Run create-project first.');
        }
        $state = json_decode((string) file_get_contents($stateFile), true, 512, JSON_THROW_ON_ERROR);
        if (($state['schema'] ?? null) !== 1 || !in_array($state['status'] ?? null, ['pending', 'running', 'database_ready'], true)) {
            throw new \RuntimeException('Setup already completed or invalid state.');
        }
        if (!is_file($backend.'/public/index.php')) {
            throw new \RuntimeException('Symfony front controller not found.');
        }
        $socket = @stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        if ($socket === false) {
            throw new \RuntimeException('Unable to reserve a local port: '.$error);
        }
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        if (!is_string($address) || !preg_match('/:(\\d+)$/D', $address, $matches)) {
            throw new \RuntimeException('Local port unavailable.');
        }
        $port = (int) $matches[1];
        $url = 'http://127.0.0.1:'.$port.'/setup';
        // Capture the CLI-resolved npm executable before the PHP web server starts.
        // The server environment can have a different PATH from the interactive shell.
        $npm = null;
        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $directory) {
            $candidate = rtrim($directory, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.(PHP_OS_FAMILY === 'Windows' ? 'npm.cmd' : 'npm');
            if ($directory !== '' && is_file($candidate) && is_executable($candidate)) {
                $npm = $candidate;
                break;
            }
        }
        $environment = getenv();
        if (!is_array($environment)) {
            $environment = [];
        }
        if ($npm !== null) {
            $environment['SYMSVEL_SETUP_NPM'] = $npm;
        }
        self::prepareSelectionRuntime();
        $environment = self::prepareLocalDocumentWriter($backend, $environment, $httpName);
        echo '[symsvel] Local wizard: '.$url.PHP_EOL;
        echo '[symsvel] Server accessible only on this machine. Press Ctrl+C to stop.'.PHP_EOL;
        $process = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:'.$port, '-t', 'public', 'public/index.php'],
            [0 => STDIN, 1 => STDOUT, 2 => STDERR],
            $pipes,
            $backend,
            $environment,
        );
        if (!is_resource($process)) {
            throw new \RuntimeException('Unable to start the local server.');
        }
        self::openBrowser($url);
        $exitCode = proc_close($process);
        return $exitCode === 0 || $exitCode === 130 ? 0 : 1;
    }

    /** Delegate local storage preparation before opening the browser or starting PHP -S. */
    private static function prepareLocalDocumentWriter(string $backend, array $environment, ?string $httpName = null): array
    {
        // Never trust a qualification indication inherited from the shell.
        unset($environment['SYMSVEL_SETUP_DOCUMENT_WRITER_UID'], $environment['SYMSVEL_SETUP_DOCUMENT_WRITER_QUALIFIED']);
        if (!is_file($backend.'/vendor/symsvel-framework/module-documents/back/src/DocumentsBundle.php')
            || !in_array(PHP_OS_FAMILY, ['Darwin', 'Linux'], true)
            || !function_exists('posix_geteuid')) {
            return $environment;
        }
        $http = RuntimePermissions::resolvePosixHttpAccount($httpName, true);
        if ($http !== null) {
            $environment['SYMSVEL_HTTP_USER'] = $http['name'];
        }
        $uid = $http['uid'] ?? posix_geteuid();
        $launcher = $backend.'/vendor/symsvel-framework/tooling/bin/symsvel-local-document-storage.php';
        if (is_file($launcher)) {
            // Tooling owns validation, authorization and the physical probe.
            // A nonzero status prevents opening the wizard; symsvel setup retries.
            self::run([PHP_BINARY, $launcher, $backend, (string) $uid], $backend);
            $environment['SYMSVEL_SETUP_DOCUMENT_WRITER_UID'] = (string) $uid;
            $environment['SYMSVEL_SETUP_DOCUMENT_WRITER_QUALIFIED'] = '1';
        } elseif ($uid !== posix_geteuid()) {
            // Preserve compatibility with previously released Tooling and Back.
            $environment['SYMSVEL_SETUP_DOCUMENT_WRITER_UID'] = (string) $uid;
        }
        return $environment;
    }

    /** Best-effort browser launch; the URL remains visible for headless environments. */
    private static function openBrowser(string $url): void
    {
        $command = match (PHP_OS_FAMILY) {
            'Darwin' => ['open', $url],
            'Windows' => ['cmd', '/c', 'start', '', $url],
            default => ['xdg-open', $url],
        };
        try {
            $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            if (!is_resource($process)) {
                return;
            }
            foreach ($pipes as $pipe) {
                fclose($pipe);
            }
            proc_close($process);
        } catch (\Throwable) {
            // A missing desktop opener must never prevent manual setup.
        }
    }

    private static function finalizeSetup(array $args): int
    {
        if ($args !== []) {
            throw new \RuntimeException('setup:finalize does not accept arguments.');
        }
        $backend = self::findBackend(getcwd());
        if ($backend === null) {
            throw new \RuntimeException('Run setup:finalize from a SymSvel project.');
        }
        self::run([PHP_BINARY, 'bin/console', 'symsvel:setup:finalize', '--no-interaction'], $backend);
        return 0;
    }

    /** A single CLI entry point; Tooling assembles the private documentation. */
    private static function syncDocumentation(array $args): int
    {
        if ($args !== []) {
            throw new \RuntimeException('documentation:sync does not accept arguments.');
        }
        $backend = self::findBackend(getcwd());
        if ($backend === null) {
            throw new \RuntimeException('Run documentation:sync from a SymSvel project.');
        }
        self::readProjectChannel($backend);
        self::run([PHP_BINARY, 'bin/console', 'symsvel:documentation:sync', '--no-interaction'], $backend);
        return 0;
    }

    /** Local-only developer guide; never copied into production. */
    private static function buildDeveloperDocumentation(array $args): int
    {
        if ($args !== []) {
            throw new \RuntimeException('documentation:build-dev does not accept arguments.');
        }
        $backend = self::findBackend(getcwd());
        if ($backend === null) {
            throw new \RuntimeException('Run documentation:build-dev from a SymSvel project.');
        }
        self::readProjectChannel($backend);
        if (!is_file($backend.'/vendor/symsvel-framework/tooling/src/Command/SymSvelDevDocumentationBuildCommand.php')) {
            throw new \RuntimeException('symsvel-tooling is too old to build the local MkDocs site.');
        }
        self::run([PHP_BINARY, 'bin/console', 'symsvel:documentation:build-dev', '--no-interaction'], $backend);
        return 0;
    }

    private static function makeModule(array $args): int
    {
        $name = null;
        $scopes = 'back';
        $vendor = 'symsvel-framework';
        $workspaceOption = null;
        foreach ($args as $arg) {
            if (str_starts_with($arg, '--scopes=')) {
                $scopes = substr($arg, strlen('--scopes='));
            } elseif (str_starts_with($arg, '--vendor=')) {
                $vendor = substr($arg, strlen('--vendor='));
            } elseif (str_starts_with($arg, '--workspace=')) {
                $workspaceOption = substr($arg, strlen('--workspace='));
            } elseif ($name === null && !str_starts_with($arg, '-')) {
                $name = $arg;
            } else {
                throw new \RuntimeException('Unknown argument: '.$arg);
            }
        }
        if ($name === null) {
            throw new \RuntimeException('Name required: symsvel make:module <name>.');
        }
        if ($workspaceOption !== null && $workspaceOption === '') {
            throw new \RuntimeException('Empty --workspace value.');
        }

        $backend = self::findBackend(getcwd());
        if ($workspaceOption !== null) {
            $workspace = realpath($workspaceOption);
            if ($workspace === false || !is_dir($workspace)) {
                throw new \RuntimeException('Workspace not found: '.$workspaceOption);
            }
        } elseif ($backend !== null) {
            $workspace = dirname($backend);
        } else {
            // Local framework checkout: CLI invoked from workspace or a nested directory.
            $workspace = self::findFrameworkWorkspace(getcwd());
            if ($workspace === null) {
                throw new \RuntimeException('SymSvel context not found. Use --workspace.');
            }
        }

        // Framework workspaces own their generator, even when a backend is present.
        // A backend in the workspace must not redirect module creation to Symfony.
        $makerSource = is_file($workspace.'/symsvel-tooling/src/Module/ModuleMaker.php')
            ? $workspace.'/symsvel-tooling/src/Module/ModuleMaker.php'
            : $workspace.'/framework/tools/src/Module/ModuleMaker.php';
        if (is_file($makerSource)) {
            require_once $makerSource;
            $path = (new \SymSvel\Tooling\Module\ModuleMaker())->create($workspace, $name, $vendor, $scopes);
            echo '[symsvel] Module created: '.$path.PHP_EOL;
            return 0;
        }

        // An explicit workspace may point to a different project than the current directory.
        if ($workspaceOption !== null) {
            $selectedBackend = self::findBackend($workspace);
            $backend = $selectedBackend !== null && dirname($selectedBackend) === $workspace ? $selectedBackend : null;
        }

        if ($backend !== null) {
            // Always delegate to the Tooling generator installed with the Symfony backend.
            self::run([PHP_BINARY, 'bin/console', 'symsvel:make:module', $name, '--workspace='.$workspace, '--scopes='.$scopes, '--vendor='.$vendor, '--no-interaction'], $backend);
            return 0;
        }

        throw new \RuntimeException('No module generator available in this workspace.');
    }

    /**
     * Only route the request. Module ownership, ORM discovery and generation
     * belong to Tooling; the original working directory is passed explicitly.
     */
    private static function moduleMigrate(array $args): int
    {
        $module = null;
        $workspaceOption = null;
        foreach ($args as $arg) {
            if (str_starts_with($arg, '--workspace=')) {
                if ($workspaceOption !== null) {
                    throw new \RuntimeException('Duplicate --workspace option.');
                }
                $workspaceOption = substr($arg, strlen('--workspace='));
            } elseif ($module === null && $arg !== '' && !str_starts_with($arg, '-')) {
                $module = $arg;
            } else {
                throw new \RuntimeException('Unknown argument: '.$arg);
            }
        }
        if ($workspaceOption === '') {
            throw new \RuntimeException('Empty --workspace value.');
        }
        $cwd = realpath(getcwd());
        if ($cwd === false) {
            throw new \RuntimeException('Invalid current directory.');
        }
        $backendFromCwd = self::findBackend($cwd);
        $workspace = $workspaceOption !== null
            ? realpath($workspaceOption)
            : ($backendFromCwd !== null ? dirname($backendFromCwd) : self::findFrameworkWorkspace($cwd));
        if ($workspace === false) {
            throw new \RuntimeException('SymSvel workspace not found.');
        }
        $backend = self::findBackend($workspace);
        if ($backend === null || dirname($backend) !== $workspace) {
            throw new \RuntimeException('SymSvel backend not found in the workspace.');
        }
        $command = [PHP_BINARY, 'bin/console', 'symsvel:module:migrate', '--workspace='.$workspace, '--cwd='.$cwd, '--no-interaction'];
        if ($module !== null) {
            $command[] = $module;
        }
        self::run($command, $backend);
        return 0;
    }

    private static function findFrameworkWorkspace(string $directory): ?string
    {
        $current = realpath($directory);
        while ($current !== false) {
            if ((is_dir($current.'/symsvel-cli') && is_file($current.'/symsvel-tooling/src/Module/ModuleMaker.php'))
                || is_file($current.'/framework/tools/src/Module/ModuleMaker.php')) {
                return $current;
            }
            $parent = dirname($current);
            if ($parent === $current) {
                break;
            }
            $current = $parent;
        }
        return null;
    }

    /** Native CLI catalogue; never install dependencies to display a diagnostic. */
    private static function maintenanceMessage(string $key, array $parameters = []): string
    {
        $autoload = dirname(__DIR__).'/vendor/autoload.php';
        if (is_file($autoload)) {
            require_once $autoload;
        }
        $message = class_exists(\Symfony\Component\Translation\Translator::class)
            ? OptionalModuleCatalogue::translator()->trans($key, $parameters)
            : strtr(OptionalModuleCatalogue::messages()[OptionalModuleCatalogue::locale()][$key], $parameters);
        return '[cli.'.$key.'] '.$message;
    }

    /** Delegate recovery without booting Symfony, installing dependencies or resolving the project channel. */
    private static function recovery(string $command, array $args): int
    {
        $autoload = dirname(__DIR__).'/vendor/autoload.php';
        if (is_file($autoload)) {
            require_once $autoload;
        }
        if (!class_exists(\Symfony\Component\Translation\Translator::class)) {
            fwrite(STDERR, self::maintenanceMessage('recovery_cli_runtime_unavailable').PHP_EOL);
            return 1;
        }
        $directory = getcwd();
        // Recovery may need to run with missing manifests, provenance or console.
        // Never climb to an enclosing workspace and never guess between two launchers.
        $candidates = $directory === false ? [] : array_values(array_filter(
            [$directory, $directory.'/backend'],
            static fn (string $candidate): bool => is_file($candidate.'/scripts/symsvel-composer-transaction.php'),
        ));
        if (count($candidates) !== 1) {
            fwrite(STDERR, self::maintenanceMessage('recovery_project_unavailable').PHP_EOL);
            return 1;
        }
        $backend = $candidates[0];
        $launcher = $backend.'/scripts/symsvel-composer-transaction.php';
        $process = @proc_open([PHP_BINARY, $launcher, $command, ...$args], [0 => STDIN, 1 => STDOUT, 2 => STDERR], $pipes, $backend);
        if (!is_resource($process)) {
            fwrite(STDERR, self::maintenanceMessage('recovery_launch_failed').PHP_EOL);
            return 1;
        }
        // Status 1 can be an interrupted marker, not a process failure.
        return proc_close($process);
    }

    private static function update(array $args): int
    {
        // The Back skeleton is not a Composer dependency of itself.
        if (($args[0] ?? null) === 'back') {
            if (count($args) !== 1) {
                throw new \RuntimeException(self::maintenanceMessage('maintenance_back_usage'));
            }
            self::assertRequirements(true);
            $backend = self::findBackend(getcwd());
            if ($backend === null) {
                throw new \RuntimeException(self::maintenanceMessage('maintenance_project_missing'));
            }
            self::readProjectChannel($backend);
            $launcher = $backend.'/scripts/symsvel-composer-transaction.php';
            if (!is_file($launcher)) {
                throw new \RuntimeException(self::maintenanceMessage('maintenance_launcher_missing', ['%path%'=>$launcher]));
            }
            self::run([PHP_BINARY, $launcher, 'update-back'], $backend, maintenanceOperation: 'symsvel update back');
            return 0;
        }
        // Component names are reserved CLI targets, not Composer packages.
        // Delegate lifecycle orchestration to Tooling, which owns installation,
        // module synchronization, builds and rollback.
        if (count($args) === 1 && in_array($args[0], ['bo', 'app', 'front'], true)) {
            self::assertRequirements(true);
            $backend = self::findBackend(getcwd());
            if ($backend === null) {
                throw new \RuntimeException(self::maintenanceMessage('maintenance_project_missing'));
            }
            self::readProjectChannel($backend);
            self::run([PHP_BINARY, 'bin/console', 'symsvel:component:update', $args[0], '--no-interaction'], $backend, maintenanceOperation: 'symsvel update '.$args[0]);
            return 0;
        }

        return self::composer('update', $args);
    }

    private static function composer(string $command, array $args): int
    {
        self::assertRequirements(false);
        $backend = self::findBackend(getcwd());
        if ($backend === null) {
            throw new \RuntimeException(self::maintenanceMessage('maintenance_project_missing'));
        }
        $channel = self::readProjectChannel($backend);
        $launcher = $backend.'/scripts/symsvel-composer-transaction.php';
        if (!is_file($launcher)) {
            throw new \RuntimeException(self::maintenanceMessage('maintenance_launcher_old', ['%path%'=>$launcher]));
        }
        if ($command !== 'update' && $args === []) {
            throw new \RuntimeException(self::maintenanceMessage('maintenance_package_required', ['%operation%'=>$command]));
        }
        if (in_array('--bootstrap', $args, true) && $command !== 'require') {
            throw new \RuntimeException(self::maintenanceMessage('maintenance_bootstrap_reserved'));
        }
        // Provenance is persisted, never supplied as an operation-specific CLI flag.
        if (in_array('--dev', $args, true)) {
            throw new \RuntimeException(self::maintenanceMessage('maintenance_dev_reserved'));
        }
        if ($channel === 'dev' && $command === 'require') {
            // Only SymSvel packages follow the framework's dev branch channel.
            // Third-party packages retain their normal Composer resolution.
            $package = $args[0] ?? '';
            $explicitConstraint = isset($args[1]) && is_string($args[1]) && !str_starts_with($args[1], '-');
            if (is_string($package) && preg_match('~^symsvel-framework/[a-z0-9][a-z0-9-]*$~D', $package)
                && !$explicitConstraint) {
                // Never override an explicitly requested version or constraint.
                $args[] = '--dev';
            }
        }
        self::run(array_merge([PHP_BINARY, $launcher, $command], $args), $backend, maintenanceOperation: 'symsvel '.$command);
        return 0;
    }

    private static function findBackend(string $directory): ?string
    {
        $current = realpath($directory);
        while ($current !== false) {
            foreach ([$current, $current.'/backend'] as $candidate) {
                if (is_file($candidate.'/composer.json') && is_file($candidate.'/bin/console')) {
                    $json = json_decode((string) file_get_contents($candidate.'/composer.json'), true);
                    $require = array_merge($json['require'] ?? [], $json['require-dev'] ?? []);
                    if (isset($require['symsvel-framework/core']) || isset($require['symsvel-framework/tooling'])) {
                        return $candidate;
                    }
                }
            }
            $parent = dirname($current);
            if ($parent === $current) {
                break;
            }
            $current = $parent;
        }
        return null;
    }

    private static function assertRequirements(bool $node, bool $mkdocs = false): void
    {
        if (PHP_VERSION_ID < 80400) {
            throw new \RuntimeException('PHP >= 8.4 required.');
        }
        // Native Documents requires PHP fileinfo. Check before creating the
        // destination; the same extension is required by Composer.
        if ($mkdocs && !extension_loaded('fileinfo')) {
            throw new \RuntimeException('Missing prerequisite: PHP ext-fileinfo');
        }
        foreach (array_merge(['composer', 'git'], $node ? ['node', 'npm'] : [], $mkdocs ? [PHP_OS_FAMILY === 'Windows' ? 'python' : 'python3'] : []) as $program) {
            if (!self::available($program)) {
                throw new \RuntimeException('Missing prerequisite: '.$program);
            }
        }
    }

    private static function available(string $program): bool
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            $process = proc_open(['/bin/sh', '-c', 'command -v '.escapeshellarg($program).' >/dev/null 2>&1'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            if (!is_resource($process)) {
                return false;
            }
            fclose($pipes[1]);
            fclose($pipes[2]);
            return proc_close($process) === 0;
        }

        if ($program === 'composer') {
            return self::windowsComposer() !== null;
        }

        return self::windowsExecutable($program, $program === 'npm' ? ['.cmd', '.exe'] : ['.exe']) !== null;
    }

    /** Search the configured PATH, never the current project directory. */
    private static function windowsExecutable(string $name, array $extensions): ?string
    {
        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $directory) {
            $directory = trim($directory, '"');
            if (!preg_match('~^(?:[A-Za-z]:[/\\\\]|\\\\\\\\)~', $directory)) {
                continue;
            }
            foreach ($extensions as $extension) {
                $candidate = rtrim($directory, '/\\').DIRECTORY_SEPARATOR.$name.$extension;
                if (is_file($candidate) && ($extension !== '.exe' || is_executable($candidate))) {
                    return $candidate;
                }
            }
        }

        return null;
    }

    /** Composer-Setup installs composer.bat next to composer.phar.
     * Execute the PHAR with PHP, not an interpolated cmd.exe command.
     * @return list<string>|null
     */
    private static function windowsComposer(): ?array
    {
        $phar = self::windowsExecutable('composer', ['.phar']);
        if ($phar !== null) {
            return [PHP_BINARY, $phar];
        }
        $executable = self::windowsExecutable('composer', ['.exe', '.bat', '.cmd']);
        if ($executable === null) {
            return null;
        }
        if (strtolower(pathinfo($executable, PATHINFO_EXTENSION)) === 'exe') {
            return [$executable];
        }
        $phar = dirname($executable).DIRECTORY_SEPARATOR.'composer.phar';

        return is_file($phar) ? [PHP_BINARY, $phar] : null;
    }

    /** Only the fresh upstream checkout is passed here, never project Git. */
    private static function removeUpstreamGit(string $path): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            self::run(['rm', '-rf', '--', $path], dirname($path));
            return;
        }
        // A fresh Git clone has ordinary files and directories in .git.
        // Refuse links or other unexpected entries rather than following them.
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $entry) {
            $file = $entry->getPathname();
            if ($entry->isLink() || (!$entry->isDir() && !$entry->isFile())) {
                throw new \RuntimeException('Untrusted native Git metadata: '.$file);
            }
            // Git objects may have the DOS read-only attribute. Only this
            // fresh upstream checkout is eligible for a scoped retry.
            if ($entry->isFile() && !is_writable($file) && !@chmod($file, 0666)) {
                throw new \RuntimeException('Unable to clear read-only Git attribute: '.$file);
            }
            if ($entry->isDir() ? !rmdir($file) : !unlink($file)) {
                throw new \RuntimeException('Unable to remove Git metadata: '.$file);
            }
        }
        if (!rmdir($path)) {
            throw new \RuntimeException('Unable to remove upstream Git directory: '.$path);
        }
    }

    private static function run(array $argv, string $cwd, array $environment = [], ?string $maintenanceOperation = null): void
    {
        if (PHP_OS_FAMILY === 'Windows' && ($argv[0] ?? null) === 'composer') {
            $composer = self::windowsComposer() ?? throw new \RuntimeException('Windows Composer not found: use Composer-Setup (composer.bat and composer.phar).');
            $argv = [...$composer, ...array_slice($argv, 1)];
        }
        echo '[symsvel] '.($maintenanceOperation ?? implode(' ', array_map('escapeshellarg', $argv))).PHP_EOL;
        $env = $environment === [] ? null : array_merge(getenv() ?: [], $_ENV, $environment);
        $process = proc_open($argv, [0 => STDIN, 1 => STDOUT, 2 => STDERR], $pipes, $cwd, $env);
        if (!is_resource($process)) {
            throw new \RuntimeException($maintenanceOperation === null ? 'Unable to start the command.' : self::maintenanceMessage('maintenance_start_failed'));
        }
        $status = proc_close($process);
        if ($status !== 0) {
            throw new \RuntimeException($maintenanceOperation === null ? 'Command failed (exit code '.$status.').' : self::maintenanceMessage('maintenance_process_failed', ['%code%'=>(string) $status]));
        }
    }
}
