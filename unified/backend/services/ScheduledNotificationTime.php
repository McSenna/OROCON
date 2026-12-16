<?php
declare(strict_types=1);

/** The existing datetime-local form represents the barangay's Manila calendar. */
final class ScheduledNotificationTime
{
    public const TIMEZONE = 'Asia/Manila';

    public static function parse(string $input, ?DateTimeImmutable $now = null): DateTimeImmutable
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D', $input)) {
            throw new InvalidArgumentException('Use a complete Manila date and time.');
        }
        $zone = new DateTimeZone(self::TIMEZONE);
        $value = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $input, $zone);
        $errors = DateTimeImmutable::getLastErrors();
        if (!$value || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $value->format('Y-m-d\TH:i') !== $input) {
            throw new InvalidArgumentException('Invalid Manila date or time.');
        }
        if ($value <= ($now ?? new DateTimeImmutable('now', $zone))) {
            throw new InvalidArgumentException('Scheduled time must be in the future.');
        }
        return $value;
    }
}
