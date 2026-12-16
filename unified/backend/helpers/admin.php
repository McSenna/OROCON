<?php
/**
 * OROCONNECT - Admin authorization helper
 *
 * Requires the authenticated PHP session user to have the admin role.
 */

declare(strict_types=1);

require_once __DIR__ . '/response.php';
require_once __DIR__ . '/session.php';

/**
 * @return array{id:int, role:string}
 */
function oroconnect_require_admin(): array
{
    $user = oroconnect_current_user();
    if ($user === null) {
        jsonResponse(false, 'Unauthorized. Admin login required.', [], 401);
    }

    if (strtolower((string) ($user['role'] ?? '')) !== 'admin') {
        jsonResponse(false, 'Forbidden. This account is not an admin.', [], 403);
    }

    return ['id' => (int) $user['id'], 'role' => (string) $user['role']];
}

/** Alias kept for cleaner middleware-style usage in controllers. */
function require_admin(): array
{
    return oroconnect_require_admin();
}
