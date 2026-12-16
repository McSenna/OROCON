<?php
declare(strict_types=1);
require_once __DIR__ . '/helpers/NotificationScript.php';
if (!NotificationScript::enter(__FILE__)) { return; }
$recipient = getenv('OROCONNECT_NOTIFICATION_TEST_PHONE');
if (!is_string($recipient) || !preg_match('/\A\+?[0-9]{10,15}\z/', $recipient)) {
    fwrite(STDERR, "Explicit valid test phone recipient required.\n"); exit(1);
}
require_once __DIR__ . '/services/SMSService.php';
$ok = SMSService::send($recipient, 'OroConnect CLI SMS test.');
echo $ok ? "Test SMS accepted.\n" : "Test SMS failed.\n";
exit($ok ? 0 : 1);