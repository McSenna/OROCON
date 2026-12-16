<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/NotificationLogService.php';
require_once __DIR__ . '/DemoAccountPolicy.php';

use PHPMailer\PHPMailer\PHPMailer;

class MailService
{
    /**
     * @return array<string, mixed>
     */
    private static function config(): array
    {
        /** @var array<string, mixed> $config */
        $config = require __DIR__ . '/../config/mail.php';
        return $config;
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }

    private static function buildEmailSummary(string $subject, string $bodyHtml): string
    {
        $plain = strip_tags($bodyHtml);
        $plain = preg_replace('/\s+/u', ' ', trim($plain)) ?? '';
        $snippet = mb_substr($plain, 0, 400);

        return mb_substr($subject . ' | ' . $snippet, 0, 65000);
    }

    private static function wrapTemplate(string $title, string $messageHtml): string
    {
        $safeTitle = self::escape($title);

        return '<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1.0">
  <title>' . $safeTitle . '</title>
</head>
<body style="margin:0;padding:0;background-color:#0A1628;font-family:Arial,Helvetica,sans-serif;">
  <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="background-color:#0A1628;padding:24px 12px;">
    <tr>
      <td align="center">
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="max-width:620px;background-color:#0F2040;border-radius:14px;overflow:hidden;">
          <tr>
            <td style="padding:24px 24px 10px 24px;text-align:center;">
              <h1 style="margin:0;color:#C8922A;font-size:24px;line-height:1.3;">' . $safeTitle . '</h1>
            </td>
          </tr>
          <tr>
            <td style="padding:12px 24px 24px 24px;color:#E8ECF3;font-size:15px;line-height:1.7;">
              ' . $messageHtml . '
            </td>
          </tr>
          <tr>
            <td style="padding:16px 24px;background-color:#0A1628;color:#B8C2D6;font-size:12px;text-align:center;">
              OroConnect Barangay Digital Services
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>';
    }

    /**
     * @param array<string, mixed>|null $payloadJson Structured payload for audit + retries
     */
    public static function send(
        string $to,
        string $subject,
        string $body,
        ?int $userId = null,
        ?int $retryOfId = null,
        ?array $payloadJson = null,
        ?string $templateType = null,
        int $retryCount = 0,
        int $maxRetries = 3,
        ?string $auditSummary = null
    ): bool {
        if (defined('OROCONNECT_UNIFIED_ACTIVE') && OROCONNECT_UNIFIED_ACTIVE===true) {
            try {
                if(!CoreReleasePolicy::emailAllowed(UnifiedDevelopment::configuration()))return false;
            } catch (\Throwable) { return false; }
        }
        if (DemoAccountPolicy::reserved($to)) return false;
        $to = trim($to);
        $subject = trim($subject);
        $linuxProfile=getenv('OROCONNECT_LINUX_ACCEPTANCE_PROFILE');
        if (($linuxProfile!==false && $linuxProfile!=='') || defined('OROCONNECT_LINUX_ACCEPTANCE_ACTIVE')) {
            require_once __DIR__.'/../staging/LinuxAcceptanceBootstrap.php';
            return LinuxAcceptanceBootstrap::email($to,$subject,$body);
        }
        if ((defined('OROCONNECT_STAGING_ACTIVE') && OROCONNECT_STAGING_ACTIVE === true)
            || getenv('OROCONNECT_STAGING_PROFILE') === 'staging-v1') {
            require_once __DIR__ . '/../staging/StagingNotificationAdapters.php';
            return StagingNotificationAdapters::email($to, $subject, $body);
        }
        $summary = $auditSummary !== null ? mb_substr($auditSummary, 0, 65000) : self::buildEmailSummary($subject, $body);

        $payloadForLog = $payloadJson ?? [
            'subject'   => $subject,
            'body_html' => $body,
            'metadata'  => [
                'channel'  => 'email',
                'provider' => 'smtp',
            ],
            'variables' => [],
        ];

        if ($to === '' || $subject === '') {
            NotificationLogService::log(
                $userId,
                'email',
                $to !== '' ? $to : '(empty)',
                $summary,
                'failed',
                'Missing recipient or subject.',
                $payloadForLog,
                $templateType,
                $retryCount,
                $maxRetries,
                $retryOfId
            );

            return false;
        }

        $mail = null;
        try {
            $config = self::config();
            $mail = new PHPMailer(true);

            $mail->isSMTP();
            $mail->Host = (string) $config['host'];
            $mail->SMTPAuth = true;
            $mail->Username = (string) $config['username'];
            $mail->Password = (string) $config['password'];
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port = (int) $config['port'];
            $mail->SMTPDebug = 0;
            $mail->Timeout = 10;
            $mail->getSMTPInstance()->Timelimit = 10;
            $mail->SMTPOptions = ['ssl'=>['verify_peer'=>true,'verify_peer_name'=>true,'allow_self_signed'=>false]];

            $mail->setFrom((string) $config['from_email'], (string) $config['from_name']);
            $mail->addAddress($to);
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $body;

            $mail->send();
            NotificationLogService::log(
                $userId,
                'email',
                $to,
                $summary,
                'success',
                null,
                $payloadForLog,
                $templateType,
                $retryCount,
                $maxRetries,
                $retryOfId
            );

            return true;
        } catch (\Throwable $e) {
            // Transport/provider exceptions may echo authentication material or
            // message bodies. Persist only an application-owned diagnostic.
            $err = 'Email delivery failed; verify configuration and transport availability.';
            error_log($err);
            NotificationLogService::log(
                $userId,
                'email',
                $to,
                $summary,
                'failed',
                mb_substr($err, 0, 65535),
                $payloadForLog,
                $templateType,
                $retryCount,
                $maxRetries,
                $retryOfId
            );

            return false;
        }
    }

