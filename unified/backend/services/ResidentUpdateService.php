<?php
declare(strict_types=1);

require_once __DIR__ . '/VerificationService.php';
require_once __DIR__ . '/../helpers/credential_version.php';

final class ResidentUpdateException extends RuntimeException
{
    public function __construct(string $message, int $status, public readonly array $errors = [])
    {
        parent::__construct($message, $status);
    }
}

/** Partial administrative profile edits, separate from identity and account review. */
final class ResidentUpdateService
{
    public const STATUSES = ['active', 'inactive', 'moved_out', 'deceased'];
    public const EDITABLE = [
        'birthdate' => 10, 'place_of_birth' => 150, 'gender' => 20, 'civil_status' => 30,
        'nationality' => 50, 'occupation' => 100, 'house_no' => 50, 'address' => 2000,
        'contact_number' => 50, 'height' => 20, 'weight' => 0, 'weight_unit' => 10,
        'educational_attainment' => 100, 'resident_code' => 50,
    ];

    /** Validate only present fields. NULL/blank clears optional fields, never address. */
    public static function validate(array $payload): array
    {
        $values = [];
        $errors = [];
        foreach ($payload as $field => $raw) {
            if (in_array($field, ['id', 'update_token'], true)) { continue; }
            if (!array_key_exists($field, self::EDITABLE)) {
                $errors[$field] = 'This field cannot be changed through a profile edit.';
                continue;
            }
            if ($raw === null || $raw === '') {
                $values[$field] = null;
                if ($field === 'address') { $errors[$field] = 'Address cannot be cleared.'; }
                continue;
            }
            if ($field === 'weight') {
                if ((!is_string($raw) && !is_int($raw) && !is_float($raw))
                    || !is_numeric($raw) || !is_finite((float) $raw)
                    || (float) $raw < 0 || (float) $raw > 9999.99
                ) {
                    $errors[$field] = 'Enter a weight between 0 and 9999.99.';
                } else {
                    $values[$field] = round((float) $raw, 2);
                }
                continue;
            }
            if (!is_string($raw) || preg_match('//u', $raw) !== 1) {
                $errors[$field] = 'Enter a valid text value.';
                continue;
            }
            $value = preg_replace('/\s+/u', ' ', trim($raw));
            $length = preg_match_all('/./us', $value);
            if ($length > self::EDITABLE[$field] || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
                $errors[$field] = 'Enter a valid value within the field length limit.';
                continue;
            }
            $value = $value === '' ? null : $value;
            if ($field === 'address' && $value === null) { $errors[$field] = 'Address cannot be cleared.'; }
            if ($field === 'birthdate' && $value !== null) {
                $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
                if (!$date || $date->format('Y-m-d') !== $value || $value > date('Y-m-d')) {
                    $errors[$field] = 'Use a valid birthdate in YYYY-MM-DD format, no later than today.';
                }
            }
            $values[$field] = $value;
        }
        if ($values === [] && $errors === []) { $errors['_form'] = 'Supply at least one editable field.'; }
        return [$values, $errors];
    }

