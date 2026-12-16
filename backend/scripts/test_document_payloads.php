<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/MaintenanceScript.php';
if (!MaintenanceScript::enter(__FILE__, true)) {
    return;
}

$_SERVER['REQUEST_METHOD'] = 'POST';

function simulate(string $label, array $payload): void
{
    echo "=== $label ===\n";
    $GLOBALS['TEST_INPUT'] = json_encode($payload);
    ob_start();
    try {
        DocumentController::createRequest();
    } catch (Throwable $e) {
        echo json_encode(['exception' => $e->getMessage()]);
    }
    echo ob_get_clean() . "\n\n";
}

// Override input reading by temporarily patching - actually we need to set php://input
// Use direct method call instead

require_once __DIR__ . '/../controllers/DocumentController.php';

// Can't easily override php://input. Use reflection or duplicate logic.
// Instead write a small harness using stream wrapper - simpler: call via HTTP with file payloads
