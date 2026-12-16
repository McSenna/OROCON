<?php

declare(strict_types=1);

require_once __DIR__ . '/NotificationLogService.php';

class SMSService
{
    private static function formatPHNumber(string $phone): string
    {
        $phone = trim($phone);

        if (str_starts_with($phone, '09')) {
            return '+63' . substr($phone, 1);
        }

        if (str_starts_with($phone, '63')) {
            return '+' . $phone;
        }

        if (!str_starts_with($phone, '+')) {
            return '+' . $phone;
        }

        return $phone;
    }

    private static function smsPreview(string $message): string
    {
        return mb_substr(trim($message), 0, 500);
    }

    private static function truncateProvider(?string $text, int $max = 2000): ?string
    {
        if ($text === null || $text === '') {
            return null;
        }

        return mb_substr($text, 0, $max);
    }

    /**
     * @param array<string, mixed>|null $payloadJson
     */
    private static function audit(
        ?int $userId,
        string $recipient,
        string $messageSummary,
        string $status,
        ?string $providerResponse,
        ?int $retryOfId,
        ?array $payloadJson,
        ?string $templateType,
        int $retryCount,
        int $maxRetries
    ): void {
        NotificationLogService::log(
            $userId,
            'sms',
            $recipient,
            $messageSummary,
            $status,
            $providerResponse,
            $payloadJson,
            $templateType,
            $retryCount,
            $maxRetries,
            $retryOfId
        );
    }

    /**
     * @return array{api_key?: mixed, device_id?: mixed}
     */
    private static function config(): array
    {
        if(defined('OROCONNECT_UNIFIED_ACTIVE')&&OROCONNECT_UNIFIED_ACTIVE===true
            &&CoreReleasePolicy::active(UnifiedDevelopment::configuration()))return [];
        try {
            /** @var array{api_key?: mixed, device_id?: mixed} $config */
            $config = require __DIR__ . '/../config/sms.php';
            return is_array($config) ? $config : [];
        } catch (\Throwable $e) {
            error_log('SMSService configuration unavailable.');
            return [];
        }
    }

    /**
     * @param array<string, mixed>|null $payloadJson Structured payload (full body in payload_json for retries)
     */
    public static function send(
        string $phone,
        string $message,
        ?int $userId = null,
        ?int $retryOfId = null,
        ?array $payloadJson = null,
        ?string $templateType = null,
        int $retryCount = 0,
        int $maxRetries = 3
    ): bool {
        return self::sendAuthorized($phone,$message,$userId,$retryOfId,$payloadJson,$templateType,$retryCount,$maxRetries,false);
    }

