<?php

declare(strict_types=1);

namespace SymSvelCli;

use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;

require_once __DIR__.'/TerminalChecklist.php';

final class OptionalSelectionCancelled extends \RuntimeException {}

/** Read-only discovery of the public Satis catalogue; never resolves dependencies. */
final class OptionalModuleCatalogue
{
    private const PREFIX = 'symsvel-framework/module-';
    private const MAX_BYTES = 16 * 1024 * 1024;

    public static function interactive(): bool
    {
        return function_exists('stream_isatty') && stream_isatty(STDIN) && stream_isatty(STDOUT);
    }

    public static function locale(): string
    {
        $value = getenv('LC_ALL') ?: (getenv('LC_MESSAGES') ?: (getenv('LANG') ?: 'en'));
        return preg_match('/^fr(?:$|[_\-.@])/i', $value) ? 'fr' : 'en';
    }

    public static function messages(): array
    {
        return [
            'en' => [
                'image_platform' => '[!] Documents: the installed image worker does not support this local PHP CLI platform (%os%).',
                'image_missing' => '[!] Documents: missing image worker prerequisites in local PHP CLI: %missing%.',
                'image_probe' => '[i] Documents: local PHP CLI exposes the image worker APIs. Resource limits, codecs and HTTP configuration were not tested.',
                'initializing' => 'Initializing project...',
                'maintenance_project_missing' => 'SymSvel project not found (composer.json + bin/console).',
                'maintenance_channel_missing' => 'SymSvel channel missing or untrusted: %path%',
                'maintenance_channel_invalid' => 'Invalid SymSvel channel: %path%',
                'maintenance_back_usage' => 'symsvel update back does not accept additional arguments.',
                'maintenance_launcher_missing' => 'Transaction launcher missing: %path%',
                'maintenance_launcher_old' => 'Transaction launcher missing: %path%. Update symsvel-tooling in a consistent workspace only.',
                'maintenance_package_required' => '%operation% requires a package name.',
                'maintenance_bootstrap_reserved' => '--bootstrap is reserved for symsvel require.',
                'maintenance_dev_reserved' => '--dev is reserved for create-project; the project channel is already recorded.',
                'maintenance_start_failed' => 'Unable to start the command.',
                'maintenance_process_failed' => 'Command failed (exit code %code%).',
                'recovery_cli_runtime_unavailable' => 'CLI translation components unavailable. Repair the standalone CLI installation, not the interrupted project.',
                'recovery_project_unavailable' => 'Recovery requires exactly one transaction launcher in the current directory or its backend directory. Run from the intended backend; preserve recovery evidence.',
                'recovery_launch_failed' => 'Unable to start the recovery launcher. Preserve recovery evidence.',
                'acl_mixed_ambiguous' => 'Apache and PHP-FPM use different accounts. Check which one runs PHP for this project. For unattended setup set SYMSVEL_HTTP_USER.',
                'acl_choose_account' => 'Select the PHP account that runs this project:',
                'acl_other_account' => 'Other PHP account…',
                'acl_other_help' => 'Enter an existing non-root account explicitly.',
                'acl_account_uid' => 'Detected account (UID %uid%).',
                'acl_last_choice' => 'Last confirmed choice',
                'acl_manual_account' => 'PHP account name: ',
                'acl_number_prompt' => 'Enter the account number: ',
                'acl_preference_unavailable' => 'The selection is valid, but the local preference could not be saved.',
                'account_position' => '%current%/%total%',
                'account_keys' => 'Up/Down: select',
                'acl_invalid_account' => 'Enter an existing non-root PHP account or set SYMSVEL_HTTP_USER.',
                'acl_apache_ambiguous' => 'Apache workers detected without a PHP-FPM worker. Set SYMSVEL_HTTP_USER to the actual PHP HTTP account (or the CLI account for CLI-only use).',
                'acl_fpm_ambiguous' => 'Multiple PHP-FPM accounts detected. Set SYMSVEL_HTTP_USER to the project PHP HTTP account, or use permissions:fix --http-user=ACCOUNT.',
                'acl_cli_only' => 'No PHP-FPM or Apache worker detected; runtime prepared for the CLI only. External HTTP access has not been qualified. Set SYMSVEL_HTTP_USER before Setup or use permissions:fix --http-user=ACCOUNT.',
                'acl_same_account' => 'CLI and PHP HTTP use the same account; no additional ACLs.',
                'acl_applied' => 'Runtime CLI/HTTP ACLs: %cli% / %http% (var/cache and var/log).',
                'heading' => 'Select optional modules:',
                'prompt' => 'Enter comma-separated numbers (Enter = none): ',
                'keys' => 'Up/Down: navigate · Space: toggle',
                'confirm_keys' => 'Enter: confirm · Ctrl+C: cancel',
                'position' => '%current%/%total% · %count% selected',
                'cancelled' => 'Project creation cancelled.',
                'runtime_unavailable' => 'CLI selection components are unavailable. Run composer install in the CLI directory.',
                'optional_bootstrap_unavailable' => 'This Tooling version does not support initial optional module installation. The native baseline has been retained.',
                'unavailable' => 'Optional module catalogue unavailable. Continuing with native modules only.',
                'required_catalogue' => 'Unable to verify the requested optional modules in the public catalogue.',
                'invalid_selection' => 'Unknown or incompatible optional module selection. Choose only listed modules.',
                'empty' => 'No compatible optional modules are published on this channel.',
                'selected' => 'Optional modules selected: %count%',
            ],
            'fr' => [
                'image_platform' => '[!] Documents : le moteur d’images installé ne prend pas en charge cette plateforme PHP CLI locale (%os%).',
                'image_missing' => '[!] Documents : prérequis manquants pour les images dans PHP CLI local : %missing%.',
                'image_probe' => '[i] Documents : PHP CLI local expose les API de traitement des images. Limites de ressources, codecs et configuration HTTP non testés.',
                'initializing' => 'Initialisation du projet...',
                'maintenance_project_missing' => 'Projet SymSvel introuvable (composer.json + bin/console).',
                'maintenance_channel_missing' => 'Canal SymSvel absent ou non fiable : %path%',
                'maintenance_channel_invalid' => 'Canal SymSvel invalide : %path%',
                'maintenance_back_usage' => 'symsvel update back n’accepte aucun argument supplémentaire.',
                'maintenance_launcher_missing' => 'Lanceur transactionnel absent : %path%',
                'maintenance_launcher_old' => 'Lanceur transactionnel absent : %path%. Mettez à jour symsvel-tooling uniquement dans un workspace cohérent.',
                'maintenance_package_required' => '%operation% exige un nom de package.',
                'maintenance_bootstrap_reserved' => '--bootstrap est réservé à symsvel require.',
                'maintenance_dev_reserved' => '--dev est réservé à create-project ; le canal du projet est déjà enregistré.',
                'maintenance_start_failed' => 'Impossible de démarrer la commande.',
                'maintenance_process_failed' => 'Échec de la commande (code de sortie %code%).',
                'recovery_cli_runtime_unavailable' => 'Composants de traduction de la CLI indisponibles. Réparez l’installation de la CLI autonome, pas le projet interrompu.',
                'recovery_project_unavailable' => 'La récupération exige un seul lanceur transactionnel dans le dossier courant ou son dossier backend. Placez-vous dans le backend concerné et conservez les preuves de récupération.',
                'recovery_launch_failed' => 'Impossible de démarrer le lanceur de récupération. Conservez les preuves de récupération.',
                'acl_mixed_ambiguous' => 'Apache et PHP-FPM utilisent des comptes différents. Vérifiez lequel exécute PHP pour ce projet. En mode non interactif, définissez SYMSVEL_HTTP_USER.',
                'acl_choose_account' => 'Sélectionnez le compte PHP qui exécute ce projet :',
                'acl_other_account' => 'Autre compte PHP…',
                'acl_other_help' => 'Saisissez explicitement un compte existant autre que root.',
                'acl_account_uid' => 'Compte détecté (UID %uid%).',
                'acl_last_choice' => 'Dernier choix confirmé',
                'acl_manual_account' => 'Nom du compte PHP : ',
                'acl_number_prompt' => 'Saisissez le numéro du compte : ',
                'acl_preference_unavailable' => 'Le choix est valide, mais la préférence locale n’a pas pu être enregistrée.',
                'account_position' => '%current%/%total%',
                'account_keys' => 'Haut/Bas : sélectionner',
                'acl_invalid_account' => 'Indiquez un compte PHP existant autre que root ou définissez SYMSVEL_HTTP_USER.',
                'acl_apache_ambiguous' => 'Processus Apache détectés sans processus PHP-FPM. Définissez SYMSVEL_HTTP_USER avec le compte PHP HTTP réel (ou celui de la CLI pour un usage CLI seul).',
                'acl_fpm_ambiguous' => 'Plusieurs comptes PHP-FPM détectés. Définissez SYMSVEL_HTTP_USER avec le compte PHP HTTP du projet ou utilisez permissions:fix --http-user=COMPTE.',
                'acl_cli_only' => 'Aucun processus PHP-FPM ni Apache détecté ; runtime préparé pour la CLI uniquement. Accès HTTP externe non qualifié. Définissez SYMSVEL_HTTP_USER avant le Setup ou utilisez permissions:fix --http-user=COMPTE.',
                'acl_same_account' => 'La CLI et PHP HTTP utilisent le même compte ; aucune ACL supplémentaire.',
                'acl_applied' => 'ACL runtime CLI/HTTP : %cli% / %http% (var/cache et var/log).',
                'heading' => 'Sélectionnez les modules optionnels :',
                'prompt' => 'Saisissez les numéros séparés par des virgules (Entrée = aucun) : ',
                'keys' => 'Haut/Bas : naviguer · Espace : cocher',
                'confirm_keys' => 'Entrée : valider · Ctrl+C : annuler',
                'position' => '%current%/%total% · %count% sélectionné(s)',
                'cancelled' => 'Création du projet annulée.',
                'runtime_unavailable' => 'Composants de sélection de la CLI indisponibles. Exécutez composer install dans le dossier de la CLI.',
                'optional_bootstrap_unavailable' => 'Cette version de Tooling ne permet pas l’installation initiale des modules facultatifs. Le socle natif est conservé.',
                'unavailable' => 'Catalogue des modules optionnels indisponible. Installation des seuls modules natifs.',
                'required_catalogue' => 'Impossible de vérifier les modules optionnels demandés dans le catalogue public.',
                'invalid_selection' => 'Sélection de modules optionnels inconnue ou incompatible. Choisissez uniquement les modules proposés.',
                'empty' => 'Aucun module optionnel compatible publié sur ce canal.',
                'selected' => 'Modules optionnels sélectionnés : %count%',
            ],
        ];
    }

