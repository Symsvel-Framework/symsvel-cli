<?php

declare(strict_types=1);

require dirname(__DIR__).'/src/OptionalModuleCatalogue.php';

use SymSvelCli\OptionalModuleCatalogue as Catalogue;

function ensure(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}
function reject(callable $operation): void
{
    try { $operation(); } catch (RuntimeException|InvalidArgumentException|JsonException) { return; }
    throw new LogicException('Invalid selection or catalogue accepted.');
}
function version(string $slug, string $version, array $requires, string $name): array
{
    return ['name' => 'symsvel-framework/module-'.$slug, 'version_normalized' => $version, 'extra' => [
        'symsvel-module' => ['manifest' => 'module.json', 'catalogue' => [
            'schema' => 1, 'name' => ['en' => $name, 'fr' => 'FR '.$name],
            'description' => ['en' => 'Description', 'fr' => 'Présentation'], 'requiresAny' => $requires,
        ]],
    ]];
}
$packages = [];
foreach ([
    version('roles', 'dev-dev', [], 'Native roles'),
    version('users', 'dev-dev', [], 'Native users'),
    version('demo', 'dev-dev', [], 'New provider'),
    version('demo', '1.2.0.0', [], 'Stable old'),
    version('demo', '1.10.0.0', [], 'Stable latest'),
    version('app-only', 'dev-dev', ['app'], 'App provider'),
    version('tracking', 'dev-dev', ['app', 'front'], 'Tracking'),
    version('bad-scope', 'dev-dev', ['unknown'], 'Bad'),
    version('bad-name', 'dev-dev', [], "Control \x1b"),
] as $entry) {
    $packages[$entry['name']][] = $entry;
}
$packages['symsvel-framework/module-unlisted'] = [['name' => 'symsvel-framework/module-unlisted', 'version_normalized' => 'dev-dev']];
$body = json_encode(['packages' => $packages], JSON_THROW_ON_ERROR);
$hash = sha1($body);
$path = 'include/all
$root = json_encode(['packages' => [], 'includes' => [$path => ['sha1' => $hash]]], JSON_THROW_ON_ERROR);
$read = static fn (string $p): string => match ($p) { 'packages.json' => $root, $path => $body, default => throw new LogicException('Unexpected URL') };
$native = ['symsvel-framework/module-roles', 'symsvel-framework/module-users'];
foreach (['bo' => ['demo'], 'app' => ['app-only', 'demo', 'tracking'], 'front' => ['demo', 'tracking'], 'all' => ['app-only', 'demo', 'tracking']] as $scope => $expected) {
    $choices = Catalogue::discover($read, true, $scope, $native, 'fr');
    ensure(array_keys($choices) === $expected, 'Scope or native filter mismatch: '.$scope);
    ensure($choices['demo']['name'] === 'FR New provider', 'French label missing');
}
$stable = Catalogue::discover($read, false, 'all', $native, 'de');
ensure(array_keys($stable) === ['demo'] && $stable['demo']['name'] === 'Stable latest', 'Stable version or EN fallback incorrect');
$choices = Catalogue::discover($read, true, 'all', $native, 'en');
ensure(Catalogue::numbers('2, 1,2', $choices) === ['symsvel-framework/module-demo', 'symsvel-framework/module-app-only'], 'Number selection or deduplication');
ensure(Catalogue::slugs('demo,tracking', $choices) === ['symsvel-framework/module-demo', 'symsvel-framework/module-tracking'], 'Explicit selection');
ensure(Catalogue::numbers('', $choices) === [] && Catalogue::slugs('none', $choices) === [], 'Skip selection');
reject(fn () => Catalogue::slugs('roles', $choices));
reject(fn () => Catalogue::slugs('demo:dev-dev', $choices));
reject(fn () => Catalogue::numbers('0,1', $choices));
reject(fn () => Catalogue::discover(static fn ($p) => $p === 'packages.json' ? $root : $body.' ', true, 'all', $native, 'en'));
reject(fn () => Catalogue::discover(static fn ($p) => '{"includes":{"https://evil.example/metadata.json":{"sha1":"bad"}}}', true, 'all', $native, 'en'));
ensure(Catalogue::select(true, 'all', $native, 'none') === [], 'Explicit skip must not fetch or load Symfony');
$messages = Catalogue::messages();
ensure(array_keys($messages['en']) === array_keys($messages['fr']), 'Dictionary key parity');
foreach ($messages['en'] as $key => $value) {
    ensure(trim($value) !== '' && trim($messages['fr'][$key]) !== '', 'Blank dictionary value');
    preg_match_all('/%[a-z]+%/', $value, $en);
    preg_match_all('/%[a-z]+%/', $messages['fr'][$key], $fr);
    ensure($en === $fr, 'Placeholder parity');
}
echo "Optional catalogue, channel, scopes, selection and dictionaries: OK\n";
.$hash.'.json';
$root = json_encode(['packages' => [], 'includes' => [$path => ['sha1' => $hash]]], JSON_THROW_ON_ERROR);
$read = static fn (string $p): string => match ($p) { 'packages.json' => $root, $path => $body, default => throw new LogicException('Unexpected URL') };
$native = ['symsvel-framework/module-roles', 'symsvel-framework/module-users'];
foreach (['bo' => ['demo'], 'app' => ['app-only', 'demo', 'tracking'], 'front' => ['demo', 'tracking'], 'all' => ['app-only', 'demo', 'tracking']] as $scope => $expected) {
    $choices = Catalogue::discover($read, true, $scope, $native, 'fr');
    ensure(array_keys($choices) === $expected, 'Scope or native filter mismatch: '.$scope);
    ensure($choices['demo']['name'] === 'FR New provider', 'French label missing');
}
$stable = Catalogue::discover($read, false, 'all', $native, 'de');
ensure(array_keys($stable) === ['demo'] && $stable['demo']['name'] === 'Stable latest', 'Stable version or EN fallback incorrect');
$choices = Catalogue::discover($read, true, 'all', $native, 'en');
ensure(Catalogue::numbers('2, 1,2', $choices) === ['symsvel-framework/module-demo', 'symsvel-framework/module-app-only'], 'Number selection or deduplication');
ensure(Catalogue::slugs('demo,tracking', $choices) === ['symsvel-framework/module-demo', 'symsvel-framework/module-tracking'], 'Explicit selection');
ensure(Catalogue::numbers('', $choices) === [] && Catalogue::slugs('none', $choices) === [], 'Skip selection');
reject(fn () => Catalogue::slugs('roles', $choices));
reject(fn () => Catalogue::slugs('demo:dev-dev', $choices));
reject(fn () => Catalogue::numbers('0,1', $choices));
reject(fn () => Catalogue::discover(static fn ($p) => $p === 'packages.json' ? $root : $body.' ', true, 'all', $native, 'en'));
reject(fn () => Catalogue::discover(static fn ($p) => '{"includes":{"https://evil.example/metadata.json":{"sha1":"bad"}}}', true, 'all', $native, 'en'));
ensure(Catalogue::select(true, 'all', $native, 'none') === [], 'Explicit skip must not fetch or load Symfony');
$messages = Catalogue::messages();
ensure(array_keys($messages['en']) === array_keys($messages['fr']), 'Dictionary key parity');
foreach ($messages['en'] as $key => $value) {
    ensure(trim($value) !== '' && trim($messages['fr'][$key]) !== '', 'Blank dictionary value');
    preg_match_all('/%[a-z]+%/', $value, $en);
    preg_match_all('/%[a-z]+%/', $messages['fr'][$key], $fr);
    ensure($en === $fr, 'Placeholder parity');
}
echo "Optional catalogue, channel, scopes, selection and dictionaries: OK\n";
