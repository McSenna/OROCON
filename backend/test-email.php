<?php
declare(strict_types=1);
require_once __DIR__ . '/helpers/NotificationScript.php';
if (!NotificationScript::enter(__FILE__)) { return; }
$recipient = getenv('OROCONNECT_NOTIFICATION_TEST_EMAIL');
if (!is_string($recipient) || !filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Explicit valid test email recipient required.\n"); exit(1);
}
require_once __DIR__ . '/services/MailService.php';
$ok = MailService::sendWelcomeEmail($recipient, 'OroConnect CLI Test');
echo $ok ? "Test email accepted.\n" : "Test email failed.\n";
exit($ok ? 0 : 1);