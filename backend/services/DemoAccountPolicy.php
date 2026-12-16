<?php
declare(strict_types=1);

/** Reserved, non-deliverable namespace. Demo identities never authenticate or recover. */
final class DemoAccountPolicy
{
    public const DISABLED_PASSWORD = '!oroconnect-synthetic-demo-no-password-v1!';
    public const ID_TYPES = ['national_id', 'drivers_license', 'postal_id'];

    public static function reserved(mixed $email): bool
    {
        return is_string($email) && str_ends_with(strtolower(trim($email)), '@demo.invalid');
    }

    public static function batch(string $batch): string
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/D', $batch)) throw new InvalidArgumentException('Invalid demo batch identity.');
        return $batch;
    }

    public static function email(string $batch, int $resident): string
    {
        self::batch($batch);
        if ($resident < 1) throw new InvalidArgumentException('Invalid resident identity.');
        return 'oc-demo.'.$batch.'.'.$resident.'@demo.invalid';
    }

    public static function fingerprint(array $resident): string
    {
        unset($resident['user_id']);
        ksort($resident);
        return hash('sha256', json_encode($resident, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }
}
