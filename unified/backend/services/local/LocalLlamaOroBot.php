<?php
declare(strict_types=1);
require_once __DIR__.'/LocalOroBot.php';

/** llama.cpp transport for the approved CPU/GGUF experiment. No runner startup,
 * model download, public route or production admission. Compose with LocalOroBot.
 * admission is an independently verified SERVER port, never request input. It
 * must recheck the installed generation/custody and native resource confinement.
 * The benchmark supervisor is NOT a persistent application inference service.
 */
final class LocalLlamaQwenProvider
{
    public const URL = 'http://127.0.0.1:11434/v1/chat/completions';
    public const MODEL = 'qwen3:0.6b';
    public const MODEL_SHA256 = '7f4030143c1c477224c5434f8272c662a8b042079a0a584f0a27a1684fe2e1fa';
    public const RUNTIME_ARCHIVE_SHA256 = '1c2206d316a8e4f96f9ec3dd13d58fab5546b32459174c76ebefb4caced50c18';

    public function __construct(
        private readonly LocalAiJobGuard $guard,
        private readonly bool $enabled = false,
        private readonly ?Closure $admission = null,
        private readonly ?Closure $transport = null
    ) {}

    public function __invoke(array $public): array
    {
        if (!$this->enabled) throw new RuntimeException('LOCAL_LLAMA_DISABLED');
        $body = self::body($public);
        // Same directory/lock as vision and the other local adapter. >=4GiB
        // admission is retained; the OS supervisor must enforce the 2GiB cap.
        return $this->guard->run(4096, function () use ($body, $public): array {
            if ($this->admission === null) throw new RuntimeException('LOCAL_LLAMA_ADMISSION_REQUIRED');
            $actual = ($this->admission)();
            $expected = self::requiredAdmission();
            if (!is_array($actual) || count($actual) !== count($expected)) {
                throw new RuntimeException('LOCAL_LLAMA_ADMISSION_REQUIRED');
            }
            foreach ($expected as $key => $value) {
                if (!array_key_exists($key, $actual) || $actual[$key] !== $value) {
                    throw new RuntimeException('LOCAL_LLAMA_ADMISSION_REQUIRED');
                }
            }
            $raw = $this->transport === null ? self::http($body) : ($this->transport)(self::URL, $body);
            $response = self::object($raw, 16384);
            $choices = $response['choices'] ?? null;
            if (($response['model'] ?? null) !== self::MODEL || !is_array($choices)
                || !array_is_list($choices) || count($choices) !== 1
                || ($choices[0]['index'] ?? null) !== 0 || ($choices[0]['finish_reason'] ?? null) !== 'stop') {
                throw new RuntimeException('LOCAL_LLAMA_INCOMPLETE');
            }
            $message = $choices[0]['message'] ?? null;
            if (!is_array($message) || ($message['role'] ?? null) !== 'assistant'
                || !is_string($message['content'] ?? null)
                || !empty($message['tool_calls']) || !empty($message['function_call'])
                || !empty($message['refusal']) || !empty($message['reasoning_content'])) {
                throw new RuntimeException('LOCAL_LLAMA_INCOMPLETE');
            }
            $answer = self::object($message['content'], 5000);
            $keys = array_keys($answer); sort($keys);
            if ($keys !== ['explanation', 'source_indexes'] || !is_string($answer['explanation'])
                || trim($answer['explanation']) === '' || !is_array($answer['source_indexes'])
                || !array_is_list($answer['source_indexes']) || $answer['source_indexes'] === []
                || count($answer['source_indexes']) > count($public['facts'])) {
                throw new RuntimeException('LOCAL_LLAMA_OUTPUT_SCHEMA');
            }
            foreach ($answer['source_indexes'] as $index) {
                if (!is_int($index) || !isset($public['facts'][$index])) {
                    throw new RuntimeException('LOCAL_LLAMA_OUTPUT_SCHEMA');
                }
            }
            // Existing OroBotConversation::reply remains responsible for numeric,
            // unsafe-content/source checks, current source rendering and fallback.
            return ['explanation' => $answer['explanation'], 'source_indexes' => $answer['source_indexes']];
        });
    }

    /** Required evidence SHAPE, not an approval or proof that a runner exists. */
    public static function requiredAdmission(): array
    {
        return ['schema' => 'oroconnect.local-runtime-admission.v1', 'runtime' => 'llama.cpp-b13017',
            'runtime_archive_sha256' => self::RUNTIME_ARCHIVE_SHA256, 'model_sha256' => self::MODEL_SHA256,
            'concurrency' => 1, 'threads' => 1, 'context_tokens' => 2048, 'cpu_limit' => 1,
            'memory_limit_bytes' => 2147483648, 'swap_limit_bytes' => 0,
            'loopback_only' => true, 'outbound_disabled' => true];
    }

