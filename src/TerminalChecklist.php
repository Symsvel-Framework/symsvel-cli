<?php

declare(strict_types=1);

namespace SymSvelCli;

use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Terminal;
use Symfony\Contracts\Translation\TranslatorInterface;

/** A small POSIX checklist; unsupported consoles retain Symfony line input. */
final class TerminalChecklist
{
    /** @return list<string>|null Selected slugs; null means unsupported terminal. */
    public static function choose(array $choices, OutputInterface $out, TranslatorInterface $t, ?string $preferred = null, bool $single = false): ?array
    {
        if (PHP_OS_FAMILY === 'Windows' || !OptionalModuleCatalogue::interactive()
            || !$out->isDecorated() || getenv('TERM') === 'dumb' || !Terminal::hasSttyAvailable()) {
            return null;
        }
        $terminal = new Terminal();
        $width = $terminal->getWidth();
        $rows = min(10, count($choices), $terminal->getHeight() - 7);
        if ($width < 40 || $rows < 1) {
            return null;
        }
        $saved = self::stty(['-g']);
        if ($saved === null || $saved === '' || strlen($saved) > 1024 || preg_match('/[\s\x00-\x1f]/', $saved) || str_starts_with($saved, '-')) {
            return null;
        }
        $active = false;
        $restore = static function () use (&$active, $saved): void {
            if (!$active) return;
            $active = false;
            self::stty([$saved]);
            fwrite(STDOUT, "\033[?25h");
        };
        register_shutdown_function($restore);
        $handlers = [];
        $previousAsync = null;
        try {
            // Ctrl+C must reach the reader as a byte so finally restores the TTY.
            $active = true;
            if (self::stty(['-icanon', '-echo', '-isig', '-ixon', 'min', '1', 'time', '0']) === null) {
                return null;
            }
            if (function_exists('pcntl_signal') && function_exists('pcntl_async_signals')) {
                $previousAsync = pcntl_async_signals(true);
                foreach ([SIGINT, SIGTERM, SIGHUP] as $signal) {
                    $handlers[$signal] = pcntl_signal_get_handler($signal);
                    pcntl_signal($signal, static function (): never { throw new OptionalSelectionCancelled(); });
                }
            }
            fwrite(STDOUT, "\033[?25l");
            $keys = array_keys($choices);
            $initial = $single && $preferred !== null ? array_search($preferred, $keys, true) : false;
            $state = ['cursor' => $initial === false ? 0 : $initial, 'selected' => [], 'escape' => ''];
            $lines = 0;
            while (true) {
                $cursor = $state['cursor'];
                $offset = max(0, min($cursor - $rows + 1, count($keys) - $rows));
                $display = [];
                for ($i = $offset; $i < $offset + $rows; ++$i) {
                    $slug = $keys[$i];
                    $display[] = ($i === $cursor ? ' > ' : '   ')
                        .($single ? '' : (isset($state['selected'][$i]) ? '[x] ' : '[ ] ')).$choices[$slug]['name'];
                }
                $display[] = '   '.$choices[$keys[$cursor]]['description'];
                $display[] = $t->trans($single ? 'account_position' : 'position', [
                    '%current%' => $cursor + 1, '%total%' => count($keys), '%count%' => count($state['selected']),
                ]);
                $display[] = $t->trans($single ? 'account_keys' : 'keys');
                $display[] = $t->trans('confirm_keys');
                if ($lines > 0) fwrite(STDOUT, "\033[".$lines."A");
                foreach ($display as $line) {
                    // Avoid wrapping, including names containing wide characters.
                    fwrite(STDOUT, "\r\033[2K".mb_strimwidth($line, 0, $width - 1, '…', 'UTF-8')."\n");
                }
                $lines = count($display);
                fflush(STDOUT);
                while (true) {
                    $byte = fgetc(STDIN);
                    if ($byte === false) throw new OptionalSelectionCancelled();
                    if ($single && $byte === ' ') continue;
                    $action = self::feed($state, $byte, count($keys));
                    if ($action === 'cancel') throw new OptionalSelectionCancelled();
                    if ($action === 'confirm') {
                        return $single ? [$keys[$state['cursor']]] : array_values(array_intersect_key($keys, $state['selected']));
                    }
                    if ($action === 'redraw') break;
                }
            }
        } finally {
            $restore();
            if ($previousAsync !== null) {
                foreach ($handlers as $signal => $handler) pcntl_signal($signal, $handler);
                pcntl_async_signals($previousAsync);
            }
        }
    }

    /** Decode ordinary/application cursor keys without consuming the following key. */
    public static function feed(array &$state, string $byte, int $count): string
    {
        if ($byte === "\x03" || $byte === "\x04") return 'cancel';
        if ($byte === "\x1b") {
            $state['escape'] = "\x1b";
            return 'ignore';
        }
        if ($state['escape'] === "\x1b" && ($byte === '[' || $byte === 'O')) {
            $state['escape'] .= $byte;
            return 'ignore';
        }
        if ($state['escape'] !== '') {
            $sequence = $state['escape'];
            $state['escape'] = '';
            if ($sequence !== "\x1b") {
                if ($byte === 'A') {
                    $state['cursor'] = ($state['cursor'] + $count - 1) % $count;
                    return 'redraw';
                }
                if ($byte === 'B') {
                    $state['cursor'] = ($state['cursor'] + 1) % $count;
                    return 'redraw';
                }
                // Consume unsupported CSI parameter sequences until their final byte.
                if (ord($byte) >= 0x20 && ord($byte) <= 0x3f && strlen($sequence) < 16) {
                    $state['escape'] = $sequence.$byte;
                }
                return 'ignore';
            }
        }
        if ($byte === ' ') {
            $cursor = $state['cursor'];
            if (isset($state['selected'][$cursor])) unset($state['selected'][$cursor]);
            else $state['selected'][$cursor] = true;
            return 'redraw';
        }
        return $byte === "\r" || $byte === "\n" ? 'confirm' : 'ignore';
    }

    /** Use the attached terminal, without shell interpolation or platform-specific flags. */
    private static function stty(array $arguments): ?string
    {
        $process = @proc_open(['stty', ...$arguments], [0 => STDIN, 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) return null;
        $result = stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        return proc_close($process) === 0 && is_string($result) ? trim($result) : null;
    }
}
