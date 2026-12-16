<?php

declare(strict_types=1);

final class RegistrationSubmissionService
{
    /**
     * Persist a single applicant snapshot for the account and its registration review.
     * The caller owns the transaction containing account and verification creation.
     *
     * @param array<string, mixed> $data
     */
    public static function create(PDO $pdo, int $userId, int $verificationLogId, array $data): int
    {
        if ($userId < 1 || $verificationLogId < 1) {
            throw new InvalidArgumentException('A user and verification log are required.');
        }

        $ownerStmt = $pdo->prepare(
            'SELECT user_id FROM face_verification_logs WHERE id = :id LIMIT 1 FOR UPDATE'
        );
        $ownerStmt->execute([':id' => $verificationLogId]);
        if ((int) $ownerStmt->fetchColumn() !== $userId) {
            throw new RuntimeException('The verification log does not belong to this registration account.');
        }

        $stmt = $pdo->prepare(
            'INSERT INTO registration_submissions
                (user_id, verification_log_id, submitted_name, first_name, middle_name,
                 last_name, suffix, email, phone_number, birthdate, place_of_birth,
                 gender, house_no, address, purok, submitted_id_number)
             VALUES
                (:user_id, :verification_log_id, :submitted_name, :first_name, :middle_name,
                 :last_name, :suffix, :email, :phone_number, :birthdate, :place_of_birth,
                 :gender, :house_no, :address, :purok, :submitted_id_number)'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':verification_log_id' => $verificationLogId,
            ':submitted_name' => trim((string) ($data['submitted_name'] ?? '')),
            ':first_name' => $data['first_name'] ?? null,
            ':middle_name' => $data['middle_name'] ?? null,
            ':last_name' => $data['last_name'] ?? null,
            ':suffix' => $data['suffix'] ?? null,
            ':email' => trim((string) ($data['email'] ?? '')),
            ':phone_number' => trim((string) ($data['phone_number'] ?? '')),
            ':birthdate' => self::nullableText($data['birthdate'] ?? null),
            ':place_of_birth' => self::nullableText($data['place_of_birth'] ?? null),
            ':gender' => self::nullableText($data['gender'] ?? null),
            ':house_no' => self::nullableText($data['house_no'] ?? null),
            ':address' => self::nullableText($data['address'] ?? null),
            ':purok' => self::nullableText($data['purok'] ?? null),
            ':submitted_id_number' => self::nullableText($data['id_number'] ?? null),
        ]);

        return (int) $pdo->lastInsertId();
    }

    /** @return array<string, mixed>|null */
    public static function getForVerificationLog(PDO $pdo, int $verificationLogId): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT submitted_name, first_name, middle_name, last_name, suffix,
                    email, phone_number, birthdate, place_of_birth, gender,
                    house_no, address, purok, submitted_id_number, created_at
             FROM registration_submissions
             WHERE verification_log_id = :verification_log_id
             LIMIT 1'
        );
        $stmt->execute([':verification_log_id' => $verificationLogId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    private static function nullableText(mixed $value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}