    /** Opaque optimistic-concurrency token; excludes joined account/display fields. */
    public static function token(array $resident): string
    {
        $snapshot = array_diff_key($resident, array_flip([
            'name', 'email', 'account_name', 'account_email', 'display_name', 'update_token',
        ]));
        ksort($snapshot);
        foreach ($snapshot as &$value) { $value = $value === null ? null : (string) $value; }
        unset($value);
        return hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR));
    }

    public static function update(PDO $pdo, int $adminId, int $residentId, array $payload, mixed $provedVersion = null): array
    {
        [$values, $errors] = self::validate($payload);
        if ($errors !== []) { throw new ResidentUpdateException('Please correct the highlighted fields.', 422, $errors); }
        return self::mutate($pdo, $adminId, $residentId, $payload, $values, false, $provedVersion);
    }

    public static function changeStatus(PDO $pdo, int $adminId, int $residentId, array $payload, mixed $provedVersion = null): array
    {
        $errors = [];
        foreach (array_keys($payload) as $field) {
            if (!in_array($field, ['id', 'update_token', 'masterlist_status', 'reason'], true)) {
                $errors[$field] = 'This field cannot be changed through the status workflow.';
            }
        }
        $status = $payload['masterlist_status'] ?? null;
        if (!is_string($status) || !in_array($status, self::STATUSES, true)) {
            $errors['masterlist_status'] = 'Choose an allowed masterlist status.';
        }
        $reason = $payload['reason'] ?? null;
        if (!is_string($reason) || trim($reason) === '' || preg_match('//u', $reason) !== 1
            || preg_match_all('/./us', $reason) > 1000) {
            $errors['reason'] = 'Enter a status-change reason of at most 1000 characters.';
        }
        if ($errors !== []) { throw new ResidentUpdateException('Please correct the highlighted fields.', 422, $errors); }
        return self::mutate($pdo, $adminId, $residentId, $payload, ['masterlist_status' => $status], true, $provedVersion);
    }

    private static function mutate(PDO $pdo, int $adminId, int $residentId, array $payload, array $values, bool $status, mixed $provedVersion): array
    {
        $token = $payload['update_token'] ?? null;
        if (!is_string($token) || preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1) {
            throw new ResidentUpdateException('Reload the resident before saving.', 422, ['update_token' => 'A current resident revision is required.']);
        }
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) { if (!$pdo->beginTransaction()) throw new RuntimeException('Resident transaction unavailable.'); }
        elseif ($pdo->exec('SAVEPOINT oc05_resident_update')===false) throw new RuntimeException('Resident savepoint unavailable.');
        try {
            $versioned=CredentialVersion::available($pdo);
            // Current locking read, before resident locks; retain authority
            // until the owning transaction commits. Mirror enrichment order.
            $actor = $pdo->prepare('SELECT role,verification_status'.($versioned?',auth_version':'').' FROM users WHERE id = :id LIMIT 1 FOR UPDATE');
            $actor->execute([':id' => $adminId]);
            $authority=$actor->fetch(PDO::FETCH_ASSOC);
            if (!$authority || $authority['role']!=='admin' || $authority['verification_status']==='suspended'
                || ($versioned && !CredentialVersion::equal($provedVersion,$authority['auth_version']??null))) {
                throw new ResidentUpdateException('Administrator access required.', 403);
            }
            // Lock the linked account before the resident/history FK writes.
            // Any concurrent link change still fails the existing row token.
            $hint=$pdo->prepare('SELECT user_id FROM residents WHERE id=:id');$hint->execute(['id'=>$residentId]);$linked=$hint->fetchColumn();
            if ($linked!==false && $linked!==null && (int)$linked!==$adminId) {
                $lock=$pdo->prepare('SELECT id FROM users WHERE id=:id FOR UPDATE');$lock->execute(['id'=>(int)$linked]);
            }
            $select = $pdo->prepare('SELECT * FROM residents WHERE id = :id LIMIT 1 FOR UPDATE');
            $select->execute([':id' => $residentId]);
            $before = $select->fetch(PDO::FETCH_ASSOC);
            if (!$before) { throw new ResidentUpdateException('Resident not found.', 404); }
            $hintUser=$linked===false || $linked===null ? null : (int)$linked;
            $lockedUser=$before['user_id']===null ? null : (int)$before['user_id'];
            if ($hintUser!==$lockedUser) {
                // An outer repeatable-read snapshot can be older than a token
                // supplied by another connection. Never acquire a new user's
                // history/FK lock after the resident lock in that situation.
                throw new ResidentUpdateException('Resident linkage changed. Reload before saving.',409);
            }
            if (!hash_equals(self::token($before), $token)) {
                throw new ResidentUpdateException('This resident changed since it was loaded. Reload it and review your changes.', 409);
            }
            $changes = [];
            foreach ($values as $field => $value) {
                $old = $before[$field];
                $same = $old === null || $value === null ? $old === $value
                    : ($field === 'weight' ? (float) $old === (float) $value : (string) $old === (string) $value);
                if (!$same) { $changes[$field] = $value; }
            }
            if ($changes !== []) {
                $assignments = array_map(static fn(string $field): string => '`' . $field . '` = :' . $field, array_keys($changes));
                $update = $pdo->prepare('UPDATE residents SET ' . implode(', ', $assignments) . ' WHERE id = :id LIMIT 1');
                $update->execute($changes + ['id' => $residentId]);
                $history = $pdo->prepare(
                    "INSERT INTO resident_field_history
                        (resident_id, user_id, field_name, previous_value, proposed_value, applied,
                         status, source, approval_method, admin_id, decided_by, decided_at, decision_reason)
                     VALUES (:resident, :user, :field, :previous, :proposed, 1, 'applied', :source,
                             'manual', :admin, :decider, NOW(), :reason)"
                );
                $reason = $status ? trim($payload['reason']) : 'Administrative profile edit.';
                foreach ($changes as $field => $value) {
                    $history->execute([':resident' => $residentId, ':user' => $before['user_id'], ':field' => $field,
                        ':previous' => $before[$field], ':proposed' => $value,
                        ':source' => $status ? 'admin_status_change' : 'admin_profile_update',
                        ':admin' => $adminId, ':decider' => $adminId, ':reason' => $reason]);
                }
                VerificationService::auditLogStrict($pdo, $status ? 'resident_masterlist_status_changed' : 'resident_profile_updated',
                    $adminId, $before['user_id'] === null ? null : (int) $before['user_id'],
                    ['resident_id' => $residentId, 'fields' => array_keys($changes), 'reason' => $reason]);
            }
            $select->execute([':id' => $residentId]);
            $after = $select->fetch(PDO::FETCH_ASSOC);
            if ($ownsTransaction) { if (!$pdo->commit()) throw new RuntimeException('Resident commit could not be confirmed.'); }
            elseif ($pdo->exec('RELEASE SAVEPOINT oc05_resident_update')===false) throw new RuntimeException('Resident savepoint release unconfirmed.');
            return $after;
        } catch (Throwable $e) {
            try {
                if ($pdo->inTransaction()) {
                    if ($ownsTransaction) {
                        if (!$pdo->rollBack()) throw new RuntimeException('Resident rollback unconfirmed.');
                    } else {
                        try {
                            if ($pdo->exec('ROLLBACK TO SAVEPOINT oc05_resident_update')===false
                                || $pdo->exec('RELEASE SAVEPOINT oc05_resident_update')===false) throw new RuntimeException('Resident savepoint rollback unconfirmed.');
                        } catch (Throwable $cleanup) {
                            // A failed savepoint cleanup cannot leave partial
                            // work available for an outer caller to commit.
                            if (!$pdo->rollBack()) throw new RuntimeException('Resident rollback unconfirmed.');
                        }
                    }
                }
            } catch (Throwable $cleanup) {
                error_log('[resident update] Rollback confirmation unavailable.');
                throw new RuntimeException('Resident rollback could not be confirmed.');
            }
            throw $e;
        }
    }
}
