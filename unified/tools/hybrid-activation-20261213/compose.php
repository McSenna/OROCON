<?php
declare(strict_types=1);
/**
 * Hybrid registration activation: candidate composer (owner-run, root, on the VPS).
 *
 * Builds the release record, private configuration, artifact references and
 * source manifest for release_scope "basic-ocr-manual-registration" in hybrid
 * mode, computes every technical binding, then runs the REAL production
 * validator (BasicRegistrationPrivatePolicy::inspect) of the live backend.
 *
 * It writes only into a NEW private output directory. It never edits the live
 * configuration, Apache, the database or any approval. Every authority field is
 * copied verbatim from the authority-issued approval file; nothing is defaulted.
 *
 * php compose.php --backend=/opt/oroconnect-official-release-20261211-v17-r1/backend \
 *   --runtime=/etc/oroconnect/release-20261209-r2/runtime.json \
 *   --approval=APPROVAL.json --acceptance=ACCEPTANCE.json --artifacts=DIR \
 *   --manifest-base=CURRENT-SOURCE-MANIFEST --manifest-entries=SOURCE-MANIFEST-ENTRIES.candidate.sha256 \
 *   --out=/etc/oroconnect/hybrid-registration-YYYYMMDD
 */
if (PHP_SAPI !== 'cli') exit(78);

function fail(string $code, string $detail = ''): never
{
    fwrite(STDERR, "COMPOSE_FAILED $code" . ($detail !== '' ? " ($detail)" : '') . "\n");
    exit(2);
}
function readJson(string $path): array
{
    if (!is_file($path) || is_link($path)) fail('INPUT_FILE_REQUIRED', $path);
    $v = json_decode((string)file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($v) || array_is_list($v)) fail('INPUT_OBJECT_REQUIRED', $path);
    return $v;
}
function placeholder(mixed $v): bool
{
    return !is_string($v) || trim($v) === '' || preg_match('/[<>]|\bTBD\b|\bTODO\b|_{3,}|INERT|SYNTHETIC|DRAFT/i', $v) === 1;
}
function writePrivate(string $path, string $bytes): string
{
    if (file_exists($path)) fail('OUTPUT_EXISTS', $path);
    $old = umask(0077);
    try { if (file_put_contents($path, $bytes, LOCK_EX) !== strlen($bytes)) fail('OUTPUT_WRITE_FAILED', $path); }
    finally { umask($old); }
    @chmod($path, 0600);
    return hash('sha256', $bytes);
}

$o = getopt('', ['backend:', 'runtime:', 'approval:', 'acceptance:', 'artifacts:', 'manifest-base:', 'manifest-entries:', 'out:', 'now:']);
foreach (['backend', 'runtime', 'approval', 'acceptance', 'artifacts', 'manifest-base', 'manifest-entries', 'out'] as $k)
    if (!isset($o[$k]) || !is_string($o[$k]) || $o[$k] === '') fail('ARGUMENT_REQUIRED', "--$k");
$backend = realpath($o['backend']);
if ($backend === false || !is_file($backend . '/services/BasicRegistrationPrivatePolicy.php')) fail('BACKEND_REQUIRED');
require_once $backend . '/services/BasicRegistrationPrivatePolicy.php';
require_once $backend . '/services/RegistrationIntakePersistenceData.php';
$now = isset($o['now']) ? (int)$o['now'] : time();
$canon = static fn(array $v): string => RegistrationIntakePersistenceData::json($v);

// ---- 1. Institutional inputs (authority-issued; copied verbatim) -------------
$approval = readJson($o['approval']);
foreach (['approved_by', 'approval_reference', 'version'] as $k)
    if (placeholder($approval[$k] ?? null) || strlen($approval[$k]) > 160) fail('APPROVAL_FIELD_REQUIRED', $k);
