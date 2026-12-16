<?php
declare(strict_types=1);
require_once __DIR__.'/OCRRuntimeException.php';

/** Bounded Tesseract execution. No shell; stderr never becomes document text. */
final class TesseractProcess
{
    private const MAX_TEXT_BYTES = 1_048_576;
    private const MAX_DIAGNOSTIC_BYTES = 16_384;

    public static function run(string $binary, string $imagePath, bool $fallback, float $deadline,string $mode='text'): array
    {
        if (!function_exists('proc_open') || !function_exists('proc_get_status') || !function_exists('proc_terminate')) {
            throw new OCRRuntimeException('process_unavailable');
        }
        if (microtime(true) >= $deadline) throw new OCRRuntimeException('timeout');
        if(!in_array($mode,['text','osd'],true)||($mode==='osd'&&$fallback))throw new OCRRuntimeException('process_failed');
        $command = [$binary, $imagePath, 'stdout'];
        if($mode==='osd')array_push($command,'--psm','0','-l','osd');
        elseif (!$fallback) array_push($command, '--oem', '1', '--psm', '6', '-l', 'eng');
        // Windows PHP cannot make anonymous proc_open pipes non-blocking.
        // Private tmpfile handles avoid a blocking read/deadlock on either OS;
        // PHP removes them on close. Never log paths, stdout or stderr.
        $files = [1=>@tmpfile(),2=>@tmpfile()];
        $process = null; $pipes = []; $running = false; $exitCode = -1; $output = [];
        try {
            if (!is_resource($files[1]) || !is_resource($files[2])) throw new OCRRuntimeException('process_unavailable');
            $process = @proc_open($command, [0=>['pipe','r'],1=>$files[1],2=>$files[2]], $pipes, null, null, ['bypass_shell'=>true]);
            if (!is_resource($process)) throw new OCRRuntimeException('process_unavailable');
            $running = true;
            fclose($pipes[0]);
            while (true) {
                if (microtime(true) >= $deadline) throw new OCRRuntimeException('timeout');
                foreach ([1=>self::MAX_TEXT_BYTES,2=>self::MAX_DIAGNOSTIC_BYTES] as $index=>$limit) {
                    $stat = fstat($files[$index]);
                    if ($stat === false) throw new OCRRuntimeException('process_failed');
                    if ($stat['size'] > $limit) throw new OCRRuntimeException('output_limit');
                }
                $status = proc_get_status($process);
                if (!is_array($status)) throw new OCRRuntimeException('process_failed');
                $running = $status['running'];
                if (!$running) {
                    $exitCode = $status['exitcode'];
                    break;
                }
                usleep(10_000);
            }
            // Read only after exit, bounded even if a final write raced polling.
            foreach ([1=>self::MAX_TEXT_BYTES,2=>self::MAX_DIAGNOSTIC_BYTES] as $index=>$limit) {
                if (!rewind($files[$index])) throw new OCRRuntimeException('process_failed');
                $text = stream_get_contents($files[$index], $limit + 1);
                if ($text === false) throw new OCRRuntimeException('process_failed');
                if (strlen($text) > $limit) throw new OCRRuntimeException('output_limit');
                $output[$index] = $text;
            }
        } finally {
            // Kill an uncertain/running child before waiting or removing buffers.
            if (is_resource($process) && $running) @proc_terminate($process, 9);
            foreach ($pipes as $pipe) if (is_resource($pipe)) fclose($pipe);
            if (is_resource($process)) {
                $closed = proc_close($process);
                if ($exitCode < 0) $exitCode = $closed;
            }
            foreach ($files as $file) if (is_resource($file)) fclose($file);
        }
        if ($exitCode < 0) throw new OCRRuntimeException('process_failed');
        return ['stdout'=>$output[1], 'stderr'=>$output[2], 'exit_code'=>$exitCode];
    }
}
