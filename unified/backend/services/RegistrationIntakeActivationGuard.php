<?php
declare(strict_types=1);

/** Legacy name matching/manual approval must never activate the new KYC intake.
 * Accepted IntakeAutomaticApproval does not call this legacy service: its own
 * transaction verifies every server-owned condition and retires auth capability.
 */
final class RegistrationIntakeActivationGuard
{
    public static function legacy(PDO $db,int $user): void
    {
        // Membership is committed atomically with NEW account insertion and is
        // immutable afterward. Legacy code only refuses membership; it never
        // mutates this case. Avoid taking an intake lock AFTER legacy user locks.
        $s=$db->prepare('SELECT id FROM registration_intakes WHERE user_id=? LIMIT 1');$s->execute([$user]);
        if($s->fetchColumn()!==false)throw new RuntimeException('INTAKE_LEGACY_ACTIVATION_FORBIDDEN');
    }
}