foreach (['issued_at', 'expires_at'] as $k) if (!is_int($approval[$k] ?? null)) fail('APPROVAL_VALIDITY_REQUIRED', $k);
if ($approval['issued_at'] > $now || $approval['expires_at'] <= $now) fail('APPROVAL_NOT_CURRENTLY_VALID');
if (!is_string($approval['approval_document_sha256'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $approval['approval_document_sha256']))
    fail('APPROVAL_DOCUMENT_DIGEST_REQUIRED');
$institutionalKeys = [...BasicRegistrationProductionPolicy::INSTITUTIONAL, ...BasicRegistrationProductionPolicy::HYBRID_INSTITUTIONAL];
$institutional = [];
foreach ($institutionalKeys as $k) {
    $row = $approval['institutional'][$k] ?? null;
    if (!is_array($row) || ($row['approved'] ?? null) !== true || placeholder($row['reference'] ?? null)
        || !is_string($row['sha256'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $row['sha256']))
        fail('INSTITUTIONAL_RECORD_REQUIRED', $k);
    $institutional[$k] = ['approved' => true, 'reference' => $row['reference'], 'sha256' => $row['sha256']];
}
foreach (['public_registration_authorized', 'real_id_processing_authorized', 'automatic_account_activation_authorized'] as $k)
    if (($approval['decisions'][$k] ?? null) !== true) fail('AUTHORITY_DECISION_REQUIRED', $k);
if (($approval['decisions']['biometric_processing_authorized'] ?? null) !== false) fail('BIOMETRICS_MUST_STAY_DISABLED');

// ---- 2. Acceptance results (recorded by the reviewers; never defaulted) ------
$acceptanceBytes = (string)file_get_contents($o['acceptance']);
$acceptance = readJson($o['acceptance']);
$acceptedKeys = ['genuine_ocr', 'genuine_gmail_otp', 'manual_approval_rejection', 'masterlist_duplicate_safety', 'encrypted_evidence',
    'physical_basic_registration', 'native_database_acceptance', 'security_review', 'retention_acceptance', 'rollback_prepared',
    ...BasicRegistrationProductionPolicy::HYBRID_ACCEPTANCE];

// ---- 3. Approved policy artifacts --------------------------------------------
$artifactKeys = BasicRegistrationProductionPolicy::artifactKeys(true);
$artifacts = [];
foreach ($artifactKeys as $k) $artifacts[$k] = readJson(rtrim($o['artifacts'], '/\\') . "/$k.json");
if (isset($artifacts['basic']['manual_photo']))
    array_push($acceptedKeys, 'manual_photo_application_binding', 'manual_photo_staff_view', 'manual_photo_retention_recovery');
$accepted = [];
foreach ($acceptedKeys as $k) {
    if (($acceptance['accepted'][$k] ?? null) !== true) fail('ACCEPTANCE_RESULT_REQUIRED', $k);
    if (placeholder($acceptance['evidence'][$k] ?? null)) fail('ACCEPTANCE_EVIDENCE_REFERENCE_REQUIRED', $k);
    $accepted[$k] = true;
}

// ---- 4. Current live configuration (preserved except the activation keys) ----
$runtime = readJson($o['runtime']);
foreach (['db_host', 'db_port', 'db_name', 'db_user', 'private_datadir', 'private_root'] as $k)
    if (!array_key_exists($k, $runtime)) fail('RUNTIME_DATABASE_KEY_REQUIRED', $k);
$binding = [];
foreach (['db_host', 'db_port', 'db_name', 'db_user', 'private_datadir', 'private_root'] as $k) $binding[$k] = $runtime[$k];

// ---- 5. Write outputs --------------------------------------------------------
$out = rtrim($o['out'], '/\\');
if (file_exists($out)) fail('OUTPUT_DIRECTORY_EXISTS', $out);
$old = umask(0077); mkdir($out . '/artifacts', 0700, true); umask($old);
@chmod($out, 0700); @chmod($out . '/artifacts', 0700);
$out = realpath($out);

$artifactRefs = []; $artifactSha = [];
foreach ($artifacts as $k => $value) {
    $bytes = (string)file_get_contents(rtrim($o['artifacts'], '/\\') . "/$k.json");
    $path = $out . "/artifacts/$k.json";
    $artifactRefs[$k] = ['path' => $path, 'sha256' => writePrivate($path, $bytes)];
    $artifactSha[$k] = hash('sha256', $canon($value));
}
$acceptancePath = $out . '/acceptance.json';
$acceptanceSha = writePrivate($acceptancePath, $acceptanceBytes);

// Source manifest = current pinned manifest with the r2 post-deploy entries replacing changed paths.
$lines = [];
foreach ([$o['manifest-base'], $o['manifest-entries']] as $file) {
    foreach (preg_split("/\r?\n/", rtrim((string)file_get_contents($file))) as $line) {
        if ($line === '') continue;
        if (!preg_match('~^([a-f0-9]{64})  (\S+)$~D', $line, $m)) fail('MANIFEST_LINE_INVALID', $line);
        $lines[$m[2]] = $m[1];
    }
}
$manifest = '';
foreach ($lines as $path => $sha) $manifest .= "$sha  $path\n";
$manifestPath = $out . '/source-manifest.sha256';
$manifestSha = writePrivate($manifestPath, $manifest);

$release = [
    'version' => $approval['version'], 'approved_by' => $approval['approved_by'], 'approval_reference' => $approval['approval_reference'],
    'approval_document_sha256' => $approval['approval_document_sha256'],
    'release_scope' => BasicRegistrationProductionPolicy::SCOPE, 'application_id' => 'com.oroconnect.mobile', 'api_origin' => 'https://oroconnect.tech',
    'signer_sha256' => 'f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b',
    'issued_at' => $approval['issued_at'], 'expires_at' => $approval['expires_at'],
    'public_registration_authorized' => true, 'real_id_processing_authorized' => true,
    'biometric_processing_authorized' => false, 'automatic_account_activation_authorized' => true,
    'institutional' => $institutional, 'accepted' => $accepted,
    'acceptance_sha256' => $acceptanceSha, 'source_manifest_sha256' => $manifestSha,
    'database_binding_sha256' => hash('sha256', $canon($binding)), 'artifact_sha256' => $artifactSha,
];
if (isset($artifacts['basic']['manual_photo'])) $release['manual_photo_processing_authorized'] = true;
$releasePath = $out . '/release.json';
$releaseSha = writePrivate($releasePath, json_encode($release, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n");

$config = $runtime;
$config['release_scope'] = BasicRegistrationProductionPolicy::SCOPE;
$config['production_enabled'] = true;
$config['public_registration_authorized'] = true;
$config['real_id_processing_authorized'] = true;
$config['biometric_processing_authorized'] = false;
$config['automatic_account_activation_authorized'] = true;
if (isset($artifacts['basic']['manual_photo'])) $config['manual_photo_processing_authorized'] = true;
$config['official_release'] = ['path' => $releasePath, 'sha256' => $releaseSha];
$config['basic_registration_artifacts'] = $artifactRefs;
$config['source_manifest'] = ['path' => $manifestPath, 'sha256' => $manifestSha];
$configPath = $out . '/runtime.json';
$configSha = writePrivate($configPath, json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n");

// ---- 6. Real production validator (same code path the server runs) ----------
try {
    $policy = BasicRegistrationPrivatePolicy::inspect($configPath, $configSha, $now);
    if (!$policy->capabilities()->enabled('registration')) fail('VALIDATOR_REGISTRATION_NOT_ENABLED');
} catch (Throwable $e) {
    fail('VALIDATOR_REFUSED', $e->getMessage());
}

$marker = hash('sha256', 'oroconnect-basic-registration:' . $releaseSha . ':' . $config['db_name']);
$env = "# Generated by compose.php. Values are hashes, not secrets.\n"
    . "SetEnv OROCONNECT_UNIFIED_CONFIG $configPath\n"
    . "SetEnv OROCONNECT_UNIFIED_CONFIG_SHA256 $configSha\n"
    . "SetEnv OROCONNECT_BASIC_REGISTRATION_EXECUTION_ENABLED 1\n"
    . "SetEnv OROCONNECT_BASIC_REGISTRATION_APPROVAL_SHA256 $releaseSha\n"
    . "SetEnv OROCONNECT_BASIC_VHOST $marker\n";
writePrivate($out . '/apache-env.conf', $env);
echo json_encode(['status' => 'HYBRID_CANDIDATE_VALIDATOR_PASS', 'out' => $out, 'runtime_sha256' => $configSha,
    'release_sha256' => $releaseSha, 'source_manifest_sha256' => $manifestSha, 'acceptance_sha256' => $acceptanceSha,
    'release_scope' => $config['release_scope'], 'public_registration_authorized' => true, 'real_id_processing_authorized' => true,
    'production_enabled' => true, 'automatic_account_activation_authorized' => true, 'biometric_processing_authorized' => false,
    'live_changed' => false], JSON_UNESCAPED_SLASHES) . "\n";