    /**
     * Fallback retry when payload_json is missing (legacy rows).
     */
    public static function sendRetryFromStoredSummary(
        string $to,
        string $storedMessage,
        ?int $userId,
        int $retryOfId,
        int $retryCount,
        int $maxRetries
    ): bool {
        $storedMessage = trim($storedMessage);
        $sep = ' | ';
        $pos = strpos($storedMessage, $sep);
        if ($pos !== false) {
            $subject = trim(substr($storedMessage, 0, $pos));
            $plain = trim(substr($storedMessage, $pos + strlen($sep)));
        } else {
            $subject = 'OroConnect notification (retry)';
            $plain = $storedMessage;
        }

        if ($subject === '') {
            $subject = 'OroConnect notification (retry)';
        }

        $safePlain = nl2br(htmlspecialchars($plain, ENT_QUOTES, 'UTF-8'));
        $inner =
            '<p style="margin:0;">This is an automated retry of a previous failed delivery.</p>' .
            '<p style="margin:12px 0 0 0;">' . $safePlain . '</p>';
        $body = self::wrapTemplate('Message redelivery', $inner);

        $payload = [
            'subject'   => $subject,
            'body_html' => $body,
            'metadata'  => [
                'channel'  => 'email',
                'provider' => 'smtp',
                'legacy'   => true,
            ],
            'variables' => [],
        ];

        return self::send(
            $to,
            $subject,
            $body,
            $userId,
            $retryOfId,
            $payload,
            'legacy_summary_retry',
            $retryCount,
            $maxRetries
        );
    }

    public static function sendWelcomeEmail(string $to, string $name, ?int $userId = null): bool
    {
        $safeName = self::escape($name);
        $subject = 'Welcome to OroConnect';
        $body = self::wrapTemplate(
            'Welcome to OroConnect',
            '<p style="margin:0 0 12px 0;">Hi <strong>' . $safeName . '</strong>,</p>
             <p style="margin:0 0 12px 0;">Your registration has been completed successfully.</p>
             <p style="margin:0;">Thank you for using OroConnect. We are glad to serve you.</p>'
        );

        $payload = [
            'subject'   => $subject,
            'body_html' => $body,
            'metadata'  => [
                'channel'  => 'email',
                'provider' => 'smtp',
            ],
            'variables' => [
                'name' => $name,
            ],
        ];

        return self::send($to, $subject, $body, $userId, null, $payload, 'welcome_email', 0, 3);
    }