    private static function body(array $public): string
    {
        if (array_keys($public) !== ['request', 'facts'] || !is_array($public['request'])
            || array_keys($public['request']) !== ['topics', 'intent', 'language']
            || !is_array($public['request']['topics']) || !array_is_list($public['request']['topics'])
            || !$public['request']['topics'] || count($public['request']['topics']) > 4
            || !in_array($public['request']['intent'], ['workflow', 'requirements', 'current_fees', 'navigation'], true)
            || !in_array($public['request']['language'], ['english', 'filipino', 'mixed_english_filipino', 'bicolano'], true)
            || !is_array($public['facts']) || !array_is_list($public['facts'])
            || !$public['facts'] || count($public['facts']) > 7) {
            throw new RuntimeException('LOCAL_LLAMA_PUBLIC_INPUT_REQUIRED');
        }
        $allowed = array_merge(array_keys(DocumentRequestCatalog::services()), OroBotConversation::TOPICS);
        foreach ($public['request']['topics'] as $topic) {
            if (!in_array($topic, $allowed, true)) throw new RuntimeException('LOCAL_LLAMA_PUBLIC_INPUT_REQUIRED');
        }
        foreach ($public['facts'] as $fact) {
            if (!is_array($fact) || array_keys($fact) !== ['topic', 'text', 'reference']
                || !is_string($fact['text']) || trim($fact['text']) === '' || !is_string($fact['reference'])
                || !in_array($fact['topic'], $public['request']['topics'], true)) {
                throw new RuntimeException('LOCAL_LLAMA_PUBLIC_INPUT_REQUIRED');
            }
        }
        try { $input = json_encode($public, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE); }
        catch (JsonException) { throw new RuntimeException('LOCAL_LLAMA_PUBLIC_INPUT_REQUIRED'); }
        if (strlen($input) > 4000) throw new RuntimeException('LOCAL_LLAMA_CONTEXT_BOUND');
        $schema = ['type' => 'object', 'properties' => ['explanation' => ['type' => 'string'],
            'source_indexes' => ['type' => 'array', 'items' => ['type' => 'integer', 'minimum' => 0,
                'maximum' => count($public['facts']) - 1], 'minItems' => 1, 'maxItems' => count($public['facts'])]],
            'required' => ['explanation', 'source_indexes'], 'additionalProperties' => false];
        return json_encode(['model' => self::MODEL, 'stream' => false, 'max_tokens' => 256,
            'temperature' => 0.7, 'top_p' => 0.8, 'chat_template_kwargs' => ['enable_thinking' => false],
            'response_format' => ['type' => 'json_object', 'schema' => $schema],
            'messages' => [['role' => 'system', 'content' => 'You are OroBot. Explain ONLY these public source facts in the requested language. Bicolano means Central Bikol. Never invent prices, schedules, policies or completed actions. Return JSON explanation and source_indexes only. Use short plain prose, no numbered lists, no new numbers, URLs or markup. Cite existing source indexes only.'],
                ['role' => 'user', 'content' => $input]]], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    /** Bounded JSON with duplicate detection even for escaped/nested key aliases.
     * json_decode validates grammar/UTF-8 first; token scanning retains keys that
     * ordinary decoding would discard. Harmless whitespace/order are allowed.
     */
    private static function object(mixed $raw, int $limit): array
    {
        if (!is_string($raw) || strlen($raw) > $limit) throw new RuntimeException('LOCAL_LLAMA_RESPONSE_BOUND');
        try { $object = json_decode($raw, false, 14, JSON_THROW_ON_ERROR); }
        catch (JsonException) { throw new RuntimeException('LOCAL_LLAMA_INVALID_JSON'); }
        if (!$object instanceof stdClass) throw new RuntimeException('LOCAL_LLAMA_INVALID_JSON');
        preg_match_all('/"(?:[^"\\\\]|\\\\.)*"|[{}\[\]:,]|[^\s{}\[\]:,]+/s', $raw, $matches);
        $tokens = $matches[0]; $stack = [];
        foreach ($tokens as $i => $token) {
            if ($token === '{' || $token === '[') {
                $stack[] = $token === '{' ? [] : null;
                if (count($stack) > 12) throw new RuntimeException('LOCAL_LLAMA_INVALID_JSON');
            } elseif ($token === '}' || $token === ']') {
                array_pop($stack);
            } elseif (str_starts_with($token, '"') && ($tokens[$i + 1] ?? null) === ':') {
                $key = 'key:'.json_decode($token, true, 2, JSON_THROW_ON_ERROR); $last = count($stack) - 1;
                if (isset($stack[$last][$key])) throw new RuntimeException('LOCAL_LLAMA_DUPLICATE_KEY');
                $stack[$last][$key] = true;
            }
        }
        return json_decode($raw, true, 14, JSON_THROW_ON_ERROR);
    }

    private static function http(string $body): string
    {
        if (!function_exists('curl_init')) throw new RuntimeException('LOCAL_LLAMA_CURL_REQUIRED');
        $curl = curl_init(self::URL); $output = '';
        if ($curl === false) throw new RuntimeException('LOCAL_LLAMA_UNAVAILABLE');
        try {
            curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_PROXY => '',
                CURLOPT_FOLLOWLOCATION => false, CURLOPT_MAXREDIRS => 0, CURLOPT_PROTOCOLS => CURLPROTO_HTTP,
                CURLOPT_CONNECTTIMEOUT => 1, CURLOPT_TIMEOUT => 12,
                CURLOPT_WRITEFUNCTION => static function ($handle, string $part) use (&$output): int {
                    if (strlen($output) + strlen($part) > 16384) return 0;
                    $output .= $part; return strlen($part);
                }]);
            if (curl_exec($curl) === false) {
                throw new RuntimeException(curl_errno($curl) === CURLE_OPERATION_TIMEDOUT
                    ? 'LOCAL_LLAMA_DEADLINE' : 'LOCAL_LLAMA_UNAVAILABLE');
            }
            if (curl_getinfo($curl, CURLINFO_RESPONSE_CODE) !== 200) throw new RuntimeException('LOCAL_LLAMA_UNAVAILABLE');
            return $output;
        } finally { curl_close($curl); }
    }
}
