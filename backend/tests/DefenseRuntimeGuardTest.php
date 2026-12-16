<?php
declare(strict_types=1);

namespace OroConnectDefenseRuntimeGuard {
    /** Entirely in-memory boundary: these values never authorize a real runtime. */
    final class Boundary
    {
        public static string $root, $json;
        public static array $environment = [], $ini = [];
        public static bool $markerExists = true, $canonical = true, $symlink = false;
        public static int $clock = 1805673600, $markerReads = 0;
        public static function reset(): array
        {
            self::$root = 'C:/synthetic-memory-only/oroconnect-defense-0123456789abcdef01234567';
            self::$environment = ['OROCONNECT_ENV' => 'testing'];
            self::$ini = ['auto_prepend_file' => '', 'auto_append_file' => ''];
            self::$markerExists = true; self::$canonical = true; self::$symlink = false;
            self::$clock = 1805673600; self::$markerReads = 0;
            $config = ['namespace' => 'synthetic-defense-v1', 'production' => false,
                'run_id' => '0123456789abcdef01234567', 'database' => 'oro_defense_staging',
                'port' => 33319, 'root' => self::$root, 'expires_at' => self::$clock + 600];
            self::$json = \json_encode($config, JSON_THROW_ON_ERROR);
            return $config;
        }
    }
    function dirname(string $path, int $levels = 1): string { return Boundary::$root; }
    function realpath(string $path): string|false { return Boundary::$canonical ? $path : false; }
    function is_link(string $path): bool { return Boundary::$symlink; }
    function ini_get(string $option): string|false { return Boundary::$ini[$option] ?? false; }
    function getenv(?string $name = null, bool $localOnly = false): string|array|false
    {
        return $name === null ? Boundary::$environment : (Boundary::$environment[$name] ?? false);
    }
    function time(): int { return Boundary::$clock; }
    function file_get_contents(string $filename, bool $useIncludePath = false, mixed $context = null, int $offset = 0, ?int $length = null): string|false
    {
        if ($filename !== Boundary::$root . '/private.json') throw new \LogicException('Unexpected memory boundary read.');
        ++Boundary::$markerReads;
        if (!Boundary::$markerExists) throw new \RuntimeException('Synthetic marker unavailable.');
        return Boundary::$json;
    }
    // A future accidental connection/capture call fails before any real I/O.
    class PDO extends \PDO
    {
        public function __construct(mixed ...$arguments) { throw new \LogicException('Real database access is forbidden in this test.'); }
    }
    function fopen(mixed ...$arguments): never { throw new \LogicException('Real filesystem mutation is forbidden in this test.'); }
}

namespace {
    if (PHP_SAPI !== 'cli' || \PDO::getAvailableDrivers() !== []) exit(2);
    use OroConnectDefenseRuntimeGuard\Boundary;

    // Read only the reviewed adapter source. Relocating it under a namespace
    // makes PHP resolve the environmental functions above, leaving the actual
    // DefenseRuntime method bodies unchanged. No application bootstrap is loaded.
    $source = file_get_contents(__DIR__ . '/../../tools/defense-staging/Runtime.php');
    $body = preg_replace('/\A<\?php\s*declare\(strict_types=1\);/', '', $source, 1, $replacements);
    if ($replacements !== 1 || !is_string($body)) throw new RuntimeException('Unexpected reviewed runtime source header.');
    eval('declare(strict_types=1); namespace OroConnectDefenseRuntimeGuard; use \\RuntimeException;' . $body);
    $runtime = OroConnectDefenseRuntimeGuard\DefenseRuntime::class;
    $cache = new ReflectionProperty($runtime, 'config');
    $checks = 0;
    $check = static function(bool $ok, string $label) use (&$checks): void {
        if (!$ok) throw new RuntimeException('FAIL: ' . $label);
        ++$checks;
    };
    $reset = static function() use ($cache): array { $cache->setValue(null, null); return Boundary::reset(); };
    $set = static function(array $changes) use ($reset): void {
        $config = array_replace($reset(), $changes);
        Boundary::$json = json_encode($config, JSON_THROW_ON_ERROR);
    };
    $refused = static function(string $label) use ($runtime, $check): void {
        try { $runtime::config(); throw new LogicException('Configuration was unexpectedly accepted: ' . $label); }
        catch (RuntimeException|JsonException|TypeError $e) { $check(true, $label); }
    };

