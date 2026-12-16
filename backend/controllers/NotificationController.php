<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/admin.php';
require_once __DIR__ . '/../services/MailService.php';
require_once __DIR__ . '/../services/SMSService.php';
require_once __DIR__ . '/../services/NotificationRetryService.php';

class NotificationController
{
    /** Storage support is distinct from delivery; the legacy worker is retired. */
    private static function schedulingCapabilities(): array
    {
        return [
            'record_creation_supported' => true,
            'dispatch_available' => false,
            'edit_supported' => false,
            'cancel_supported' => false,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function decodePayloadColumn(mixed $raw): ?array
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        if (is_array($raw)) {
            return $raw;
        }

        $decoded = json_decode((string) $raw, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Collect all notification ids in the retry tree rooted at $rootId.
     *
     * @return list<int>
     */
    private static function collectChainIds(\PDO $pdo, int $rootId): array
    {
        $collected = [];
        $frontier = [$rootId];

        while ($frontier !== []) {
            $collected = array_merge($collected, $frontier);
            $placeholders = implode(',', array_fill(0, count($frontier), '?'));
            $stmt = $pdo->prepare(
                'SELECT id FROM notification_logs WHERE retry_of_id IN (' . $placeholders . ')'
            );
            $i = 1;
            foreach ($frontier as $id) {
                $stmt->bindValue($i, $id, \PDO::PARAM_INT);
                $i++;
            }
            $stmt->execute();
            /** @var list<string|int> $next */
            $next = $stmt->fetchAll(\PDO::FETCH_COLUMN);
            $frontier = array_map('intval', $next);
        }

        return array_values(array_unique(array_map('intval', $collected)));
    }

    private static function findRootId(\PDO $pdo, int $startId): int
    {
        $currentId = $startId;
        $guard = 0;

        while ($guard < 50) {
            $guard++;
            $stmt = $pdo->prepare('SELECT id, retry_of_id FROM notification_logs WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $currentId]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!$row) {
                return $startId;
            }

            $parent = isset($row['retry_of_id']) && $row['retry_of_id'] !== null
                ? (int) $row['retry_of_id']
                : 0;

            if ($parent < 1) {
                return (int) $row['id'];
            }

            $currentId = $parent;
        }

        return $startId;
    }

    /**
     * @return array{type: string, status: string, date: string, search: string}
     */
    private static function parseListFilters(): array
    {
        $type = strtolower(trim((string) ($_GET['type'] ?? '')));
        if ($type !== 'email' && $type !== 'sms') {
            $type = '';
        }

        $status = strtolower(trim((string) ($_GET['status'] ?? '')));
        if ($status !== 'success' && $status !== 'failed') {
            $status = '';
        }

        $date = strtolower(trim((string) ($_GET['date'] ?? '')));
        if ($date !== 'today' && $date !== '7days') {
            $date = '';
        }

        $search = trim((string) ($_GET['search'] ?? ''));
        if (mb_strlen($search) > 200) {
            $search = mb_substr($search, 0, 200);
        }

        return [
            'type'   => $type,
            'status' => $status,
            'date'   => $date,
            'search' => $search,
        ];
    }

    /**
     * @param array{type: string, status: string, date: string, search: string} $f
     * @return array{sql: string, params: array<string, mixed>}
     */
    private static function buildFilterClause(array $f): array
    {
        $parts = [];
        $params = [];

        if ($f['type'] !== '') {
            $parts[] = 'nl.type = :f_type';
            $params[':f_type'] = $f['type'];
        }

        if ($f['status'] !== '') {
            $parts[] = 'nl.status = :f_status';
            $params[':f_status'] = $f['status'];
        }

        if ($f['date'] === 'today') {
            $parts[] = 'DATE(nl.created_at) = CURDATE()';
        } elseif ($f['date'] === '7days') {
            $parts[] = 'nl.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)';
        }

        if ($f['search'] !== '') {
            $parts[] = '(nl.recipient LIKE :f_s1 OR u.name LIKE :f_s2 OR u.email LIKE :f_s3)';
            $like = '%' . $f['search'] . '%';
            $params[':f_s1'] = $like;
            $params[':f_s2'] = $like;
            $params[':f_s3'] = $like;
        }

        $sql = $parts === [] ? '' : ' AND ' . implode(' AND ', $parts);

        return ['sql' => $sql, 'params' => $params];
    }

    private static function notificationSelectColumns(): string
    {
        return 'nl.id,
                nl.user_id,
                nl.retry_of_id,
                nl.type,
                nl.recipient,
                nl.message,
                nl.status,
                nl.provider_response,
                nl.created_at,
                nl.payload_json,
                nl.template_type,
                nl.retry_count,
                nl.max_retries,
                u.name AS user_name,
                u.email AS user_email,
                (SELECT COUNT(*) FROM notification_logs c WHERE c.retry_of_id = nl.id) AS chain_child_count';
    }

    /**
     * GET /notifications — paginated history (admin).
     */
    public static function index(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            jsonResponse(false, 'Method not allowed', []);
        }

        oroconnect_require_admin();

        $page = max(1, (int) ($_GET['page'] ?? 1));
        $limit = min(100, max(1, (int) ($_GET['limit'] ?? 20)));
        $offset = ($page - 1) * $limit;

        $filters = self::parseListFilters();
        $built = self::buildFilterClause($filters);

        try {
            $pdo = getDatabase();

            $countSql = 'SELECT COUNT(*) FROM notification_logs nl
                         LEFT JOIN users u ON u.id = nl.user_id
                         WHERE 1=1' . $built['sql'];
            $countStmt = $pdo->prepare($countSql);
            foreach ($built['params'] as $k => $v) {
                $countStmt->bindValue($k, $v);
            }
            $countStmt->execute();
            $total = (int) $countStmt->fetchColumn();

            $sql =
                'SELECT ' . self::notificationSelectColumns() . '
                 FROM notification_logs nl
                 LEFT JOIN users u ON u.id = nl.user_id
                 WHERE 1=1' . $built['sql'] . '
                 ORDER BY nl.created_at DESC
                 LIMIT :limit OFFSET :offset';

            $stmt = $pdo->prepare($sql);
            foreach ($built['params'] as $k => $v) {
                $stmt->bindValue($k, $v);
            }
            $stmt->bindValue(':limit', $limit, \PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, \PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

            $pages = $total > 0 ? (int) ceil($total / $limit) : 1;

            jsonResponse(true, 'Notifications loaded.', [
                'notifications' => $rows,
                'pagination'    => [
                    'page'  => $page,
                    'limit' => $limit,
                    'total' => $total,
                    'pages' => $pages,
                ],
                'filters'       => $filters,
            ]);
        } catch (\PDOException $e) {
            jsonResponse(false, 'Database error.', []);
        }
    }

    /**
     * GET /notifications/analytics
     */
    public static function analytics(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            jsonResponse(false, 'Method not allowed', []);
        }

        oroconnect_require_admin();

        try {
            $pdo = getDatabase();

            $agg = $pdo->query(
                'SELECT
                    COUNT(*) AS total_notifications,
                    SUM(CASE WHEN type = \'email\' THEN 1 ELSE 0 END) AS total_email,
                    SUM(CASE WHEN type = \'sms\' THEN 1 ELSE 0 END) AS total_sms,
                    SUM(CASE WHEN status = \'success\' THEN 1 ELSE 0 END) AS successful,
                    SUM(CASE WHEN status = \'failed\' THEN 1 ELSE 0 END) AS failed,
                    SUM(CASE WHEN DATE(created_at) = CURDATE() THEN 1 ELSE 0 END) AS today_count,
                    SUM(CASE WHEN retry_of_id IS NOT NULL THEN 1 ELSE 0 END) AS retry_attempts_total,
                    SUM(CASE WHEN retry_of_id IS NOT NULL AND status = \'success\' THEN 1 ELSE 0 END) AS retry_success_count,
                    SUM(CASE WHEN retry_of_id IS NOT NULL AND status = \'failed\' THEN 1 ELSE 0 END) AS retry_failed_count,
                    SUM(CASE WHEN status = \'failed\' AND retry_count >= max_retries THEN 1 ELSE 0 END) AS retry_limit_hits
                 FROM notification_logs'
            )->fetch(\PDO::FETCH_ASSOC);

            $avgRetries = $pdo->query(
                'SELECT AVG(retry_count) AS v FROM notification_logs WHERE status = \'failed\''
            )->fetch(\PDO::FETCH_ASSOC);
            $avgRetriesPerFailure = isset($avgRetries['v']) && $avgRetries['v'] !== null
                ? round((float) $avgRetries['v'], 2)
                : 0.0;

            $tplStmt = $pdo->query(
                'SELECT template_type, COUNT(*) AS c
                 FROM notification_logs
                 WHERE status = \'failed\' AND template_type IS NOT NULL AND TRIM(template_type) != \'\'
                 GROUP BY template_type
                 ORDER BY c DESC
                 LIMIT 1'
            );
            $tplRow = $tplStmt ? $tplStmt->fetch(\PDO::FETCH_ASSOC) : false;
            if (!is_array($tplRow)) {
                $tplRow = [];
            }

            $emailStats = $pdo->query(
                'SELECT
                    SUM(CASE WHEN status = \'success\' THEN 1 ELSE 0 END) AS ok,
                    COUNT(*) AS total
                 FROM notification_logs WHERE type = \'email\''
            )->fetch(\PDO::FETCH_ASSOC);
            $smsStats = $pdo->query(
                'SELECT
                    SUM(CASE WHEN status = \'success\' THEN 1 ELSE 0 END) AS ok,
                    COUNT(*) AS total
                 FROM notification_logs WHERE type = \'sms\''
            )->fetch(\PDO::FETCH_ASSOC);

            $emailTotal = (int) ($emailStats['total'] ?? 0);
            $emailOk = (int) ($emailStats['ok'] ?? 0);
            $smsTotal = (int) ($smsStats['total'] ?? 0);
            $smsOk = (int) ($smsStats['ok'] ?? 0);

            $emailRate = $emailTotal > 0 ? $emailOk / $emailTotal : 0.0;
            $smsRate = $smsTotal > 0 ? $smsOk / $smsTotal : 0.0;

            if ($emailTotal === 0 && $smsTotal === 0) {
                $mostSuccessfulChannel = 'equal';
            } elseif ($emailRate > $smsRate) {
                $mostSuccessfulChannel = 'email';
            } elseif ($smsRate > $emailRate) {
                $mostSuccessfulChannel = 'sms';
            } else {
                $mostSuccessfulChannel = 'equal';
            }

            $totalNotifications = (int) ($agg['total_notifications'] ?? 0);
            $successful = (int) ($agg['successful'] ?? 0);
            $successRate = $totalNotifications > 0
                ? round(100 * $successful / $totalNotifications, 1)
                : 0.0;

            $totalEmail = (int) ($agg['total_email'] ?? 0);
            $totalSms = (int) ($agg['total_sms'] ?? 0);
            if ($totalEmail > $totalSms) {
                $mostUsed = 'email';
            } elseif ($totalSms > $totalEmail) {
                $mostUsed = 'sms';
            } else {
                $mostUsed = 'equal';
            }

            $trendStmt = $pdo->query(
                'SELECT DATE(created_at) AS d, COUNT(*) AS c
                 FROM notification_logs
                 WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 13 DAY)
                 GROUP BY DATE(created_at)
                 ORDER BY d ASC'
            );
            $dailyRows = $trendStmt ? $trendStmt->fetchAll(\PDO::FETCH_ASSOC) : [];

            $dailyTrend = [];
            foreach ($dailyRows as $r) {
                $dailyTrend[] = [
                    'date'  => (string) ($r['d'] ?? ''),
                    'count' => (int) ($r['c'] ?? 0),
                ];
            }

            jsonResponse(true, 'Analytics loaded.', [
                'analytics' => [
                    'total_notifications'       => $totalNotifications,
                    'total_email'               => $totalEmail,
                    'total_sms'                 => $totalSms,
                    'successful'                => $successful,
                    'failed'                    => (int) ($agg['failed'] ?? 0),
                    'today_count'               => (int) ($agg['today_count'] ?? 0),
                    'success_rate_percent'      => $successRate,
                    'delivery_success_percent'  => $successRate,
                    'retry_attempts_total'      => (int) ($agg['retry_attempts_total'] ?? 0),
                    'retry_success_count'       => (int) ($agg['retry_success_count'] ?? 0),
                    'retry_failed_count'        => (int) ($agg['retry_failed_count'] ?? 0),
                    'retry_limit_hits'          => (int) ($agg['retry_limit_hits'] ?? 0),
                    'avg_retries_per_failure'   => $avgRetriesPerFailure,
                    'most_failed_template'      => (string) ($tplRow['template_type'] ?? ''),
                    'most_failed_template_count'=> (int) ($tplRow['c'] ?? 0),
                    'most_successful_channel'   => $mostSuccessfulChannel,
                    'most_used_channel'         => $mostUsed,
                    'daily_trend'               => $dailyTrend,
                ],
            ]);
        } catch (\PDOException $e) {
            jsonResponse(false, 'Database error.', []);
        }
    }

    /**
     * POST /notifications/schedule
     */
    public static function schedule(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }

        oroconnect_require_admin();

        $raw = file_get_contents('php://input') ?: '';
        $json = json_decode($raw, true);
        $input = is_array($json) ? array_merge($_POST, $json) : $_POST;
        $type = strtolower(trim((string) ($input['type'] ?? '')));
        $recipient = trim((string) ($input['recipient'] ?? ''));
        $subject = trim((string) ($input['subject'] ?? ''));
        $message = trim((string) ($input['message'] ?? ''));
        $scheduledFor = trim((string) ($input['scheduled_for'] ?? ''));
        $templateType = trim((string) ($input['template_type'] ?? 'scheduled_notification'));

        if (!in_array($type, ['email', 'sms'], true) || $recipient === '' || $message === '' || $scheduledFor === '') {
            jsonResponse(false, 'Type, recipient, message, and scheduled time are required.', [], 422);
        }
        if ($type === 'email' && $subject === '') {
            jsonResponse(false, 'Email subject is required.', [], 422);
        }

        try {
            $date = new \DateTime($scheduledFor);
        } catch (\Throwable $e) {
            jsonResponse(false, 'Invalid scheduled time.', [], 422);
        }
        if ($date <= new \DateTime()) {
            jsonResponse(false, 'Scheduled time must be in the future.', [], 422);
        }

        $payload = $type === 'email'
            ? ['subject' => $subject, 'body_html' => nl2br(htmlspecialchars($message, ENT_QUOTES, 'UTF-8'))]
            : ['body' => $message];
        $payloadJson = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($payloadJson === false) {
            jsonResponse(false, 'Could not encode notification payload.', [], 500);
        }

        try {
            $pdo = getDatabase();
            $stmt = $pdo->prepare(
                'INSERT INTO scheduled_notifications
                    (type, recipient, payload_json, template_type, scheduled_for, status)
                 VALUES (:type, :recipient, :payload_json, :template_type, :scheduled_for, \'pending\')'
            );
            if (!$stmt || !$stmt->execute([
                ':type' => $type,
                ':recipient' => $recipient,
                ':payload_json' => $payloadJson,
                ':template_type' => $templateType !== '' ? $templateType : null,
                ':scheduled_for' => $date->format('Y-m-d H:i:s'),
            ])) {
                throw new \PDOException('Schedule record insert failed.');
            }
            jsonResponse(true, 'Schedule record saved. Scheduled delivery is unavailable; delivery is not guaranteed.', [
                'id' => (int) $pdo->lastInsertId(),
                'scheduled_for' => $date->format('Y-m-d H:i:s'),
                'status' => 'pending',
                'capabilities' => self::schedulingCapabilities(),
            ], 201);
        } catch (\PDOException $e) {
            jsonResponse(false, 'Database error.', [], 500);
        }
    }

    /**
     * GET /notifications/scheduled
     */
    public static function scheduled(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }

        oroconnect_require_admin();

        try {
            $pdo = getDatabase();
            $stmt = $pdo->query(
                'SELECT id, type, recipient, template_type, scheduled_for, status, created_at
                 FROM scheduled_notifications
                 ORDER BY scheduled_for DESC, id DESC
                 LIMIT 100'
            );
            if (!$stmt) {
                throw new \PDOException('Schedule history query failed.');
            }
            jsonResponse(true, 'Saved schedule records loaded. Scheduled delivery is unavailable.', [
                'notifications' => $stmt->fetchAll(\PDO::FETCH_ASSOC),
                'capabilities' => self::schedulingCapabilities(),
            ]);
        } catch (\PDOException $e) {
            jsonResponse(false, 'Database error.', [], 500);
        }
    }

    /**
     * GET /notifications/recent
     */
    public static function recent(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            jsonResponse(false, 'Method not allowed', []);
        }

        oroconnect_require_admin();

        try {
            $pdo = getDatabase();
            $sql =
                'SELECT ' . self::notificationSelectColumns() . '
                 FROM notification_logs nl
                 LEFT JOIN users u ON u.id = nl.user_id
                 ORDER BY nl.created_at DESC
                 LIMIT 10';
            $stmt = $pdo->query($sql);
            $rows = $stmt ? $stmt->fetchAll(\PDO::FETCH_ASSOC) : [];

            jsonResponse(true, 'Recent notifications loaded.', [
                'notifications' => $rows,
            ]);
        } catch (\PDOException $e) {
            jsonResponse(false, 'Database error.', []);
        }
    }

    /**
     * GET /notifications/detail/{id}
     */
    public static function detail(int $id): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            jsonResponse(false, 'Method not allowed', []);
        }

        oroconnect_require_admin();

        if ($id < 1) {
            jsonResponse(false, 'Invalid notification id.', []);
        }

        try {
            $pdo = getDatabase();
            $rootId = self::findRootId($pdo, $id);
            $chainIds = self::collectChainIds($pdo, $rootId);

            if ($chainIds === []) {
                jsonResponse(false, 'Notification not found.', []);
            }

            $placeholders = implode(',', array_fill(0, count($chainIds), '?'));
            $stmt = $pdo->prepare(
                'SELECT nl.*, u.name AS user_name, u.email AS user_email
                 FROM notification_logs nl
                 LEFT JOIN users u ON u.id = nl.user_id
                 WHERE nl.id IN (' . $placeholders . ')
                 ORDER BY nl.created_at ASC'
            );
            $i = 1;
            foreach ($chainIds as $cid) {
                $stmt->bindValue($i, $cid, \PDO::PARAM_INT);
                $i++;
            }
            $stmt->execute();
            $timeline = $stmt->fetchAll(\PDO::FETCH_ASSOC);

            foreach ($timeline as &$t) {
                $t['payload_parsed'] = self::decodePayloadColumn($t['payload_json'] ?? null);
            }
            unset($t);

            jsonResponse(true, 'Notification detail loaded.', [
                'root_id'   => $rootId,
                'timeline'  => $timeline,
            ]);
        } catch (\PDOException $e) {
            jsonResponse(false, 'Database error.', []);
        }
    }

    /**
     * POST /notifications/retry
     */
    public static function retry(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            jsonResponse(false, 'Method not allowed', []);
        }

        oroconnect_require_admin();

        $raw = file_get_contents('php://input') ?: '';
        $json = json_decode($raw, true);
        $input = is_array($json) ? array_merge($_POST, $json) : $_POST;

        $notificationId = isset($input['notification_id']) ? (int) $input['notification_id'] : 0;

        if ($notificationId < 1) {
            jsonResponse(false, 'Valid notification_id is required.', []);
        }

        try {
            $pdo = getDatabase();
            $result = NotificationRetryService::run($pdo, $notificationId, static function(array $row, int $nextRetry, int $maxRetries) use ($notificationId): bool {
            $type = strtolower((string) $row['type']);
            $recipient = trim((string) $row['recipient']);
            $message = (string) $row['message'];
            $userId = isset($row['user_id']) && $row['user_id'] !== null ? (int) $row['user_id'] : null;
            $templateType = isset($row['template_type']) ? trim((string) $row['template_type']) : null;
            if ($templateType === '') {
                $templateType = null;
            }

            $payload = self::decodePayloadColumn($row['payload_json'] ?? null);

            if ($recipient === '') {
                throw new NotificationRetryException('Cannot retry: missing recipient.', 422);
            }

            if ($type === 'email') {
                if (is_array($payload) && isset($payload['body_html'])) {
                    $subject = trim((string) ($payload['subject'] ?? 'OroConnect'));
                    $bodyHtml = (string) $payload['body_html'];
                    $ok = MailService::send(
                        $recipient,
                        $subject,
                        $bodyHtml,
                        $userId,
                        $notificationId,
                        $payload,
                        $templateType,
                        $nextRetry,
                        $maxRetries
                    );
                } else {
                    $ok = MailService::sendRetryFromStoredSummary(
                        $recipient,
                        $message,
                        $userId,
                        $notificationId,
                        $nextRetry,
                        $maxRetries
                    );
                }
            } elseif ($type === 'sms') {
                $text = '';
                if (is_array($payload) && isset($payload['body'])) {
                    $text = (string) $payload['body'];
                }
                if ($text === '') {
                    $text = $message;
                }

                $ok = SMSService::send(
                    $recipient,
                    $text,
                    $userId,
                    $notificationId,
                    is_array($payload) ? $payload : null,
                    $templateType,
                    $nextRetry,
                    $maxRetries
                );
            } else {
                throw new NotificationRetryException('Unsupported notification type.', 422);
            }
            return $ok;
            });
            $ok = $result['delivered'];
            jsonResponse(
                $ok,
                $ok ? 'Retry accepted by the notification provider. Recipient delivery is not confirmed.' : 'Retry acceptance was not confirmed. Review provider history and logs before retrying.',
                $result
            );
        } catch (NotificationRetryException $e) {
            jsonResponse(false, $e->getMessage(), $e->details, $e->httpStatus);
        } catch (\PDOException $e) {
            jsonResponse(false, 'Notification retry database operation failed. Review delivery history before retrying.', ['review_required'=>true], 503);
        } catch (\Throwable $e) {
            error_log('Notification retry could not be completed.');
            jsonResponse(false, 'Notification retry could not be completed. Review delivery history before retrying.', ['review_required'=>true], 503);
        }
    }
}
