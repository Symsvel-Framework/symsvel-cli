<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';
require dirname(__DIR__).'/src/OptionalModuleCatalogue.php';

use SymSvelCli\OptionalModuleCatalogue;
use SymSvelCli\OptionalSelectionCancelled;
use SymSvelCli\TerminalChecklist;
use Symfony\Component\Console\Output\ConsoleOutput;

$choices = [];
for ($i = 1; $i <= 15; ++$i) {
    $choices['module-'.$i] = ['name' => 'Module '.$i, 'description' => 'Description '.$i];
}
try {
    $mode = $argv[1] ?? '';
    if ($mode === 'account') {
        require dirname(__DIR__).'/src/RuntimePermissions.php';
        $account = \SymSvelCli\RuntimePermissions::resolvePosixHttpAccount(null, true);
        echo 'RESULT:'.($account['name'] ?? '').PHP_EOL;
        exit(0);
    }
    $result = TerminalChecklist::choose($choices, new ConsoleOutput(), OptionalModuleCatalogue::translator(),
        $mode === 'remembered' ? 'module-8' : null, $mode !== '');
    echo 'RESULT:'.json_encode($result, JSON_THROW_ON_ERROR).PHP_EOL;
    exit($result === null ? 1 : 0);
} catch (OptionalSelectionCancelled) {
    echo 'CANCELLED'.PHP_EOL;
    exit(130);
}
