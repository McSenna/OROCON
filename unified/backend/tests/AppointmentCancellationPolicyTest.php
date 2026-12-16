<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/../services/AppointmentWorkflowService.php';

$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};
$fails = static function (array $row, string $now, int $status) use ($check): void {
    try {
        AppointmentWorkflowService::assertCancellationEligible(
            $row,
            new DateTimeImmutable($now, new DateTimeZone('Asia/Manila'))
        );
        $check(false, 'ineligible cancellation rejected');
    } catch (AppointmentWorkflowException $error) {
        $check($error->httpStatus === $status, 'ineligible cancellation uses expected status');
    }
};
$futurePending = ['status' => 'pending', 'appointment_date' => '2090-04-08', 'start_time' => '10:30:00'];
$futureApproved = ['status' => 'approved', 'appointment_date' => '2090-04-08', 'start_time' => '10:30:00'];
foreach ([$futurePending, $futureApproved] as $row) {
    AppointmentWorkflowService::assertCancellationEligible($row, new DateTimeImmutable('2090-04-08 10:29:59', new DateTimeZone('Asia/Manila')));
    ++$checks;
}
$fails(['status' => 'completed', 'appointment_date' => '2090-04-08', 'start_time' => '10:30:00'], '2090-04-08 10:00:00', 409);
$fails(['status' => 'cancelled', 'appointment_date' => '2090-04-08', 'start_time' => '10:30:00'], '2090-04-08 10:00:00', 409);
$fails($futurePending, '2090-04-08 10:30:00', 409);
$fails($futurePending, '2090-04-08 10:30:01', 409);
$fails(['status' => 'approved', 'appointment_date' => '2090-04-07', 'start_time' => '23:59:59'], '2090-04-08 00:00:00', 409);
$utcNow = new DateTimeImmutable('2090-04-08 02:29:59', new DateTimeZone('UTC'));
AppointmentWorkflowService::assertCancellationEligible($futureApproved, $utcNow);
 ++$checks;
$fails(['status' => 'pending', 'appointment_date' => 'invalid', 'start_time' => '10:30:00'], '2090-04-08 10:00:00', 422);
$fails(['status' => 'pending', 'appointment_date' => '2090-04-08', 'start_time' => '25:00:00'], '2090-04-08 10:00:00', 422);

$routes = require __DIR__ . '/../routes/api.php';
$check(($routes['POST']['appointment/cancel'] ?? null) === ['AppointmentController', 'cancelAppointment'], 'dedicated POST cancellation route exists');
$check(!isset($routes['POST']['appointment/update-status']) || $routes['POST']['appointment/update-status'] === ['AppointmentController', 'updateStatus'], 'administrator status route remains separate');
$dispatcher = file_get_contents(__DIR__ . '/../index.php');
$check(is_string($dispatcher) && preg_match('/in_array\(\$method,\[\x27POST\x27,\x27PUT\x27,\x27PATCH\x27,\x27DELETE\x27\],true\)\) oroconnect_csrf_require\(\);/', $dispatcher) === 1, 'global API dispatcher requires CSRF for POST mutations');
$controller = file_get_contents(__DIR__ . '/../controllers/AppointmentController.php');
$check(is_string($controller) && str_contains($controller, 'self::method(\'POST\'); $actor=oroconnect_require_session_user_id();'), 'dedicated endpoint requires POST and session actor');

echo "$checks appointment cancellation policy checks passed.\n";
