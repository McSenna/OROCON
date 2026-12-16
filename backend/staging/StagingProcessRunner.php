<?php
declare(strict_types=1);

/** Runs the trusted staging PowerShell helper with bounded output and time. */
final class StagingProcessRunner
{
    private const FAILURE = 'Staging credential unavailable.';

    /**
     * @param list<string> $command
     * @param array{SystemRoot:string,WINDIR:string} $environment
     */
    public static function run(array $command, array $environment, string $workingDirectory, float $timeoutSeconds, int $maxOutputBytes): string
    {
        if ($command === [] || $command[0] === '' || $workingDirectory === ''
            || !isset($environment['SystemRoot'], $environment['WINDIR'])
            || $environment['SystemRoot'] !== $environment['WINDIR']
            || array_diff(array_keys($environment), ['SystemRoot', 'WINDIR']) !== []
            || $timeoutSeconds <= 0 || $maxOutputBytes < 1) {
            throw new RuntimeException(self::FAILURE);
        }

        $pipes = [];
        $process = @proc_open(
            $command,
            [0 => ['file', 'NUL', 'r'], 1 => ['pipe', 'w'], 2 => ['file', 'NUL', 'w']],
            $pipes,
            $workingDirectory,
            $environment,
            ['bypass_shell' => true]
        );
        if (!is_resource($process)) {
            throw new RuntimeException(self::FAILURE);
        }

        $output = '';
        $exitCode = null;
        $failed = false;
        $deadline = microtime(true) + $timeoutSeconds;
        try {
            do {
                $status = proc_get_status($process);
                if (!$status['running']) {
                    $statusCode = (int) $status['exitcode'];
                    if ($statusCode >= 0) {
                        $exitCode = $statusCode;
                    }
                    break;
                }
                if (microtime(true) >= $deadline) {
                    $failed = true;
                    break;
                }
                usleep(20000);
            } while (true);
        } catch (Throwable) {
            $failed = true;
        } finally {
            if ($failed) {
                @proc_terminate($process, 1);
            }
            if (isset($pipes[1]) && is_resource($pipes[1])) {
                // Do not read a live Windows subprocess pipe: PHP's Windows
                // pipe implementation may block despite nonblocking mode.
                // The helper emits only 43 bytes; excess output fills the
                // bounded OS pipe and is terminated by the deadline.
                if (!$failed) {
                    $output = @stream_get_contents($pipes[1], $maxOutputBytes + 1);
                    if (!is_string($output) || strlen($output) > $maxOutputBytes) {
                        $failed = true;
                        @proc_terminate($process, 1);
                    }
                } else {
                    @proc_terminate($process, 1);
                }
                fclose($pipes[1]);
            }
        }

        $closeCode = @proc_close($process);
        if ($exitCode === null || $exitCode < 0) {
            $exitCode = $closeCode;
        }
        if ($failed || $exitCode !== 0) {
            if ($output !== '') {
                if (function_exists('sodium_memzero')) {
                    try {
                        sodium_memzero($output);
                    } catch (Throwable) {
                        // Best effort only; do not replace the generic failure.
                    }
                }
                unset($output);
            }
            throw new RuntimeException(self::FAILURE);
        }
        return $output;
    }
}