    public static function translator(): Translator
    {
        $translator = new Translator(self::locale());
        $translator->setFallbackLocales(['en']);
        $translator->addLoader('array', new ArrayLoader());
        foreach (self::messages() as $locale => $messages) {
            $translator->addResource('array', $messages, $locale);
        }
        return $translator;
    }

    public static function runtimeUnavailable(): string
    {
        return self::messages()[self::locale()]['runtime_unavailable'];
    }

    public static function incompatible(): string
    {
        return self::translator()->trans('invalid_selection');
    }

    /** @return list<string> Composer package names, not repository URLs. */
    public static function select(bool $dev, string $components, array $native, ?string $requested): array
    {
        if ($requested === 'none' || ($requested === null && !self::interactive())) {
            return [];
        }
        $t = self::translator();
        $out = new ConsoleOutput();
        $out->writeln($t->trans('initializing'), OutputInterface::OUTPUT_RAW);
        try {
            $http = HttpClient::create(['timeout' => 5, 'max_duration' => 12, 'max_redirects' => 0]);
            $origin = $dev ? 'https://packages-dev.symsvel.com/' : 'https://packages.symsvel.com/';
            $read = static function (string $path) use ($http, $origin): string {
                $response = $http->request('GET', $origin.$path, ['buffer' => false]);
                if ($response->getStatusCode() !== 200) {
                    $response->cancel();
                    throw new \RuntimeException('catalogue_http');
                }
                $body = '';
                foreach ($http->stream($response) as $chunk) {
                    if ($chunk->isTimeout()) {
                        $response->cancel();
                        throw new \RuntimeException('catalogue_timeout');
                    }
                    $body .= $chunk->getContent();
                    if (strlen($body) > self::MAX_BYTES) {
                        $response->cancel();
                        throw new \RuntimeException('catalogue_size');
                    }
                }
                return $body;
            };
            $choices = self::discover($read, $dev, $components, $native, self::locale());
        } catch (\Throwable) {
            if ($requested !== null) {
                throw new \RuntimeException($t->trans('required_catalogue'));
            }
            $out->writeln($t->trans('unavailable'), OutputInterface::OUTPUT_RAW);
            return [];
        }
        try {
            if ($requested !== null) {
                $selected = self::slugs($requested, $choices);
            } elseif ($choices === []) {
                $out->writeln($t->trans('empty'), OutputInterface::OUTPUT_RAW);
                return [];
            } else {
                $out->writeln($t->trans('heading'), OutputInterface::OUTPUT_RAW);
                $keyboard = TerminalChecklist::choose($choices, $out, $t);
                if ($keyboard !== null) {
                    $selected = $keyboard === [] ? [] : self::slugs(implode(',', $keyboard), $choices);
                } else {
                    foreach (array_values($choices) as $i => $item) {
                        $out->writeln(sprintf('  [%d] [ ] %s  (%s)', $i + 1, $item['name'], $item['description']), OutputInterface::OUTPUT_RAW);
                    }
                    // Native Console line input is the portable fallback.
                    $question = new Question($t->trans('prompt'), '');
                    $question->setValidator(static function (mixed $answer) use ($choices, $t): array {
                        try {
                            return self::numbers((string) $answer, $choices);
                        } catch (\InvalidArgumentException) {
                            throw new \RuntimeException($t->trans('invalid_selection'));
                        }
                    });
                    $question->setMaxAttempts(3);
                    $selected = (new QuestionHelper())->ask(new ArgvInput([]), $out, $question);
                    if (feof(STDIN)) {
                        throw new OptionalSelectionCancelled();
                    }
                    if (!is_array($selected)) {
                        $selected = [];
                    }
                }
            }
        } catch (OptionalSelectionCancelled $e) {
            $out->writeln($t->trans('cancelled'), OutputInterface::OUTPUT_RAW);
            throw $e;
        } catch (\InvalidArgumentException) {
            throw new \RuntimeException($t->trans('invalid_selection'));
        }
        $out->writeln($t->trans('selected', ['%count%' => count($selected)]), OutputInterface::OUTPUT_RAW);
        return $selected;
    }

