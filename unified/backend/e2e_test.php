<?php

declare(strict_types=1);

/**
 * OROCONNECT Phase 2D.2A - isolated E2E test backend entry (local only).
 *
 * Test-only URL examples:
 *   Emulator:  http://10.0.2.2/oroconnect/backend/e2e_test.php/<route>
 *   LAN:       http://<PC-LAN-IP>/oroconnect/backend/e2e_test.php/<route>
 *
 * Boots the fail-closed guard first: if the resolved database target is not
 * exactly the disposable local `oroconnect_e2e_test`, the request is refused
 * before any controller runs. Production entry (index.php) is untouched.
 */

require_once __DIR__ . '/helpers/e2e_test_guard.php';

try {
    oroconnect_e2e_boot();
} catch (Throwable $e) {
    error_log('[e2e_test] guard refusal: ' . $e->getMessage());
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'Isolated test backend unavailable.']);
    exit;
}

require __DIR__ . '/index.php';
