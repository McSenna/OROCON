<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(2);
require_once __DIR__.'/../services/local/LocalLlamaOroBot.php';
$checks = 0;
function ok(bool $v, string $label): void { global $checks; $checks++; if (!$v) throw new RuntimeException('FAIL '.$label); }
function refused(callable $work, string $expected): void {
    try { $work(); } catch (RuntimeException $error) {
        ok($error->getMessage() === $expected, 'safe refusal '.$expected); return;
    }
    ok(false, 'expected refusal '.$expected);
}
function response(string $content = '{"explanation":"Use the appointment screen.","source_indexes":[0]}'): string {
    return json_encode(['model' => LocalLlamaQwenProvider::MODEL, 'choices' => [
        ['index' => 0, 'finish_reason' => 'stop', 'message' => ['role' => 'assistant', 'content' => $content]]]], JSON_THROW_ON_ERROR);
}
$directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'oroconnect-llama-unit-'.bin2hex(random_bytes(8));
if (!mkdir($directory, 0700)) throw new RuntimeException('TEST_PRIVATE_DIRECTORY');
$guard = new LocalAiJobGuard($directory, fn() => 8192, fn() => true);
$public = ['request' => ['topics' => ['appointments'], 'intent' => 'workflow', 'language' => 'english'],
    'facts' => [['topic' => 'appointments', 'text' => 'Use the appointment screen.', 'reference' => 'SYNTHETIC-PUBLIC']]];
