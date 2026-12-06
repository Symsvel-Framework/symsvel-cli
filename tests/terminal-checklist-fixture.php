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
    $result = TerminalChecklist::choose($choices, new ConsoleOutput(), OptionalModuleCatalogue::translator());
    echo 'RESULT:'.json_encode($result, JSON_THROW_ON_ERROR).PHP_EOL;
    exit($result === null ? 1 : 0);
} catch (OptionalSelectionCancelled) {
    echo 'CANCELLED'.PHP_EOL;
    exit(130);
}