    /**
     * Native Satis packages/includes format. Only its configured default
     * content-addressed include paths may be fetched from the fixed origin.
     * @param callable(string): string $read
     * @return array<string, array{name:string,description:string}>
     */
    public static function discover(callable $read, bool $dev, string $components, array $native, string $locale): array
    {
        $root = self::decode($read('packages.json'));
        $packages = $root['packages'] ?? [];
        $includes = $root['includes'] ?? [];
        if (!is_array($packages) || !is_array($includes) || count($includes) > 8
            || ($packages === [] && $includes === [])) {
            throw new \RuntimeException('catalogue_shape');
        }
        foreach ($includes as $path => $hash) {
            if (!is_string($path) || !preg_match('~^include/all\$?([a-f0-9]{40})\.json$~D', $path, $match)
                || !is_array($hash) || ($hash['sha1'] ?? null) !== $match[1]) {
                throw new \RuntimeException('catalogue_include');
            }
            $body = $read($path);
            if (!hash_equals($match[1], sha1($body))) {
                throw new \RuntimeException('catalogue_hash');
            }
            $included = self::decode($body)['packages'] ?? null;
            if (!is_array($included)) {
                throw new \RuntimeException('catalogue_shape');
            }
            foreach ($included as $package => $versions) {
                if (!is_array($versions) || isset($packages[$package])) {
                    throw new \RuntimeException('catalogue_duplicate');
                }
                $packages[$package] = $versions;
            }
        }

        $scopes = match ($components) {
            'all' => ['bo', 'app', 'front'],
            'app' => ['bo', 'app'],
            'front' => ['bo', 'front'],
            'bo' => ['bo'],
            default => throw new \InvalidArgumentException('catalogue_components'),
        };
        $choices = [];
        foreach ($packages as $package => $versions) {
            if (!is_string($package) || !preg_match('~^symsvel-framework/module-[a-z][a-z0-9-]*$~D', $package)
                || in_array($package, $native, true) || !is_array($versions)) {
                continue;
            }
            $latest = null;
            foreach ($versions as $version) {
                if (!is_array($version) || ($version['name'] ?? null) !== $package) {
                    continue;
                }
                $normalized = $version['version_normalized'] ?? '';
                if (!is_string($normalized) || ($dev ? $normalized !== 'dev-dev' : !preg_match('/^\d+\.\d+\.\d+\.\d+$/D', $normalized))) {
                    continue;
                }
                if ($latest === null || version_compare($normalized, $latest['version_normalized'], '>')) {
                    $latest = $version;
                }
            }
            $meta = $latest['extra']['symsvel-module']['catalogue'] ?? null;
            if (!is_array($meta) || ($meta['schema'] ?? null) !== 1) {
                continue;
            }
            $requires = $meta['requiresAny'] ?? null;
            if (!is_array($requires) || !array_is_list($requires) || array_filter($requires, static fn ($v) => !in_array($v, ['bo', 'app', 'front'], true))
                || ($requires !== [] && array_intersect($requires, $scopes) === [])) {
                continue;
            }
            $name = self::label($meta['name'] ?? null, $locale);
            $description = self::label($meta['description'] ?? null, $locale);
            if ($name !== null && $description !== null) {
                $choices[substr($package, strlen(self::PREFIX))] = ['name' => $name, 'description' => $description];
            }
        }
        ksort($choices, SORT_STRING);
        return $choices;
    }

