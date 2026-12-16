<?php

declare(strict_types=1);

/**
 * Describe existing service gates for a freshly loaded, authenticated /me user.
 * This is advisory: service endpoints still enforce their existing gates.
 *
 * The status comes from the live current-user lookup. Normal resident sessions
 * require verified status; suspended accounts have no normal session authority.
 * Complaints need that session; documents/appointments also need the historical
 * full-assurance policy in verification.php. Legacy verified users remain full.
 *
 * @param array<string, mixed> $user
 * @return array{document_requests: bool, appointments: bool, complaints: bool, identity_assurance: string}
 */
function oroconnect_service_capabilities(?PDO $pdo, array $user): array
{
    $restricted = [
        'document_requests' => false,
        'appointments' => false,
        'complaints' => false,
        'identity_assurance' => 'restricted',
    ];
    $status = (string) ($user['verification_status'] ?? '');
    if ((int) ($user['id'] ?? 0) < 1 || $status === 'suspended') {
        return $restricted;
    }

    // Match the existing admin bypass in both verification gates, after the
    // session-level suspension restriction shared by all accounts.
    if (strtolower((string) ($user['role'] ?? '')) === 'admin') {
        return [
            'document_requests' => true,
            'appointments' => true,
            'complaints' => true,
            'identity_assurance' => 'full',
        ];
    }
    if ($status !== 'verified') {
        return $restricted;
    }

    $unavailable = array_replace($restricted, ['identity_assurance' => 'unavailable']);
    if ($pdo === null) {
        return $unavailable;
    }
    try {
        // Keep the SQL policy identical to oroconnect_require_full_identity_assurance:
        // any manual/biometric approval supersedes any name-only approval,
        // regardless of chronology. No auto_approved log means legacy full.
        $stmt = $pdo->prepare(
            "SELECT
                MAX(CASE WHEN verification_status IN ('manually_approved', 'verified') THEN 1 ELSE 0 END) AS full_assurance,
                MAX(CASE WHEN verification_status = 'auto_approved' THEN 1 ELSE 0 END) AS name_only_approval
              FROM face_verification_logs WHERE user_id = :id"
        );
        if ($stmt === false || !$stmt->execute([':id' => (int) $user['id']])) {
            return $unavailable;
        }
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)
            || !array_key_exists('full_assurance', $row)
            || !array_key_exists('name_only_approval', $row)) {
            return $unavailable;
        }
        $nameOnly = (int) $row['name_only_approval'] === 1 && (int) $row['full_assurance'] === 0;
        if($nameOnly&&defined('OROCONNECT_UNIFIED_ACTIVE')&&OROCONNECT_UNIFIED_ACTIVE===true
            &&(UnifiedDevelopment::configuration()['localhost_demo']??null)===true){
            require_once __DIR__.'/../services/VerificationService.php';
            $nameOnly=VerificationService::hasNameOnlyApproval($pdo,(int)$user['id']);
        }
        return [
            'document_requests' => !$nameOnly,
            'appointments' => !$nameOnly,
            'complaints' => true,
            'identity_assurance' => $nameOnly ? 'name_only' : 'full',
        ];
    } catch (Throwable $e) {
        // Eligibility lookup errors must neither grant access nor invalidate
        // the authenticated user. Do not log user/evidence/query details.
        return $unavailable;
    }
}