$calls = 0; $admissions = 0; $captured = [];
$admit = function () use (&$admissions): array { $admissions++; return LocalLlamaQwenProvider::requiredAdmission(); };
$wire = function ($url, $body) use (&$calls, &$captured): string {
    $calls++; $captured = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
    ok($url === 'http://127.0.0.1:11434/v1/chat/completions', 'fixed private completion endpoint');
    return response();
};
$provider = new LocalLlamaQwenProvider($guard, true, $admit, $wire);
try {
    foreach (['english', 'filipino', 'mixed_english_filipino', 'bicolano'] as $language) {
        $input = $public; $input['request']['language'] = $language;
        ok($provider($input)['source_indexes'] === [0], 'language contract '.$language);
        $sent = json_decode($captured['messages'][1]['content'], true);
        ok($sent['request']['language'] === $language, 'language sent '.$language);
    }
    ok($captured['model'] === LocalLlamaQwenProvider::MODEL && $captured['stream'] === false, 'fixed model and no stream');
    ok($captured['max_tokens'] === 256 && $captured['chat_template_kwargs']['enable_thinking'] === false, 'bounded nonthinking output');
    ok($captured['response_format']['schema']['additionalProperties'] === false, 'closed generated schema');
    ok($captured['response_format']['schema']['properties']['source_indexes']['maxItems'] === count($public['facts']), 'source index list bounded to supplied facts');
    // Reuse the literal prompt from the preserved successful native wire contract.
    // Read the reviewed source as text; never execute or repeat its benchmark.
    $native=file_get_contents(__DIR__.'/../../benchmarks/local-ai-vps-20261207-r3/bundle/benchmark.py');
    preg_match("/'messages':\\[\\{'role':'system','content':'([^']+)'\\}/",$native,$nativePrompt);
    ok(isset($nativePrompt[1]) && $captured['messages'][0]['content']===$nativePrompt[1], 'same instruction as preserved native successful request');
    ok(!array_key_exists('tools', $captured) && !array_key_exists('user', $captured), 'no tools or resident identity');
    refused(fn() => (new LocalLlamaQwenProvider($guard))($public), 'LOCAL_LLAMA_DISABLED');
    refused(fn() => (new LocalLlamaQwenProvider($guard, true, null, $wire))($public), 'LOCAL_LLAMA_ADMISSION_REQUIRED');
    foreach (LocalLlamaQwenProvider::requiredAdmission() as $key => $value) {
        $invalid = LocalLlamaQwenProvider::requiredAdmission(); unset($invalid[$key]);
        refused(fn() => (new LocalLlamaQwenProvider($guard, true, fn() => $invalid, $wire))($public), 'LOCAL_LLAMA_ADMISSION_REQUIRED');
        $invalid = LocalLlamaQwenProvider::requiredAdmission();
        $invalid[$key] = is_int($value) ? $value + 1 : (is_bool($value) ? !$value : 'UNAPPROVED');
        refused(fn() => (new LocalLlamaQwenProvider($guard, true, fn() => $invalid, $wire))($public), 'LOCAL_LLAMA_ADMISSION_REQUIRED');
    }
    $before = $calls;
    refused(fn() => (new LocalLlamaQwenProvider(new LocalAiJobGuard($directory, fn() => 4095, fn() => true), true, $admit, $wire))($public), 'LOCAL_AI_INSUFFICIENT_MEMORY');
    ok($calls === $before, 'low memory makes no request');
    $lock = fopen($directory.DIRECTORY_SEPARATOR.'local-ai.job.lock', 'r+b'); flock($lock, LOCK_EX);
    $beforeAdmission = $admissions;
    refused(fn() => $provider($public), 'LOCAL_AI_BUSY');
    ok($calls === $before && $admissions === $beforeAdmission, 'contention launches no job');
    flock($lock, LOCK_UN); fclose($lock);

    foreach (['request_extra', 'topic', 'language', 'intent', 'empty_topics', 'extra_fact', 'empty_facts', 'oversize', 'utf8'] as $kind) {
        $invalid = $public;
        switch ($kind) {
            case 'request_extra': $invalid['request']['password'] = 'SYNTHETIC-NEVER-SEND'; break;
            case 'topic': $invalid['request']['topics'] = ['private_records']; break;
            case 'language': $invalid['request']['language'] = 'unsupported'; break;
            case 'intent': $invalid['request']['intent'] = 'approve_account'; break;
            case 'empty_topics': $invalid['request']['topics'] = []; break;
            case 'extra_fact': $invalid['facts'][0]['resident_id'] = 1; break;
            case 'empty_facts': $invalid['facts'] = []; break;
            case 'oversize': $invalid['facts'][0]['text'] = str_repeat('x', 4001); break;
            case 'utf8': $invalid['facts'][0]['text'] = "\xff"; break;
        }
        $before = $calls;
        refused(fn() => $provider($invalid), $kind === 'oversize' ? 'LOCAL_LLAMA_CONTEXT_BOUND' : 'LOCAL_LLAMA_PUBLIC_INPUT_REQUIRED');
        ok($calls === $before, 'invalid input makes no request '.$kind);
    }
    $make = fn(string $raw) => new LocalLlamaQwenProvider($guard, true, $admit, fn() => $raw);
    foreach (['', '[]', '{', "\xff", '{"value":NaN}'] as $bad) refused(fn() => ($make($bad))($public), 'LOCAL_LLAMA_INVALID_JSON');
    refused(fn() => ($make(str_repeat('x', 16385)))($public), 'LOCAL_LLAMA_RESPONSE_BOUND');
    refused(fn() => ($make('{"model":"x","model":"y"}'))($public), 'LOCAL_LLAMA_DUPLICATE_KEY');
    foreach (['model', 'length', 'choices', 'role', 'tools', 'reasoning', 'refusal', 'index'] as $kind) {
        $v = json_decode(response(), true);
        switch ($kind) {
            case 'model': $v['model'] = 'another-model'; break;
            case 'length': $v['choices'][0]['finish_reason'] = 'length'; break;
            case 'choices': $v['choices'][] = $v['choices'][0]; break;
            case 'role': $v['choices'][0]['message']['role'] = 'user'; break;
            case 'tools': $v['choices'][0]['message']['tool_calls'] = [['function' => 'approve']]; break;
            case 'reasoning': $v['choices'][0]['message']['reasoning_content'] = 'unbounded thought'; break;
            case 'refusal': $v['choices'][0]['message']['refusal'] = 'refused'; break;
            case 'index': $v['choices'][0]['index'] = '0'; break;
        }
        refused(fn() => ($make(json_encode($v)))($public), 'LOCAL_LLAMA_INCOMPLETE');
    }
    foreach (['{"explanation":"one","explanation":"two","source_indexes":[0]}',
        '{"explanation":"one","\\u0065xplanation":"two","source_indexes":[0]}',
        '{"extra":{"key":1,"key":2},"explanation":"one","source_indexes":[0]}'] as $bad) {
        refused(fn() => ($make(response($bad)))($public), 'LOCAL_LLAMA_DUPLICATE_KEY');
    }
    foreach (['[]', '{', str_repeat('x', 5001)] as $bad) {
        refused(fn() => ($make(response($bad)))($public), strlen($bad) > 5000 ? 'LOCAL_LLAMA_RESPONSE_BOUND' : 'LOCAL_LLAMA_INVALID_JSON');
    }
    foreach ([['explanation' => '', 'source_indexes' => [0]], ['explanation' => 'x', 'source_indexes' => []],
        ['explanation' => 'x', 'source_indexes' => [1]], ['explanation' => 'x', 'source_indexes' => ['0']],
        ['explanation' => 'x', 'source_indexes' => [0], 'approved' => true]] as $bad) {
        refused(fn() => ($make(response(json_encode($bad))))($public), 'LOCAL_LLAMA_OUTPUT_SCHEMA');
    }
    $spaced = " {\n \"source_indexes\" : [0], \"explanation\" : \"Marhay na aldaw.\" } ";
    ok(($make(response($spaced)))($public)['explanation'] === 'Marhay na aldaw.', 'legal JSON spacing/order and Unicode allowed');
    $deep = '{"nested":'.str_repeat('[', 13).'0'.str_repeat(']', 13).'}';
    refused(fn() => ($make($deep))($public), 'LOCAL_LLAMA_INVALID_JSON');

    $bot = new LocalOroBot(Closure::fromCallable($provider));
    $before = $calls;
    $answer = $bot->chat('appointment SECRET-MARKER-RAW', fn() => null);
    ok($answer['provider_used'] && $answer['mode'] === 'ai_grounded_conversation', 'existing bot composition');
    ok(!str_contains(json_encode($captured), 'SECRET-MARKER-RAW'), 'raw question not transmitted');
    ok($calls === $before + 1, 'one inference no automatic retry');
    $before = $calls;
    $private = $bot->chat('appointment my name is Fictional Resident', fn() => null);
    ok(!$private['provider_used'] && $private['mode'] === 'privacy_blocked' && $calls === $before, 'private question never dispatched');
    $networkCalls = 0;
    $outage = new LocalLlamaQwenProvider($guard, true, $admit, function () use (&$networkCalls) { $networkCalls++; throw new RuntimeException('SYNTHETIC-SECRET-ERROR'); });
    $answer = (new LocalOroBot(Closure::fromCallable($outage)))->chat('appointment', fn() => null);
    ok(!$answer['provider_used'] && $answer['mode'] === 'approved_guide', 'outage uses existing approved guide');
    ok($networkCalls === 1 && !str_contains(json_encode($answer), 'SYNTHETIC-SECRET-ERROR'), 'safe error no retry');
    foreach (['Pay PHP 999999 now.', 'Visit https://example.invalid', 'OTP: secret'] as $unsafe) {
        $bad = $make(response(json_encode(['explanation' => $unsafe, 'source_indexes' => [0]])));
        $answer = (new LocalOroBot(Closure::fromCallable($bad)))->chat('appointment', fn() => null);
        ok(!$answer['provider_used'] && $answer['mode'] === 'approved_guide', 'existing grounding rejects unsafe reply');
    }
    ok($guard->run(4096, fn() => true) === true, 'lock released after every exception');
    echo json_encode(['status' => 'PASS', 'checks' => $checks, 'transport' => 'SYNTHETIC_TEST_DOUBLE_ONLY',
        'genuine_inference' => 'NOT TESTED', 'database_connections' => 0, 'emails' => 0, 'production_operations' => 0]).PHP_EOL;
} finally {
    // Only this test's exclusive temporary lock/directory; no shared cache/data.
    $path = $directory.DIRECTORY_SEPARATOR.'local-ai.job.lock';
    if (is_file($path)) unlink($path);
    rmdir($directory);
}
