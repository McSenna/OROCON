<?php

declare(strict_types=1);

/**
 * Read-only, privacy-preserving projection of admin_action_audit_logs.
 *
 * The audit table predates this service and contains operational metadata used
 * by transaction/retry code. This service deliberately never returns that raw
 * JSON: historical values can contain notes, reasons, hashes, or other data
 * that is not appropriate for the administrative activity screen.
 */
final class AdminActivityLogService
{
    private const MODULES = [
        'authentication', 'residents', 'verification', 'documents', 'appointments',
        'complaints', 'announcements', 'notifications', 'system', 'other',
    ];

    /** @return array{page:int,limit:int,search:string,actor_id:?int,action:string,module:string,date_from:?string,date_to:?string} */
    public static function filters(array $input): array
    {
        $page = self::positiveInteger($input['page'] ?? null, 1, 100000, 'page');
        $limit = self::positiveInteger($input['limit'] ?? null, 20, 100, 'limit');
        if (!in_array($limit, [10, 20, 50, 100], true)) {
            throw new InvalidArgumentException('Limit must be 10, 20, 50, or 100.');
        }

        $search = trim((string) ($input['search'] ?? ''));
        if (mb_strlen($search) > 120 || preg_match('/[\x00-\x1F\x7F]/', $search) === 1) {
            throw new InvalidArgumentException('Search must contain at most 120 printable characters.');
        }

        $action = strtolower(trim((string) ($input['action'] ?? '')));
        if ($action !== '' && preg_match('/^[a-z0-9][a-z0-9_.-]{0,119}$/D', $action) !== 1) {
            throw new InvalidArgumentException('Action filter is invalid.');
        }

        $module = strtolower(trim((string) ($input['module'] ?? '')));
        if ($module !== '' && !in_array($module, self::MODULES, true)) {
            throw new InvalidArgumentException('Module filter is invalid.');
        }

        $actorId = null;
        if (array_key_exists('actor_id', $input) && $input['actor_id'] !== '') {
            $actorId = self::positiveInteger($input['actor_id'], 0, PHP_INT_MAX, 'actor_id');
        }

        $dateFrom = self::date($input['date_from'] ?? null, 'date_from');
        $dateTo = self::date($input['date_to'] ?? null, 'date_to');
        if ($dateFrom !== null && $dateTo !== null && $dateFrom > $dateTo) {
            throw new InvalidArgumentException('date_from cannot be later than date_to.');
        }

        return compact('page', 'limit', 'search', 'actorId', 'action', 'module', 'dateFrom', 'dateTo') + [
            'actor_id' => $actorId,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
        ];
    }

    /** @return array{items:list<array<string,mixed>>,pagination:array<string,int>,filters:array<string,mixed>} */
    public static function listing(PDO $pdo, array $filters): array
    {
        $built = self::where($filters);
        $count = $pdo->prepare(
            'SELECT COUNT(*) FROM admin_action_audit_logs a
             LEFT JOIN users actor ON actor.id = a.actor_user_id
             WHERE 1=1' . $built['sql']
        );
        self::bind($count, $built['params']);
        $count->execute();
        $total = (int) $count->fetchColumn();

        $offset = ((int) $filters['page'] - 1) * (int) $filters['limit'];
        $rows = $pdo->prepare(
            'SELECT a.id, a.action_type, a.actor_user_id, a.target_user_id, a.metadata_json, a.created_at,
                    actor.name AS actor_name, actor.role AS actor_role,
                    target.name AS target_name
             FROM admin_action_audit_logs a
             LEFT JOIN users actor ON actor.id = a.actor_user_id
             LEFT JOIN users target ON target.id = a.target_user_id
             WHERE 1=1' . $built['sql'] . '
             ORDER BY a.created_at DESC, a.id DESC
             LIMIT :limit OFFSET :offset'
        );
        self::bind($rows, $built['params']);
        $rows->bindValue(':limit', (int) $filters['limit'], PDO::PARAM_INT);
        $rows->bindValue(':offset', $offset, PDO::PARAM_INT);
        $rows->execute();

        $pages = $total === 0 ? 1 : (int) ceil($total / (int) $filters['limit']);
        return [
            'items' => array_map([self::class, 'present'], $rows->fetchAll(PDO::FETCH_ASSOC)),
            'pagination' => ['page' => (int) $filters['page'], 'limit' => (int) $filters['limit'], 'total' => $total, 'pages' => $pages],
            'filters' => [
                'search' => $filters['search'], 'actor_id' => $filters['actor_id'], 'action' => $filters['action'],
                'module' => $filters['module'], 'date_from' => $filters['date_from'], 'date_to' => $filters['date_to'],
            ],
        ];
    }