    $expected = $reset();
    $check($runtime::config() === $expected && Boundary::$markerReads === 1, 'matching in-memory fixture exercises positive config logic only');
    $check($runtime::config() === $expected && Boundary::$markerReads === 1, 'cached config does not reread marker');
    Boundary::$clock = $expected['expires_at'];
    $refused('cached lease expires at exact deadline');

    foreach (['production', 'staging', 'development', 'unknown', ''] as $mode) {
        $reset(); Boundary::$environment['OROCONNECT_ENV'] = $mode;
        $refused('wrong or missing application mode: ' . ($mode ?: 'empty'));
        $check(Boundary::$markerReads === 0, 'wrong mode refused before private marker access');
    }
    $reset(); unset(Boundary::$environment['OROCONNECT_ENV']);
    $refused('missing application mode');

    $reset(); Boundary::$markerExists = false;
    $refused('missing private marker');
    $reset(); Boundary::$markerExists = false;
    Boundary::$environment['OROCONNECT_DEFENSE_APPROVED'] = '1';
    Boundary::$environment['OROCONNECT_STAGING_ENABLED'] = '1';
    $refused('environment-only approval flags cannot replace private marker');

    foreach (['', '{malformed', 'null', '[]', '"plain text"'] as $json) {
        $reset(); Boundary::$json = $json;
        $refused('malformed or incomplete in-memory marker');
    }
    foreach ([
        ['namespace' => 'production'], ['namespace' => 'synthetic-defense-v2'],
        ['production' => true], ['production' => 'false'],
        ['run_id' => 'ffffffffffffffffffffffff'], ['run_id' => '0123456789abcdef012345678'],
        ['database' => 'oro_live_v2'], ['database' => 'oroconnect_db'], ['database' => ''],
        ['port' => 3306], ['port' => 3307], ['port' => 3317], ['port' => 33320], ['port' => '33319'],
        ['root' => 'C:/synthetic-memory-only/another-run'],
        ['expires_at' => 1805673599], ['expires_at' => 1805673600], ['expires_at' => 1805680801],
    ] as $changes) {
        $set($changes); $refused('incorrect scope/target/lease: ' . implode(',', array_keys($changes)));
    }
    $set(['expires_at' => Boundary::$clock + 7200]);
    $check($runtime::config()['expires_at'] === Boundary::$clock + 7200, 'maximum two-hour lease accepted by pure config logic');

    foreach ([
        'oroconnect-defense-short', 'oroconnect-defense-0123456789abcdef0123456g',
        'oroconnect-defense-0123456789abcdef01234567-extra', 'oroconnect-production-0123456789abcdef01234567',
    ] as $directory) {
        $reset(); Boundary::$root = 'C:/synthetic-memory-only/' . $directory;
        $refused('malformed run directory');
        $check(Boundary::$markerReads === 0, 'invalid run identity refused before marker read');
    }
    $reset(); Boundary::$canonical = false; $refused('noncanonical root');
    $reset(); Boundary::$symlink = true; $refused('symlink root');
    foreach (['auto_prepend_file', 'auto_append_file'] as $option) {
        $reset(); Boundary::$ini[$option] = 'synthetic-untrusted-loader.php';
        $refused('inherited loader refused: ' . $option);
    }
    foreach (['OROCONNECT_DB_PASSWORD', 'OROCONNECT_DB_NAME', 'OROCONNECT_TEST_DB_PASS', 'OROCONNECT_TEST_DB_NAME',
        'OROCONNECT_STAGING_PROFILE', 'OROCONNECT_LINUX_ACCEPTANCE_PROFILE', 'OROCONNECT_SMTP_PASSWORD', 'OROCONNECT_SMS_API_KEY'] as $key) {
        $reset(); Boundary::$environment[$key] = 'synthetic-placeholder-only';
        $refused('inherited configuration refused: ' . $key);
        $reset(); Boundary::$environment[$key] = '';
        $refused('present but empty inherited configuration refused: ' . $key);
    }
    $reset();
    $recipients = $runtime::emails();
    $check(count($recipients) === 358 && count(array_unique($recipients)) === 358, 'allowlist has 357 resident recipients plus separate administrator');
    $check(count(array_filter($recipients, static fn(string $email): bool => str_ends_with($email, '@defense.invalid'))) === 358, 'all synthetic recipients use reserved invalid domain');
    $check(!in_array('resident0358@defense.invalid', $recipients, true), 'recipient outside fixture range is absent');

    echo "$checks defense-runtime guard checks passed (in-memory seams; no execution authorization, private marker, database or infrastructure created).\n";
}
