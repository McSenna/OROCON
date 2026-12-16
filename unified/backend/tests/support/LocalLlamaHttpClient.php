<?php
declare(strict_types=1);
// CLI-only synthetic transport fixture. Not runtime admission/deployment code.
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--synthetic-loopback-http') exit(2);
require_once __DIR__.'/../../services/local/LocalLlamaOroBot.php';
$directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'oroconnect-llama-http-'.bin2hex(random_bytes(8));
if (!mkdir($directory, 0700)) exit(2);
try {
    $guard = new LocalAiJobGuard($directory, fn() => 8192, fn() => true);
    $provider = new LocalLlamaQwenProvider($guard, true, fn() => LocalLlamaQwenProvider::requiredAdmission());
    $result = (new LocalOroBot(Closure::fromCallable($provider)))->chat('How do I book an appointment?', fn() => null);
    echo json_encode(['mode' => $result['mode'], 'provider_used' => $result['provider_used'],
        'error_payload_exposed' => str_contains($result['answer'], 'PRIVATE-TEST-ERROR')], JSON_THROW_ON_ERROR).PHP_EOL;
} finally {
    $lock = $directory.DIRECTORY_SEPARATOR.'local-ai.job.lock';
    if (is_file($lock)) unlink($lock);
    rmdir($directory);
}
