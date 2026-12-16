<?php
declare(strict_types=1);

/** No application/notification bootstrap until direct, explicit CLI authorization. */
final class NotificationScript
{
    public static function enter(string $file, bool $databaseWrites = false): bool
    {
        if (PHP_SAPI !== 'cli') {
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
            header('Cache-Control: no-store');
            exit('Forbidden.');
        }
        if (realpath((string)($_SERVER['SCRIPT_FILENAME']??'')) !== realpath($file)) { return false; }
        $args = array_slice($_SERVER['argv']??[],1);
        if ($args === ['--help']) {
            echo "CLI only. Explicit OROCONNECT_NOTIFICATION_ALLOW_DELIVERY=1 and --deliver required.\n"
                . "--check-safety validates authorization without bootstrap or delivery.\n"
                . "Test entries require an explicit OROCONNECT_NOTIFICATION_TEST_EMAIL or _PHONE recipient.\n"
                . "Worker requires the dedicated synthetic database and maintenance write opt-in.\n";
            exit(0);
        }
        if (getenv('OROCONNECT_NOTIFICATION_ALLOW_DELIVERY') !== '1'
            || ($args !== ['--deliver'] && $args !== ['--check-safety'])) {
            fwrite(STDERR,"Notification CLI authorization required; use --help.\n"); exit(1);
        }
        if ($databaseWrites) {
            require_once __DIR__ . '/MaintenanceScript.php';
            try {
                MaintenanceScript::target(MaintenanceScript::environment());
                if (getenv('OROCONNECT_MAINTENANCE_ALLOW_WRITES') !== '1') { throw new RuntimeException(); }
            } catch (Throwable $e) {
                fwrite(STDERR,"Notification worker synthetic database/write authorization refused.\n"); exit(1);
            }
        }
        if ($args === ['--check-safety']) {
            echo "CLI authorization accepted; no bootstrap, connection or delivery performed.\n"; exit(0);
        }
        return true;
    }
}
