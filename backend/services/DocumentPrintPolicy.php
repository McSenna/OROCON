<?php
declare(strict_types=1);

/** Optional print fields may be handwritten; never infer an unknown age. */
final class DocumentPrintPolicy
{
    public static function ownershipConsistent(array $row): bool
    {
        if (!array_key_exists('request_user_id', $row) || !array_key_exists('resident_user_id', $row)) return false;
        // Walk-in requests need no account; an online owner must hold this link.
        return $row['request_user_id'] === null || ((int) $row['request_user_id'] > 0
            && (int) $row['request_user_id'] === (int) $row['resident_user_id']);
    }

    public static function issueDate(?DateTimeImmutable $instant = null): DateTimeImmutable
    {
        $zone = new DateTimeZone('Asia/Manila');
        return ($instant ?? new DateTimeImmutable('now', $zone))->setTimezone($zone)->setTime(0, 0);
    }

    public static function ageOn(?string $value, DateTimeImmutable $issueDate): string
    {
        $value = trim($value ?? '');
        if ($value === '') return '';
        $birthdate = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $issueDate->getTimezone());
        if (!$birthdate || $birthdate->format('Y-m-d') !== $value || $birthdate > $issueDate) {
            throw new InvalidArgumentException('Resident birthdate is invalid for age calculation.');
        }
        return (string) $birthdate->diff($issueDate)->y;
    }
}