    public static function sendAdminLoginOtp(string $to, string $otp): bool
    {
        $subject = 'OroConnect Admin Login Verification';
        $safeOtp = self::escape($otp);
        $body = self::wrapTemplate(
            'Admin Login Verification',
            '<p style="margin:0 0 12px 0;">Your OroConnect administrator verification code is:</p>' .
            '<p style="margin:0 0 12px 0;font-size:28px;letter-spacing:6px;font-weight:700;color:#C8922A;">' . $safeOtp . '</p>' .
            '<p style="margin:0 0 12px 0;">This code expires in 5 minutes.</p>' .
            '<p style="margin:0;">If you did not attempt to sign in, you can ignore this message.</p>'
        );

        return self::send(
            $to,
            $subject,
            $body,
            null,
            null,
            [
                'subject' => $subject,
                'body_html' => '[redacted admin OTP email body]',
                'metadata' => ['channel' => 'email', 'provider' => 'smtp'],
                'variables' => [],
            ],
            'admin_login_otp',
            0,
            0,
            'Admin login OTP email sent.'
        );
    }

    public static function sendRegistrationOtp(string $to, string $otp): bool
    {
        $subject = 'OroConnect Registration Verification Code';
        $safeOtp = self::escape($otp);
        $body = self::wrapTemplate(
            'Email Verification',
            '<p style="margin:0 0 12px 0;">Your OroConnect registration verification code is:</p>' .
            '<p style="margin:0 0 12px 0;font-size:28px;letter-spacing:6px;font-weight:700;color:#C8922A;">' . $safeOtp . '</p>' .
            '<p style="margin:0 0 12px 0;">This code expires in 10 minutes and can be used once.</p>' .
            '<p style="margin:0;">If you did not request this code, you can ignore this message.</p>'
        );

        return self::send(
            $to,
            $subject,
            $body,
            null,
            null,
            [
                'subject' => $subject,
                'body_html' => '[redacted registration OTP email body]',
                'metadata' => ['channel' => 'email', 'provider' => 'smtp'],
                'variables' => [],
            ],
            'registration_email_otp',
            0,
            0,
            'Registration email OTP sent.'
        );
    }

    /**
     * Password recovery mail. Unknown addresses receive the same generic
     * instructions without a code; the persisted notification summary never
     * contains OTP or reset credentials.
     */
    public static function passwordRecoveryEmail(?string $otp=null): array
    {
        $subject = 'OroConnect Password Recovery';
        $codeBlock = $otp === null
            ? '<p style="margin:0 0 12px 0;">If an OroConnect account matches this address and a recovery was requested, follow the instructions sent to that account.</p>'
            : '<p style="margin:0 0 12px 0;">Your password recovery code is:</p>' .
              '<p style="margin:0 0 12px 0;font-size:28px;letter-spacing:6px;font-weight:700;color:#C8922A;">' . self::escape($otp) . '</p>';
        $body = self::wrapTemplate(
            'Password Recovery',
            $codeBlock . '<p style="margin:0 0 12px 0;">This code expires in 10 minutes and can be used once.</p>' .
                '<p style="margin:0;">If you did not request this, you can ignore this message.</p>'
        );
        return [
            'subject' => $subject,
            'body' => $body,
            'payload' => [
                'subject' => $subject,
                'body_html' => '[redacted password recovery email body]',
                'metadata' => ['channel' => 'email', 'provider' => 'smtp'],
                'variables' => [],
            ],
            'audit_summary' => 'Password recovery email processed.',
        ];
    }

    public static function sendPasswordRecoveryOtp(string $to, ?string $otp): bool
    {
        $email=self::passwordRecoveryEmail($otp);
        return self::send(
            $to,
            $email['subject'],
            $email['body'],
            null,
            null,
            $email['payload'],
            'password_reset_otp',
            0,
            0,
            $email['audit_summary']
        );
    }

