<?php
declare(strict_types=1);

/** A read-time projection of committed submissions, separate from delivery logs.
 * No source workflow hooks, resident content, or external transports are used.
 */
final class AdminAlertService
{
    public const SNAPSHOT_TTL = 600;
    public const MAX_SNAPSHOTS = 4;
    public const MAX_SNAPSHOT_IDS = 10000;
    public const SOURCES = [
        'appointment' => ['appointments', 'New appointment request', '/appointments'],
        'document' => ['document_requests', 'New document request', '/documents'],
        'complaint' => ['complaints', 'New complaint', '/complaints'],
        'verification' => ['face_verification_logs', 'New identity verification', '/verification-queue'],
    ];

    private static function authorize(PDO $pdo, int $admin): void
    {
        $s = $pdo->prepare('SELECT role,verification_status FROM users WHERE id = ?');
        $s->execute([$admin]);
        $user = $s->fetch(PDO::FETCH_ASSOC);
        if (!$user || $user['role'] !== 'admin' || $user['verification_status'] === 'suspended') {
            throw new DomainException('Administrator access required.', 403);
        }
    }

    private static function begin(PDO $pdo): void
    {
        // Counts, feed and exact unread membership share one committed snapshot.
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        }
        $pdo->beginTransaction();
    }

    /** $snapshots is private server-side session state, never request data. */
    public static function listing(PDO $pdo, int $admin, array &$snapshots): array
    {
        self::begin($pdo);
        try {
            self::authorize($pdo, $admin);
            $items = []; $unread = 0; $ids = [];
            foreach (self::SOURCES as $type => [$table, $title, $destination]) {
                $join = " FROM $table s LEFT JOIN admin_alert_reads r ON r.admin_id = ? AND r.source_type = ? AND r.source_id = s.id";
                $s = $pdo->prepare('SELECT COUNT(*)' . $join . ' WHERE r.source_id IS NULL');
                $s->execute([$admin, $type]);
                $unread += (int) $s->fetchColumn();
                if ($unread > self::MAX_SNAPSHOT_IDS) throw new RuntimeException('Alert snapshot capacity exceeded.');
                $s = $pdo->prepare('SELECT s.id' . $join . ' WHERE r.source_id IS NULL ORDER BY s.id LIMIT ' . self::MAX_SNAPSHOT_IDS);
                $s->execute([$admin, $type]);
                $ids[$type] = array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN));
                $s = $pdo->prepare('SELECT s.id,s.created_at,UNIX_TIMESTAMP(CURRENT_TIMESTAMP)-UNIX_TIMESTAMP(s.created_at) AS age_seconds,r.source_id AS read_id' . $join . ' ORDER BY s.created_at DESC,s.id DESC LIMIT 30');
                $s->execute([$admin, $type]);
                foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $items[] = [
                        'type' => $type, 'id' => (int) $row['id'], 'title' => $title,
                        'message' => 'Submission #' . (int) $row['id'] . ' — open the module to check its current status.',
                        'destination' => $destination, 'created_at' => $row['created_at'],
                        'age_seconds' => $row['age_seconds'] === null ? null : max(0, (int) $row['age_seconds']),
                        'read' => $row['read_id'] !== null,
                    ];
                }
            }
            usort($items, static fn(array $a, array $b): int => strcmp($b['created_at'], $a['created_at']) ?: ($b['id'] <=> $a['id']) ?: strcmp($a['type'], $b['type']));
            $pdo->commit();
            // Do not expose or accept membership from the client. The random
            // reference is bound to this admin and their authenticated session.
            foreach ($snapshots as $key => $entry) {
                if (!is_array($entry) || !isset($entry['expires']) || !is_int($entry['expires'])) throw new RuntimeException('Invalid snapshot storage.');
                if ($entry['expires'] < time()) unset($snapshots[$key]);
            }
            while (count($snapshots) >= self::MAX_SNAPSHOTS) array_shift($snapshots);
            $token = bin2hex(random_bytes(32));
            $snapshots[$token] = ['admin' => $admin, 'expires' => time() + self::SNAPSHOT_TTL, 'ids' => $ids];
            return ['alerts' => array_slice($items, 0, 30), 'unread_count' => $unread, 'snapshot' => $token];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /** Only acknowledges existing source rows; repeated requests are idempotent.
     * Mark-all uses the exact server-held membership, never an ID/time fence.
     */
    public static function acknowledge(PDO $pdo, int $admin, array $body, array &$snapshots): void
    {
        $all = ($body['all'] ?? false) === true;
        $targets = [];
        if ($all) {
            if (count($body) !== 2 || !is_string($body['snapshot'] ?? null) || preg_match('/\A[a-f0-9]{64}\z/D', $body['snapshot']) !== 1) {
                throw new InvalidArgumentException('Invalid alert snapshot.');
            }
        } else {
            if (count($body) !== 2 || !isset($body['type'], $body['id']) || !is_string($body['type']) || !isset(self::SOURCES[$body['type']])) {
                throw new InvalidArgumentException('Invalid alert.');
            }
            $targets[$body['type']] = [$body['id']];
        }
        self::begin($pdo);
        try {
            self::authorize($pdo, $admin);
            if ($all) {
                $entry = $snapshots[$body['snapshot']] ?? null;
                if (!is_array($entry) || ($entry['admin'] ?? null) !== $admin || !is_int($entry['expires'] ?? null) || $entry['expires'] < time()) {
                    throw new DomainException('Alert snapshot expired. Refresh alerts before marking all as read.', 409);
                }
                $targets = $entry['ids'] ?? null;
                if (!is_array($targets) || array_diff(array_keys(self::SOURCES), array_keys($targets)) || array_diff(array_keys($targets), array_keys(self::SOURCES))) {
                    throw new RuntimeException('Invalid snapshot storage.');
                }
            }
            $total = 0;
            foreach ($targets as $type => $ids) {
                if (!is_array($ids) || !array_is_list($ids)) throw new InvalidArgumentException('Invalid alert identity.');
                $total += count($ids);
                if ($total > self::MAX_SNAPSHOT_IDS) throw new RuntimeException('Alert snapshot capacity exceeded.');
                foreach ($ids as $id) if (!is_int($id) || $id < 1 || $id > 4294967295) throw new InvalidArgumentException('Invalid alert identity.');
                $table = self::SOURCES[$type][0];
                if (!$all) {
                    $s = $pdo->prepare("SELECT id FROM $table WHERE id = ?");
                    $s->execute([$ids[0]]);
                    if ($s->fetchColumn() === false) throw new DomainException('This submission is no longer available.', 404);
                }
                foreach (array_chunk($ids, 250) as $chunk) {
                    $placeholders = implode(',', array_fill(0, count($chunk), '?'));
                    $sql = "INSERT INTO admin_alert_reads (admin_id,source_type,source_id) SELECT ?,?,s.id FROM $table s WHERE s.id IN ($placeholders)";
                    $sql .= $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
                        ? ' ON DUPLICATE KEY UPDATE read_at = read_at'
                        : ' ON CONFLICT(admin_id,source_type,source_id) DO NOTHING';
                    $pdo->prepare($sql)->execute([$admin, $type, ...$chunk]);
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }
}