    /** @return array<string,int> */
    public static function summary(PDO $pdo): array
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Manila'));
        $today = $now->setTime(0, 0)->format('Y-m-d H:i:s');
        $week = $now->setTime(0, 0)->modify('-6 days')->format('Y-m-d H:i:s');
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) AS total,
                    SUM(created_at >= :today) AS today,
                    SUM(created_at >= :week) AS last_seven_days
             FROM admin_action_audit_logs'
        );
        $stmt->execute([':today' => $today, ':week' => $week]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        return [
            'total' => (int) ($row['total'] ?? 0),
            'today' => (int) ($row['today'] ?? 0),
            'last_seven_days' => (int) ($row['last_seven_days'] ?? 0),
        ];
    }

    /** @return array<string,mixed>|null */
    public static function detail(PDO $pdo, int $id): ?array
    {
        if ($id < 1) {
            throw new InvalidArgumentException('A valid activity id is required.');
        }
        $stmt = $pdo->prepare(
            'SELECT a.id, a.action_type, a.actor_user_id, a.target_user_id, a.metadata_json, a.created_at,
                    actor.name AS actor_name, actor.role AS actor_role,
                    target.name AS target_name
             FROM admin_action_audit_logs a
             LEFT JOIN users actor ON actor.id = a.actor_user_id
             LEFT JOIN users target ON target.id = a.target_user_id
             WHERE a.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? self::present($row) : null;
    }

    /** @return array<string,mixed> */
    public static function present(array $row): array
    {
        $metadata = self::safeMetadata($row['metadata_json'] ?? null);
        $action = (string) ($row['action_type'] ?? 'unknown');
        $target = self::target($metadata, $row['target_user_id'] ?? null);
        $actorId = (int) ($row['actor_user_id'] ?? 0);
        return [
            'id' => (int) ($row['id'] ?? 0),
            'action' => $action,
            'module' => self::module($action),
            'description' => self::description($action),
            'result' => self::result($action),
            'actor' => [
                'id' => $actorId > 0 ? $actorId : null,
                'name' => self::safeName($row['actor_name'] ?? null, $actorId > 0 ? 'Former administrator' : 'Unattributed authentication attempt'),
                'role' => ($row['actor_role'] ?? null) === 'admin' ? 'admin' : null,
            ],
            'target' => $target,
            'metadata' => $metadata,
            'created_at' => (string) ($row['created_at'] ?? ''),
        ];
    }

    /** @return list<string> */
    public static function modules(): array { return self::MODULES; }

    /** @return array{sql:string,params:array<string,mixed>} */
    private static function where(array $filters): array
    {
        $clauses = [];
        $params = [];
        if ($filters['actor_id'] !== null) { $clauses[] = 'a.actor_user_id = :actor_id'; $params[':actor_id'] = $filters['actor_id']; }
        if ($filters['action'] !== '') { $clauses[] = 'a.action_type = :action'; $params[':action'] = $filters['action']; }
        if ($filters['date_from'] !== null) { $clauses[] = 'a.created_at >= :date_from'; $params[':date_from'] = $filters['date_from'] . ' 00:00:00'; }
        if ($filters['date_to'] !== null) { $clauses[] = 'a.created_at < :date_to'; $params[':date_to'] = (new DateTimeImmutable($filters['date_to']))->modify('+1 day')->format('Y-m-d 00:00:00'); }
        if ($filters['search'] !== '') {
            $clauses[] = '(a.action_type LIKE :search OR actor.name LIKE :search OR CAST(a.id AS CHAR) = :search_exact OR CAST(a.actor_user_id AS CHAR) = :search_exact OR CAST(a.target_user_id AS CHAR) = :search_exact)';
            $params[':search'] = '%' . $filters['search'] . '%';
            $params[':search_exact'] = $filters['search'];
        }
        if ($filters['module'] !== '') {
            [$moduleSql, $moduleParams] = self::moduleClause($filters['module']);
            $clauses[] = $moduleSql;
            $params += $moduleParams;
        }
        return ['sql' => $clauses === [] ? '' : ' AND ' . implode(' AND ', $clauses), 'params' => $params];
    }

    /** @return array{0:string,1:array<string,string>} */
    private static function moduleClause(string $module): array
    {
        $patterns = match ($module) {
            'authentication' => ['admin_login_%', 'admin_logout'],
            'residents' => ['resident_%', 'masterlist_%'],
            'verification' => ['verification_%', 'face_%', 'registration_%', 'basic_registration_%'],
            'documents' => ['document_%'],
            'appointments' => ['appointment_%'],
            'complaints' => ['complaint_%'],
            'announcements' => ['announcement_%'],
            'notifications' => ['notification_%'],
            'system' => ['system_%'],
            default => [],
        };
        if ($module === 'other') {
            return ["a.action_type NOT LIKE 'admin_login_%' AND a.action_type <> 'admin_logout' AND a.action_type NOT LIKE 'resident_%' AND a.action_type NOT LIKE 'masterlist_%' AND a.action_type NOT LIKE 'verification_%' AND a.action_type NOT LIKE 'face_%' AND a.action_type NOT LIKE 'registration_%' AND a.action_type NOT LIKE 'basic_registration_%' AND a.action_type NOT LIKE 'document_%' AND a.action_type NOT LIKE 'appointment_%' AND a.action_type NOT LIKE 'complaint_%' AND a.action_type NOT LIKE 'announcement_%' AND a.action_type NOT LIKE 'notification_%' AND a.action_type NOT LIKE 'system_%'", []];
        }
        $parts = []; $params = [];
        foreach ($patterns as $i => $pattern) { $key = ':module_' . $i; $parts[] = 'a.action_type LIKE ' . $key; $params[$key] = $pattern; }
        return ['(' . implode(' OR ', $parts) . ')', $params];
    }

    private static function bind(PDOStatement $statement, array $params): void
    {
        foreach ($params as $key => $value) {
            $statement->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
    }

    private static function positiveInteger(mixed $value, int $default, int $max, string $label): int
    {
        if ($value === null || $value === '') return $default;
        if (!is_int($value) && (!is_string($value) || preg_match('/^[1-9][0-9]*$/D', $value) !== 1)) {
            throw new InvalidArgumentException(ucfirst($label) . ' must be a positive integer.');
        }
        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $max]]);
        if ($number === false) throw new InvalidArgumentException(ucfirst($label) . ' is out of range.');
        return (int) $number;
    }

    private static function date(mixed $value, string $label): ?string
    {
        if ($value === null || $value === '') return null;
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) !== 1) throw new InvalidArgumentException(ucfirst($label) . ' must use YYYY-MM-DD.');
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('Asia/Manila'));
        $errors = DateTimeImmutable::getLastErrors();
        if (!$date || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || $date->format('Y-m-d') !== $value) throw new InvalidArgumentException(ucfirst($label) . ' is invalid.');
        return $value;
    }

    private static function module(string $action): string
    {
        foreach (['admin_login_' => 'authentication', 'resident_' => 'residents', 'masterlist_' => 'residents', 'verification_' => 'verification', 'face_' => 'verification', 'registration_' => 'verification', 'basic_registration_' => 'verification', 'document_' => 'documents', 'appointment_' => 'appointments', 'complaint_' => 'complaints', 'announcement_' => 'announcements', 'notification_' => 'notifications', 'system_' => 'system'] as $prefix => $module) {
            if (str_starts_with($action, $prefix)) return $module;
        }
        return $action === 'admin_logout' ? 'authentication' : 'other';
    }

    private static function description(string $action): string
    {
        return match ($action) {
            'admin_login_success' => 'Administrator completed sign-in.',
            'admin_login_otp_failed' => 'Administrator authentication verification was denied.',
            'admin_logout' => 'Administrator signed out.',
            'document_request_status_changed' => 'Document request status changed.',
            'appointment_status_changed' => 'Appointment status changed.',
            'complaint_status_changed' => 'Complaint status changed.',
            'complaint_response_changed' => 'Complaint response changed.',
            'resident_profile_updated' => 'Resident masterlist profile updated.',
            'resident_masterlist_status_changed' => 'Resident masterlist status changed.',
            'basic_registration_manual_decision' => 'Resident registration approved or rejected by an authorized reviewer.',
            'basic_registration_review_opened' => 'Resident registration opened for review.',
            'basic_registration_evidence_viewed' => 'Resident registration ID evidence viewed by an authorized reviewer.',
            'registration_intake_auto_approved' => 'Resident registration automatically approved under the approved Masterlist policy.',
            'registration_automatic_approval_declined' => 'Resident registration routed to manual administrator review.',
            'registration_intake_submitted' => 'Resident registration submitted.',
            'synthetic_demo_batch_provisioned' => 'Synthetic demo batch provisioned; no human participation asserted.',
            'synthetic_demo_batch_rolled_back' => 'Synthetic demo batch rolled back; audit retained.',
            default => ucwords(str_replace(['_', '.'], ' ', $action)) . '.',
        };
    }

    private static function result(string $action): string
    {
        return str_contains($action, '_failed') || str_contains($action, '_rejected') ? 'denied' : 'success';
    }

    /** @return array<string,mixed> */
    private static function safeMetadata(mixed $value): array
    {
        $raw = is_array($value) ? $value : json_decode((string) $value, true);
        if (!is_array($raw)) return [];
        $safe = [];
        foreach (['resident_id', 'request_id', 'appointment_id', 'complaint_id', 'verification_id', 'verification_log_id', 'official_id', 'announcement_id'] as $key) {
            if (isset($raw[$key]) && filter_var($raw[$key], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false) $safe[$key] = (int) $raw[$key];
        }
        foreach (['previous_status', 'new_status'] as $key) {
            if (isset($raw[$key]) && is_string($raw[$key]) && preg_match('/^[a-z_]{1,64}$/D', $raw[$key]) === 1) $safe[$key] = $raw[$key];
        }
        if (isset($raw['source']) && is_string($raw['source']) && in_array($raw['source'], ['online', 'walk_in', 'synthetic_demo'], true)) $safe['source'] = $raw['source'];
        if (($raw['source']??null)==='synthetic_demo' && is_string($raw['batch_id']??null) && preg_match('/\A[a-f0-9]{32}\z/D',$raw['batch_id'])) {
            $safe['batch_id']=$raw['batch_id'];
            if (($raw['actor_type']??null)==='demo_provisioner') $safe['actor_type']='demo_provisioner';
        }
        if (isset($raw['method']) && $raw['method'] === 'email_otp') $safe['method'] = 'email_otp';
        foreach (['is_active', 'appointment_eligible', 'has_evidence'] as $key) if (isset($raw[$key]) && is_bool($raw[$key]) || isset($raw[$key]) && is_int($raw[$key]) && ($raw[$key] === 0 || $raw[$key] === 1)) $safe[$key] = (bool) $raw[$key];
        foreach (['date', 'requested_date'] as $key) if (isset($raw[$key]) && is_string($raw[$key]) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $raw[$key]) === 1) $safe[$key] = $raw[$key];
        return $safe;
    }

    /** @return array{type:?string,id:?int,name:?string} */
    private static function target(array $metadata, mixed $targetUserId): array
    {
        foreach (['resident_id' => 'resident', 'request_id' => 'document_request', 'appointment_id' => 'appointment', 'complaint_id' => 'complaint', 'verification_id' => 'verification', 'verification_log_id' => 'verification', 'official_id' => 'appointment_official', 'announcement_id' => 'announcement'] as $key => $type) {
            if (isset($metadata[$key])) return ['type' => $type, 'id' => (int) $metadata[$key], 'name' => null];
        }
        $id = filter_var($targetUserId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return ['type' => $id === false ? null : 'user', 'id' => $id === false ? null : (int) $id, 'name' => null];
    }

    private static function safeName(mixed $name, string $fallback): string
    {
        return is_string($name) && trim($name) !== '' ? trim($name) : $fallback;
    }
}
