<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden.');
}

// Local Apache only. First prove directory denial using an inert PHP canary;
// only then request guarded maintenance entry points. No login/session or writes.
$directory = dirname(__DIR__) . '/scripts';
$name = '__oc01_probe_' . bin2hex(random_bytes(8)) . '.php';
$path = $directory . '/' . $name;
$marker = 'OC01-PHP-EXECUTED-' . bin2hex(random_bytes(8));
$handle = fopen($path, 'x');
if ($handle === false) { throw new RuntimeException('Could not create exclusive harmless canary.'); }
fwrite($handle, '<?php header("Content-Type: text/plain"); echo ' . var_export($marker, true) . ';');
fclose($handle);
$request = static function (string $url): array {
    $context = stream_context_create(['http' => ['method' => 'GET', 'ignore_errors' => true,
        'follow_location' => 0, 'timeout' => 10, 'header' => "Accept: application/json\r\n"]]);
    $body = file_get_contents($url, false, $context);
    if ($body === false || !isset($http_response_header[0])) { throw new RuntimeException('Local HTTP request failed.'); }
    preg_match('/\s(\d{3})\s/', $http_response_header[0], $match);
    return [(int) ($match[1] ?? 0), $body];
};
$base = 'http://localhost/oroconnect/backend/';
$checks = 0;
try {
    [$status, $body] = $request($base . 'scripts/' . $name);
    if ($status !== 403 || str_contains($body, $marker)) {
        throw new RuntimeException('Apache directory denial unverified; no maintenance script requests were made.');
    }
    $checks++;
    $resources = ['scripts/', 'scripts/e2e_doc_create.json', 'scripts/.htaccess',
        'scripts/debug_document_create.php/extra', 'scripts/subdirectory/not-found.php',
        'tests/MaintenanceScriptSafetyTest.php', 'tests/MaintenanceScriptEntryTest.php',
        'tests/MaintenanceScriptHttpTest.php'];
    foreach (glob($directory . '/*.php') as $file) {
        if (!str_starts_with(basename($file), '__oc01_')) { $resources[] = 'scripts/' . basename($file); }
    }
    foreach ($resources as $resource) {
        [$status, $body] = $request($base . $resource);
        if ($status !== 403 || str_contains($body, '<?php') || str_contains($body, 'Stack trace')) {
            throw new RuntimeException('Unexpected HTTP response for ' . $resource . '; status=' . $status);
        }
        $checks++;
    }
    foreach (['index.php/documents/types', 'documents/types'] as $resource) {
        [$status, $body] = $request($base . $resource);
        $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        if ($status !== 200 || ($data['success'] ?? false) !== true || !is_array($data['data']['document_types'] ?? null)
            || count($data['data']['document_types']) !== 5) {
            throw new RuntimeException('Public document-types regression: ' . $resource);
        }
        $checks++;
    }
    echo "PASS: $checks HTTP checks; Apache denies maintenance before execution; both document-types routes return 5 types.\n";
} finally {
    // This test owns exactly the exclusively-created file, never other script files.
    unlink($path);
}
