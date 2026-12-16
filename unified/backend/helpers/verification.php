<?php

declare(strict_types=1);

require_once __DIR__ . '/response.php';
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/../services/VerificationService.php';

/**
 * Block resident actions until identity verification is approved.
 * Does not apply to admins. Returns false and sends JSON 403 when blocked.
 */
function oroconnect_require_verified_user(): bool
{
    $user = oroconnect_current_user();
    if ($user === null) {
        jsonResponse(false, 'Identity verification required.', [], 403);
    }

    $role = strtolower((string) ($user['role'] ?? ''));
    if ($role === 'admin') {
        return true;
    }

    $userId = (int) $user['id'];

    try {
        $pdo = getDatabase();
        $stmt = $pdo->prepare(
            'SELECT verification_status FROM users WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $userId]);
        $status = (string) ($stmt->fetchColumn() ?: 'unverified');

        if ($status === 'verified') {
            return true;
        }

        if ($status === 'suspended') {
            jsonResponse(false, 'Your account has been suspended. Please contact the barangay office.', [
                'verification_status' => $status,
            ], 403);
        }

        $msg = $status === 'pending'
            ? 'Verification under review. Document and appointment requests unlock after approval.'
            : ($status === 'rejected'
                ? 'Verification was rejected. Please retry AI-assisted identity verification.'
                : 'Identity verification required before requesting documents or appointments.');
        jsonResponse(false, $msg, [
            'verification_status' => $status,
        ], 403);
    } catch (\Throwable $e) {
        error_log('[verification gate] ' . 'Operation failed.');
        jsonResponse(false, 'Identity verification required.', [], 403);
    }
}

/**
 * Explicit resident gate wrapper used by mobile and resident APIs.
 */
function require_verified_resident(): bool
{
    return oroconnect_require_verified_user();
}

/**
 * DB-RECOVERY-13C.4: full identity-assurance gate for sensitive resident
 * actions (official-document requests, appointments). Accounts approved by
 * name matching alone (an `auto_approved` verification log with no later
 * manual or biometric approval) must complete additional verification first.
 * Every other account — including all legacy verified accounts, which predate
 * the auto-approved outcome — is unaffected.
 */
function oroconnect_require_full_identity_assurance(): bool
{
    $user = oroconnect_current_user();
    if ($user === null) {
        jsonResponse(false, 'Identity verification required.', [], 403);
    }

    if (strtolower((string) ($user['role'] ?? '')) === 'admin') {
        return true;
    }

    $userId = (int) $user['id'];

    try {
        $pdo = getDatabase();
        if (VerificationService::hasNameOnlyApproval($pdo, $userId)) {
            jsonResponse(false, 'Additional identity verification is required before requesting this service. Please complete face or administrator verification.', [
                'verification_status' => (string) ($user['verification_status'] ?? ''),
            ], 403);
        }

        return true;
    } catch (\Throwable $e) {
        error_log('[assurance gate] ' . 'Operation failed.');
        jsonResponse(false, 'Identity verification required.', [], 403);
    }
}

/**
 * Require verification to be pending/under_review/rejected before retry operations.
 */
function require_pending_verification(): bool
{
    $user = oroconnect_read_verification_user();
    if (!$user) {
        jsonResponse(false, 'Verification session not found.', [], 403);
    }
    $status = strtolower((string) ($user['verification_status'] ?? 'unverified'));
    if (in_array($status, ['pending', 'under_review', 'rejected', 'failed', 'unverified'], true)) {
        return true;
    }
    jsonResponse(false, 'Verification action not allowed for the current status.', [
        'verification_status' => $status,
    ], 409);
}

/**
 * @return array<string, mixed>|null
 */
function oroconnect_read_verification_user(): ?array
{
    return oroconnect_current_user();
}
