<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden.'); }
if (PDO::getAvailableDrivers() !== []) { fwrite(STDERR, "Use php -n without native database drivers.\n"); exit(2); }

require_once __DIR__ . '/../services/AdminActivityLogService.php';

$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    $checks++;
};
$invalid = static function (array $input) use ($check): void {
    try { AdminActivityLogService::filters($input); $check(false, 'invalid filter rejected'); }
    catch (InvalidArgumentException) { $check(true, 'invalid filter rejected'); }
};

$defaults = AdminActivityLogService::filters([]);
$check($defaults['page'] === 1 && $defaults['limit'] === 20 && $defaults['search'] === '' && $defaults['actor_id'] === null, 'safe pagination defaults apply');
$checked = AdminActivityLogService::filters(['page' => '3', 'limit' => '50', 'search' => 'document request', 'actor_id' => '7', 'action' => 'document_request_status_changed', 'module' => 'documents', 'date_from' => '2026-11-01', 'date_to' => '2026-11-12']);
$check($checked['page'] === 3 && $checked['limit'] === 50 && $checked['actor_id'] === 7 && $checked['module'] === 'documents', 'valid server-side filters normalize');
foreach ([['page' => '0'], ['limit' => '15'], ['actor_id' => '0'], ['action' => 'document request'], ['module' => 'unknown'], ['date_from' => '2026-02-30'], ['date_from' => '2026-11-02', 'date_to' => '2026-11-01'], ['search' => str_repeat('a', 121)]] as $input) $invalid($input);

$event = AdminActivityLogService::present([
    'id' => 88, 'action_type' => 'document_request_status_changed', 'actor_user_id' => 4,
    'actor_name' => 'Synthetic Administrator', 'actor_role' => 'admin', 'target_user_id' => 9,
    'created_at' => '2026-11-12 10:00:00',
    'metadata_json' => json_encode([
        'request_id' => 44, 'previous_status' => 'pending', 'new_status' => 'ready_for_pickup',
        'admin_notes' => 'Do not expose this', 'reason' => 'Do not expose this', 'payload_hash' => 'secret',
        'phone_number' => '09000000000', 'source' => 'online',
    ], JSON_THROW_ON_ERROR),
]);
$check($event['module'] === 'documents' && $event['target']['type'] === 'document_request' && $event['target']['id'] === 44, 'event projection derives document target safely');
$check($event['metadata'] === ['request_id' => 44, 'previous_status' => 'pending', 'new_status' => 'ready_for_pickup', 'source' => 'online'], 'projection excludes notes, contact data, hashes and arbitrary metadata');
$check($event['description'] === 'Document request status changed.' && $event['result'] === 'success', 'event projection produces safe human summary');

$failed = AdminActivityLogService::present(['id' => 89, 'action_type' => 'admin_login_otp_failed', 'actor_user_id' => 0, 'metadata_json' => '{"otp":"123456"}', 'created_at' => '2026-11-12 10:01:00']);
$check($failed['module'] === 'authentication' && $failed['result'] === 'denied' && $failed['metadata'] === [] && $failed['actor']['id'] === null, 'failed authentication projection redacts OTP and unattributed actor data');
$historical = AdminActivityLogService::present([
    'id' => 90, 'action_type' => 'legacy.unclassified_event', 'actor_user_id' => 12,
    'actor_name' => null, 'target_user_id' => null, 'metadata_json' => '{not valid json',
    'created_at' => '2020-01-01 00:00:00',
]);
$check($historical['module'] === 'other' && $historical['metadata'] === [] && $historical['actor']['name'] === 'Former administrator', 'malformed historical metadata and a missing actor profile fail safely');
$missingMetadata = AdminActivityLogService::present(['id' => 91, 'action_type' => 'legacy_event', 'actor_user_id' => 0, 'created_at' => '2020-01-01 00:00:01']);
$check($missingMetadata['metadata'] === [] && $missingMetadata['target']['id'] === null, 'missing historical metadata remains displayable without inferred identifiers');
$check(in_array('documents', AdminActivityLogService::modules(), true) && in_array('authentication', AdminActivityLogService::modules(), true), 'module allowlist is explicit');

$controller = file_get_contents(__DIR__ . '/../controllers/AdminActivityLogController.php');
$routes = file_get_contents(__DIR__ . '/../routes/api.php');
$check(is_string($controller) && substr_count($controller, 'oroconnect_require_admin();') === 3, 'every activity endpoint enforces administrator authorization');
$check(is_string($routes) && str_contains($routes, "'admin/activity-logs'") && str_contains($routes, "'admin/activity-logs/detail'"), 'read-only activity routes are registered');

echo "$checks database-free activity-log projection and security checks passed.\n";
