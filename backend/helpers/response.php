<?php
/**
 * OROCONNECT - JSON response helper
 *
 * Sends a consistent JSON shape for API consumers (e.g. Postman, frontend).
 */

declare(strict_types=1);

/**
 * Output JSON and stop script execution.
 *
 * @param bool   $success Whether the operation succeeded
 * @param string $message Human-readable message
 * @param array  $data    Optional payload (e.g. user object on login)
 * @param int    $httpCode HTTP status code (default 200)
 */
function jsonResponse(bool $success, string $message, array $data = [], int $httpCode = 200): void
{
    http_response_code($httpCode);
    header('Content-Type: application/json; charset=utf-8');

    echo json_encode(
        [
            'success' => $success,
            'message' => $message,
            'data'    => $data,
        ],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );

    exit;
}

/**
 * Validation failure response. In development, includes an `errors` array for debugging.
 *
 * @param array<int|string, mixed> $errors Field-level or rule-level errors (dev only)
 * @param array<string, mixed> $data Extra safe payload (e.g. allowed values)
 */
function jsonValidationFailed(
    string $message,
    array $errors = [],
    array $data = [],
    int $httpCode = 422
): void {
    require_once __DIR__ . '/exception.php';

    if (oroconnect_is_development() && $errors !== []) {
        $payload = array_merge($data, [
            'errors' => $errors,
        ]);
        jsonResponse(false, $message !== '' ? $message : 'validation failed', $payload, $httpCode);
    }

    jsonResponse(false, $message !== '' ? $message : 'Invalid request', $data, $httpCode);
}
