<?php
declare(strict_types=1);

// Inert source-policy check: one fixed local .htaccess read; no app includes,
// configuration, SQL contents, subprocesses, writes, HTTP, or connections.
if (PHP_SAPI !== 'cli' || !class_exists(PDO::class) || PDO::getAvailableDrivers() !== []) {
    fwrite(STDERR, "Run with CLI PHP -n and no PDO drivers.\n");
    exit(2);
}

$policy = file_get_contents(__DIR__ . '/../.htaccess');
if (!is_string($policy)) {
    fwrite(STDERR, "FAIL: backend Apache policy could not be read.\n");
    exit(1);
}
$checks = 0;
$failed = 0;
$check = static function (bool $ok, string $label) use (&$checks, &$failed): void {
    ++$checks;
    if (!$ok) {
        ++$failed;
    }
    echo ($ok ? 'PASS: ' : 'FAIL: ') . $label . PHP_EOL;
};

// Inspect unconditional FilesMatch denial and explicit forbidden rewrite rules.
// These checks exercise the committed patterns; they do not emulate Apache
// authorization merging, URL decoding, PATH_INFO, modules, or server settings.
preg_match_all('~<FilesMatch\s+"([^"]+)">\s*Require\s+all\s+denied\s*</FilesMatch>~i', $policy, $filesBlocks);
$fileDenied = static function (string $name) use ($filesBlocks): bool {
    foreach ($filesBlocks[1] as $pattern) {
        if (preg_match('~' . str_replace('~', '\\~', $pattern) . '~D', $name) === 1) {
            return true;
        }
    }
    return false;
};
preg_match_all('~^\s*RewriteRule\s+(\S+)\s+-\s+\[([^\]]+)\]\s*$~mi', $policy, $rewriteMatches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
$fallback = strpos($policy, 'RewriteCond %{REQUEST_FILENAME} !-f');
$routeDenied = static function (string $path) use ($rewriteMatches, $fallback): bool {
    foreach ($rewriteMatches as $rule) {
        $flags = array_map('strtoupper', array_map('trim', explode(',', $rule[2][0])));
        if (!in_array('F', $flags, true) || !in_array('L', $flags, true)
            || $fallback === false || $rule[0][1] >= $fallback) {
            continue;
        }
        $pattern = '~' . str_replace('~', '\\~', $rule[1][0]) . '~' . (in_array('NC', $flags, true) ? 'i' : '');
        if (preg_match($pattern, $path) === 1) {
            return true;
        }
    }
    return false;
};

foreach (['schema.sql', 'SCHEMA.SQL', 'schema.Sql.gz', 'seed.sql.bak'] as $name) {
    $check($fileDenied($name), 'SQL artifact denied independently of rewrite: ' . $name);
}
foreach (['schema.sql', 'SCHEMA.SQL/extra', 'migrations/reviewed.sql', 'migrations/reviewed.SQL/extra',
    'tests/BackendSourceExposurePolicyTest.php', 'TESTS/support/Entry.php/extra', 'tests',
    'sql/ddl.sql', 'scripts/tool.php/extra', 'cron/worker.php', 'config/database.php/extra'] as $path) {
    $check($routeDenied($path), 'source path denied before existing-file fallback: ' . $path);
}
foreach (['.env', '.env.example', 'test-email.php', 'test-sms.php'] as $name) {
    $check($fileDenied($name), 'existing sensitive filename denial preserved: ' . $name);
}
foreach (['test-email.php/extra', 'test-sms.php/extra'] as $path) {
    $check($routeDenied($path), 'existing provider PATH_INFO denial preserved: ' . $path);
}
foreach (['index.php', 'register', 'csrf-token', 'login', 'documents/request', 'documents/history',
    'complaint/image/101', 'admin/document-request/101/certification-pdf',
    'admin/document-request/101/business-clearance-pdf', 'appointment/cancel',
    'func_test.php', 'e2e_test.php'] as $path) {
    $check(!$routeDenied($path) && !$fileDenied(basename($path)), 'public or guarded entry path remains outside new denials: ' . $path);
}
$check(str_contains($policy, 'RewriteRule ^ index.php [QSA,L]'), 'API rewrite target remains index.php');
echo "$checks source-policy checks; $failed failed. Apache runtime enforcement was not tested.\n";
exit($failed === 0 ? 0 : 1);