    public static function sendDocumentStatusEmail(
        string $to,
        string $name,
        string $documentType,
        string $status,
        ?int $userId = null
    ): bool {
        $safeName = self::escape($name);
        $statusMessages = [
            'ready_for_pickup' => 'Your ' . $documentType . ' is ready for pickup at the barangay office.',
            'released' => 'Your ' . $documentType . ' has been released.',
        ];
        $statusMessage = $statusMessages[$status] ?? 'Your ' . $documentType . ' request is now ' . str_replace('_', ' ', $status) . '.';
        $safeMessage = self::escape($statusMessage);

        $subject = 'Document Status Update - ' . $documentType;
        $body = self::wrapTemplate(
            'Document Status Update',
            '<p style="margin:0 0 12px 0;">Hello <strong>' . $safeName . '</strong>,</p>
             <p style="margin:0 0 12px 0;">' . $safeMessage . '</p>
             <p style="margin:0;">Please check your app for full details and next steps.</p>'
        );

        $payload = [
            'subject'   => $subject,
            'body_html' => $body,
            'metadata'  => [
                'channel'  => 'email',
                'provider' => 'smtp',
            ],
            'variables' => [
                'name'          => $name,
                'document_type' => $documentType,
                'status'        => $status,
            ],
        ];

        return self::send($to, $subject, $body, $userId, null, $payload, 'document_status', 0, 3);
    }

    public static function sendAppointmentConfirmationEmail(
        string $to,
        string $name,
        string $date,
        string $startTime,
        string $endTime,
        ?int $userId = null
    ): bool {
        $safeName = self::escape($name);
        $safeDate = self::escape($date);
        $safeStart = self::escape($startTime);
        $safeEnd = self::escape($endTime);

        $subject = 'Appointment Confirmation - OroConnect';
        $body = self::wrapTemplate(
            'Appointment Confirmed',
            '<p style="margin:0 0 12px 0;">Hi <strong>' . $safeName . '</strong>,</p>
             <p style="margin:0 0 12px 0;">Your appointment has been successfully booked.</p>
             <p style="margin:0 0 12px 0;"><strong>Date:</strong> ' . $safeDate . '<br><strong>Time:</strong> ' . $safeStart . ' - ' . $safeEnd . '</p>
             <p style="margin:0;">Please arrive a few minutes early and bring any required documents.</p>'
        );

        $payload = [
            'subject'   => $subject,
            'body_html' => $body,
            'metadata'  => [
                'channel'  => 'email',
                'provider' => 'smtp',
            ],
            'variables' => [
                'name'        => $name,
                'date'        => $date,
                'start_time'  => $startTime,
                'end_time'    => $endTime,
            ],
        ];

        return self::send($to, $subject, $body, $userId, null, $payload, 'appointment_confirmation', 0, 3);
    }

    public static function sendVerificationApprovedEmail(string $to, string $name, ?int $userId = null): bool
    {
        $safeName = self::escape($name);
        $subject = 'Identity Verification Approved — OroConnect';
        $body = self::wrapTemplate(
            'Verification Approved',
            '<p style="margin:0 0 12px 0;">Hi <strong>' . $safeName . '</strong>,</p>
             <p style="margin:0 0 12px 0;">Your identity verification has been approved.</p>
             <p style="margin:0;">You may now access resident services in OroConnect.</p>'
        );

        $payload = [
            'subject'   => $subject,
            'body_html' => $body,
            'metadata'  => ['channel' => 'email', 'provider' => 'smtp'],
            'variables' => ['name' => $name],
        ];

        return self::send($to, $subject, $body, $userId, null, $payload, 'verification_approved', 0, 3);
    }

    public static function sendVerificationRejectedEmail(string $to, string $name, ?int $userId = null): bool
    {
        $safeName = self::escape($name);
        $subject = 'Identity Verification — Additional Review Required';
        $body = self::wrapTemplate(
            'Verification Update',
            '<p style="margin:0 0 12px 0;">Hi <strong>' . $safeName . '</strong>,</p>
             <p style="margin:0 0 12px 0;">Your identity verification requires additional review.</p>
             <p style="margin:0;">Please upload clearer information and try again in the OroConnect app.</p>'
        );

        $payload = [
            'subject'   => $subject,
            'body_html' => $body,
            'metadata'  => ['channel' => 'email', 'provider' => 'smtp'],
            'variables' => ['name' => $name],
        ];

        return self::send($to, $subject, $body, $userId, null, $payload, 'verification_rejected', 0, 3);
    }
}