    /** Narrow, disabled-by-default admission for the existing TextBee transport.
     * No client may pass an authorization Boolean to the transport. */
    public static function documentPickupSender():?Closure
    {
        if(!defined('OROCONNECT_UNIFIED_ACTIVE')||OROCONNECT_UNIFIED_ACTIVE!==true)return null;
        require_once __DIR__.'/../config/UnifiedDevelopment.php';$c=UnifiedDevelopment::configuration();$p=$c['document_sms']??null;
        if(!in_array($c['environment']??null,['genuine-development','official-release'],true)||!is_array($p)
            ||($p['approved']??null)!==true||($p['provider']??null)!=='textbee'||($p['contract']??null)!=='document-pickup-sms.v1'
            ||!is_string($p['approval_reference']??null)||!preg_match('/^[A-Za-z0-9._:\/-]{1,120}$/D',$p['approval_reference'])
            ||!is_string($p['approval_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$p['approval_sha256'])
            ||!is_int($p['expires_at']??null)||$p['expires_at']<=time()||getenv('OROCONNECT_DOCUMENT_SMS_APPROVED')!=='1')return null;
        require_once __DIR__.'/TextBeeServerTransport.php';
        return TextBeeServerTransport::sender('document_pickup');
    }
    /** Existing TextBee transport, separately authorized appointment scope; disabled by default. */
    public static function appointmentSender():?Closure
    {
        if(!defined('OROCONNECT_UNIFIED_ACTIVE')||OROCONNECT_UNIFIED_ACTIVE!==true)return null;
        require_once __DIR__.'/../config/UnifiedDevelopment.php';$c=UnifiedDevelopment::configuration();$p=$c['appointment_sms']??null;
        if(!in_array($c['environment']??null,['genuine-development','official-release'],true)||!is_array($p)
            ||($p['approved']??null)!==true||($p['provider']??null)!=='textbee'||($p['contract']??null)!=='appointment-sms.v1'
            ||!is_string($p['approval_reference']??null)||!preg_match('/^[A-Za-z0-9._:\/-]{1,120}$/D',$p['approval_reference'])
            ||!is_string($p['approval_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$p['approval_sha256'])
            ||!is_int($p['expires_at']??null)||$p['expires_at']<=time()||getenv('OROCONNECT_APPOINTMENT_SMS_APPROVED')!=='1')return null;
        require_once __DIR__.'/TextBeeServerTransport.php';
        return TextBeeServerTransport::sender('appointment');
    }
    /** Existing TextBee only; complaint messages contain no allegation/category/evidence. */
    public static function complaintSender():?Closure
    {
        if(!defined('OROCONNECT_UNIFIED_ACTIVE')||OROCONNECT_UNIFIED_ACTIVE!==true)return null;
        require_once __DIR__.'/../config/UnifiedDevelopment.php';$c=UnifiedDevelopment::configuration();$p=$c['complaint_sms']??null;
        if(!in_array($c['environment']??null,['genuine-development','official-release'],true)||!is_array($p)
            ||($p['approved']??null)!==true||($p['provider']??null)!=='textbee'||($p['contract']??null)!=='complaint-sms.v1'
            ||!is_string($p['approval_reference']??null)||!preg_match('/^[A-Za-z0-9._:\/-]{1,120}$/D',$p['approval_reference'])
            ||!is_string($p['approval_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$p['approval_sha256'])
            ||!is_int($p['expires_at']??null)||$p['expires_at']<=time()||getenv('OROCONNECT_COMPLAINT_SMS_APPROVED')!=='1')return null;
        require_once __DIR__.'/TextBeeServerTransport.php';
        return TextBeeServerTransport::sender('complaint_update');
    }
    private static function sendAuthorized(string $phone,string $message,?int $userId,?int $retryOfId,?array $payloadJson,?string $templateType,int $retryCount,int $maxRetries,bool $pickupApproved):bool
    {
        if (defined('OROCONNECT_UNIFIED_ACTIVE') && OROCONNECT_UNIFIED_ACTIVE===true && !$pickupApproved) return false;
        $linuxProfile=getenv('OROCONNECT_LINUX_ACCEPTANCE_PROFILE');
        if (($linuxProfile!==false && $linuxProfile!=='') || defined('OROCONNECT_LINUX_ACCEPTANCE_ACTIVE')) {
            require_once __DIR__.'/../staging/LinuxAcceptanceBootstrap.php';
            return LinuxAcceptanceBootstrap::sms($phone,$message);
        }
        if ((defined('OROCONNECT_STAGING_ACTIVE') && OROCONNECT_STAGING_ACTIVE === true)
            || getenv('OROCONNECT_STAGING_PROFILE') === 'staging-v1') {
            require_once __DIR__ . '/../staging/StagingNotificationAdapters.php';
            return StagingNotificationAdapters::sms($phone, $message);
        }
        $preview = '';
        $phoneInput = $phone;

        $structPayload = $payloadJson ?? [
            'body'      => $message,
            'metadata'  => [
                'channel'  => 'sms',
                'provider' => 'textbee',
            ],
            'variables' => [],
        ];

        try {
            $phone = trim($phone);
            $message = trim($message);
            $preview = self::smsPreview($message);

            if ($phone === '' || $message === '') {
                self::audit(
                    $userId,
                    $phone !== '' ? self::formatPHNumber($phone) : '(empty)',
                    $preview,
                    'failed',
                    self::truncateProvider('Validation failed: empty phone or message.'),
                    $retryOfId,
                    $structPayload,
                    $templateType,
                    $retryCount,
                    $maxRetries
                );

                return false;
            }

            $phone = self::formatPHNumber(preg_replace('/[\s().-]+/', '', $phone) ?? $phone);
            if (!preg_match('/^\+[1-9][0-9]{7,14}$/D', $phone)) {
                self::audit($userId, '(invalid)', $preview, 'failed', 'Validation failed: invalid phone format.',
                    $retryOfId, $structPayload, $templateType, $retryCount, $maxRetries);
                return false;
            }

            $config = self::config();
            $apiKey = isset($config['api_key']) ? (string) $config['api_key'] : '';
            $deviceId = isset($config['device_id']) ? (string) $config['device_id'] : '';

            if ($apiKey === '' || $deviceId === '') {
                error_log('SMSService missing api_key or device_id.');
                self::audit(
                    $userId,
                    $phone,
                    $preview,
                    'failed',
                    self::truncateProvider('SMS gateway not configured (missing api_key or device_id).'),
                    $retryOfId,
                    $structPayload,
                    $templateType,
                    $retryCount,
                    $maxRetries
                );

                return false;
            }

            $url = 'https://api.textbee.dev/api/v1/gateway/devices/' . rawurlencode($deviceId) . '/send-sms';

            $apiPayload = [
                'recipients' => [$phone],
                'message'    => $message,
            ];

            $json = json_encode($apiPayload);
            if ($json === false) {
                error_log('SMSService json_encode failed: ' . json_last_error_msg());
                self::audit(
                    $userId,
                    $phone,
                    $preview,
                    'failed',
                    self::truncateProvider('json_encode failed: ' . json_last_error_msg()),
                    $retryOfId,
                    $structPayload,
                    $templateType,
                    $retryCount,
                    $maxRetries
                );

                return false;
            }

            $ch = curl_init();
            if ($ch === false) {
                error_log('SMSService curl_init failed.');
                self::audit(
                    $userId,
                    $phone,
                    $preview,
                    'failed',
                    self::truncateProvider('curl_init failed.'),
                    $retryOfId,
                    $structPayload,
                    $templateType,
                    $retryCount,
                    $maxRetries
                );

                return false;
            }

            curl_setopt_array($ch, [
                CURLOPT_URL            => $url,
                CURLOPT_POST           => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 12,
                CURLOPT_CONNECTTIMEOUT => 6,
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/json',
                    'x-api-key: ' . $apiKey,
                ],
                CURLOPT_POSTFIELDS     => $json,
            ]);

            $responseBody = curl_exec($ch);
            if ($responseBody === false) {
                curl_close($ch);
                error_log('SMSService transport failed.');
                self::audit(
                    $userId,
                    $phone,
                    $preview,
                    'failed',
                    'SMS transport failed.',
                    $retryOfId,
                    $structPayload,
                    $templateType,
                    $retryCount,
                    $maxRetries
                );

                return false;
            }

            $httpStatus = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($httpStatus < 200 || $httpStatus >= 300) {
                error_log('SMSService HTTP request failed.');
                self::audit(
                    $userId,
                    $phone,
                    $preview,
                    'failed',
                    'SMS gateway HTTP ' . $httpStatus . '.',
                    $retryOfId,
                    $structPayload,
                    $templateType,
                    $retryCount,
                    $maxRetries
                );

                return false;
            }

            $decoded = is_string($responseBody) ? json_decode($responseBody, true) : null;
            $result = is_array($decoded) && is_array($decoded['data'] ?? null) ? $decoded['data'] : $decoded;
            // TextBee's success flag proves queue acceptance, never handset delivery.
            // Empty/HTML/invalid JSON or an explicit negative response is unconfirmed.
            $accepted = is_array($decoded) && is_array($result)
                && ($result['success'] ?? null) === true
                && (!array_key_exists('success', $decoded) || $decoded['success'] === true)
                && empty($decoded['error']) && empty($decoded['errors'])
                && empty($result['error']) && empty($result['errors']);
            if (!$accepted) {
                self::audit($userId, $phone, $preview, 'failed',
                    'SMS gateway acceptance unconfirmed. Check provider history before retrying.',
                    $retryOfId, $structPayload, $templateType, $retryCount, $maxRetries);
                return false;
            }

            self::audit(
                $userId,
                $phone,
                $preview,
                'success',
                'SMS gateway accepted request.',
                $retryOfId,
                $structPayload,
                $templateType,
                $retryCount,
                $maxRetries
            );

            return true;
        } catch (\Throwable $e) {
            error_log('SMSService delivery failed.');
            $p = trim((string) $phoneInput);
            $recipient = $p !== '' ? self::formatPHNumber($p) : '(empty)';
            self::audit(
                $userId,
                $recipient,
                $preview,
                'failed',
                'SMS delivery failed.',
                $retryOfId,
                $structPayload,
                $templateType,
                $retryCount,
                $maxRetries
            );

            return false;
        }
    }

    public static function sendVerificationApprovedSms(string $phone, string $name, ?int $userId = null): bool
    {
        $body = 'Your identity verification has been approved. You may now access resident services in OroConnect.';
        $payload = [
            'body'      => $body,
            'metadata'  => ['channel' => 'sms', 'provider' => 'textbee'],
            'variables' => ['name' => $name],
        ];

        return self::send($phone, $body, $userId, null, $payload, 'verification_approved', 0, 3);
    }

    public static function sendVerificationRejectedSms(string $phone, string $name, ?int $userId = null): bool
    {
        $body = 'Your identity verification requires additional review. Please upload clearer information and try again.';
        $payload = [
            'body'      => $body,
            'metadata'  => ['channel' => 'sms', 'provider' => 'textbee'],
            'variables' => ['name' => $name],
        ];

        return self::send($phone, $body, $userId, null, $payload, 'verification_rejected', 0, 3);
    }
}