    private static function decode(string $body): array
    {
        if (strlen($body) > self::MAX_BYTES) {
            throw new \RuntimeException('catalogue_size');
        }
        $data = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($data)) {
            throw new \RuntimeException('catalogue_shape');
        }
        return $data;
    }

    private static function label(mixed $value, string $locale): ?string
    {
        if (!is_array($value)) {
            return null;
        }
        $text = $value[$locale] ?? $value['en'] ?? null;
        if (!is_string($text) || trim($text) === '' || strlen($text) > 500 || preg_match('/[\p{C}\p{Zl}\p{Zp}]/u', $text) !== 0) {
            return null;
        }
        return $text;
    }

    /** @return list<string> */
    public static function slugs(string $selection, array $choices): array
    {
        if ($selection === 'none') return [];
        $result = [];
        foreach (explode(',', $selection) as $slug) {
            $slug = trim($slug);
            if (!isset($choices[$slug])) throw new \InvalidArgumentException('catalogue_selection');
            $result[] = self::PREFIX.$slug;
        }
        return array_values(array_unique($result));
    }

    /** @return list<string> */
    public static function numbers(string $selection, array $choices): array
    {
        if (trim($selection) === '') return [];
        $keys = array_keys($choices);
        $slugs = [];
        foreach (explode(',', $selection) as $number) {
            $number = trim($number);
            if (!preg_match('/^[1-9]\d{0,5}$/D', $number) || !isset($keys[(int) $number - 1])) {
                throw new \InvalidArgumentException('catalogue_selection');
            }
            $slugs[] = $keys[(int) $number - 1];
        }
        return self::slugs(implode(',', $slugs), $choices);
    }
}
