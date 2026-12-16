<?php
/**
 * OROCONNECT — OCR analytics (admin-style monitoring).
 *
 * Endpoints:
 *   GET /ocr/analytics
 *   GET /ocr/recent
 *   GET /ocr/detail/{id}
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/admin.php';
require_once __DIR__ . '/../helpers/OcrLogsSchema.php';

final class OcrAnalyticsController
{
    public static function analytics(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }

        oroconnect_require_admin();

        error_log('[OCR analytics] route hit');

        try {
            $pdo = getDatabase();
            OcrLogsSchema::ensure($pdo);

            $total = (int) self::scalar($pdo, 'SELECT COUNT(*) FROM ocr_logs');
            $success = (int) self::scalar($pdo, "SELECT COUNT(*) FROM ocr_logs WHERE status = 'success'");
            $failed = (int) self::scalar($pdo, "SELECT COUNT(*) FROM ocr_logs WHERE status = 'failed'");

            $avgRaw = self::scalar($pdo, 'SELECT AVG(processing_time_ms) FROM ocr_logs WHERE processing_time_ms IS NOT NULL');
            $avgMs = $avgRaw !== null && $avgRaw !== false ? (int) round((float) $avgRaw) : 0;

            $mostUsed = self::scalar(
                $pdo,
                'SELECT id_type FROM ocr_logs GROUP BY id_type ORDER BY COUNT(*) DESC LIMIT 1'
            );
            $mostUsed = $mostUsed !== null && $mostUsed !== false && $mostUsed !== ''
                ? (string) $mostUsed
                : '—';

            $today = (int) self::scalar($pdo, 'SELECT COUNT(*) FROM ocr_logs WHERE DATE(created_at) = CURDATE()');

            $confidenceDistribution = ['high' => 0, 'medium' => 0, 'low' => 0];
            $confidenceRows = $pdo->query(
                'SELECT confidence, COUNT(*) AS count
                 FROM ocr_logs
                 GROUP BY confidence'
            );
            if ($confidenceRows !== false) {
                foreach ($confidenceRows->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $k = strtolower((string) ($r['confidence'] ?? ''));
                    if (isset($confidenceDistribution[$k])) {
                        $confidenceDistribution[$k] = (int) ($r['count'] ?? 0);
                    }
                }
            }

            $dailyTrend = [];
            $trendRows = $pdo->query(
                'SELECT DATE(created_at) AS date, COUNT(*) AS count
                 FROM ocr_logs
                 WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 13 DAY)
                 GROUP BY DATE(created_at)
                 ORDER BY DATE(created_at) ASC'
            );
            if ($trendRows !== false) {
                foreach ($trendRows->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $dailyTrend[] = [
                        'date' => self::normalizeDateKey($row['date'] ?? null),
                        'count' => (int) ($row['count'] ?? 0),
                    ];
                }
            }

            $successRate = $total > 0 ? round(($success / $total) * 100, 2) : 0.0;

            jsonResponse(true, 'OCR analytics loaded.', [
                'analytics' => [
                    'total_scans' => $total,
                    'success_rate' => $successRate,
                    'failed_scans' => $failed,
                    'success_count' => $success,
                    'avg_processing_time' => $avgMs,
                    'most_used_id_type' => $mostUsed,
                    'confidence_distribution' => $confidenceDistribution,
                    'scans_today' => $today,
                    'daily_trend' => $dailyTrend,
                ],
            ]);
        } catch (\Throwable $e) {
            error_log('[OCR analytics] ' . 'Operation failed.');
            jsonResponse(false, 'Failed to load OCR analytics.', [
                'error' => 'Internal server error.',
            ], 500);
        }
    }

    public static function recent(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }

        oroconnect_require_admin();

        error_log('[OCR recent] route hit');

        try {
            $pdo = getDatabase();
            OcrLogsSchema::ensure($pdo);

            $limit = 30;
            if (isset($_GET['limit'])) {
                $limit = max(1, min(100, (int) $_GET['limit']));
            }

            $stmt = $pdo->prepare(
                'SELECT id,
                        user_id,
                        id_type,
                        extracted_name,
                        extracted_address,
                        extracted_birthdate,
                        extracted_id_number,
                        confidence,
                        processing_time_ms,
                        status,
                        created_at
                 FROM ocr_logs
                 ORDER BY created_at DESC
                 LIMIT :lim'
            );
            $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            jsonResponse(true, 'Recent OCR scans loaded.', [
                'scans' => self::normalizeScanRows($rows),
            ]);
        } catch (\Throwable $e) {
            error_log('[OCR recent] ' . 'Operation failed.');
            jsonResponse(false, 'Failed to load recent OCR scans.', [
                'error' => 'Internal server error.',
                'scans' => [],
            ], 500);
        }
    }

    /**
     * GET /ocr/detail/{id}
     */
    public static function detail(int $id): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        if ($id < 1) {
            jsonResponse(false, 'Invalid scan id.', [], 400);
        }

        oroconnect_require_admin();

        error_log('[OCR detail] route hit id=' . $id);

        try {
            $pdo = getDatabase();
            OcrLogsSchema::ensure($pdo);

            $stmt = $pdo->prepare(
                'SELECT id,
                        user_id,
                        id_type,
                        extracted_name,
                        extracted_address,
                        extracted_birthdate,
                        extracted_id_number,
                        confidence,
                        raw_text,
                        processing_time_ms,
                        status,
                        created_at
                 FROM ocr_logs
                 WHERE id = :id
                 LIMIT 1'
            );
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                jsonResponse(false, 'OCR scan not found.', [], 404);
            }

            $normalized = self::normalizeScanRows([$row]);
            jsonResponse(true, 'OCR scan loaded.', [
                'scan' => $normalized[0] ?? $row,
            ]);
        } catch (\Throwable $e) {
            error_log('[OCR detail] ' . 'Operation failed.');
            jsonResponse(false, 'Failed to load OCR scan.', [
                'error' => 'Internal server error.',
            ], 500);
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function normalizeScanRows(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            if (isset($row['id'])) {
                $row['id'] = (int) $row['id'];
            }
            if (array_key_exists('user_id', $row) && $row['user_id'] !== null) {
                $row['user_id'] = (int) $row['user_id'];
            }
            if (isset($row['processing_time_ms']) && $row['processing_time_ms'] !== null) {
                $row['processing_time_ms'] = (int) $row['processing_time_ms'];
            }
            if (!empty($row['extracted_birthdate'])) {
                $row['extracted_birthdate'] = self::normalizeDateKey($row['extracted_birthdate']);
            }
            if (!empty($row['created_at'])) {
                $row['created_at'] = (string) $row['created_at'];
            }
            $out[] = $row;
        }
        return $out;
    }

    private static function normalizeDateKey(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        $s = trim((string) $value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $s)) {
            return substr($s, 0, 10);
        }
        $ts = strtotime($s);
        return $ts !== false ? date('Y-m-d', $ts) : $s;
    }

    private static function scalar(PDO $pdo, string $sql): mixed
    {
        $stmt = $pdo->query($sql);
        if ($stmt === false) {
            return null;
        }
        $val = $stmt->fetchColumn();
        return $val === false ? null : $val;
    }
}
