<?php
/**
 * OROCONNECT — identity verification uploads and manual-review audit trail.
 *
 * POST /face/verify   multipart: selfie, user_id (optional), liveness_passed (optional)
 * GET  /face/analytics, /face/recent, /face/detail/{id}, /face/selfie/{id}, /face/queue (admin)
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/exception.php';
require_once __DIR__ . '/../helpers/admin.php';
require_once __DIR__ . '/../helpers/rate_limit.php';
require_once __DIR__ . '/../helpers/paths.php';
require_once __DIR__ . '/../services/VerificationService.php';
require_once __DIR__ . '/../services/RegistrationSubmissionService.php';
require_once __DIR__ . '/../services/IdentityUploadService.php';
require_once __DIR__ . '/../services/IdentityDocumentValidator.php';
require_once __DIR__ . '/../services/FaceVerificationPersistence.php';

class FaceVerificationController
{
    private const ALLOWED_EXT = ['jpg', 'jpeg', 'png'];
    private const MAX_BYTES = 4_000_000;
    private const RATE_LIMIT_MAX_PER_MIN = 20;
    private const UPLOAD_SUBDIR = 'face_verify';
    private const ID_UPLOAD_SUBDIR = 'id_verify';
    private const ALLOWED_ID_TYPES = ['national_id', 'postal_id', 'drivers_license'];

    /** @var list<string> */
    private const FAILURE_REASONS = [
        'blurry_image',
        'low_confidence',
        'no_face_detected',
        'liveness_failed',
        'multiple_faces_detected',
        'poor_lighting',
    ];

    /**
     * Stores the required registration selfie and creates its pending review row.
     * The caller owns the surrounding registration transaction.
     */
    /**
    * @param array{status?: string, resident_id?: int|null, reason?: string}|null $masterlistMatch
    * @return array{selfie_path:string, government_id_path:string, verification_log_id:int}
     */
    protected static function database(): PDO { return getDatabase(); }
    protected static function storeImage(array $image,string $bucket): IdentityUploadService { return IdentityUploadService::store($image,$bucket); }

    public static function createRegistrationSubmission(PDO $pdo, int $userId, ?array $masterlistMatch = null, ?array &$operationFiles = null): array
    {
        if (!$pdo->inTransaction()) { throw new RuntimeException('Registration evidence requires its caller transaction.'); }
        $operationFiles=[];
        $owned=&$operationFiles;
        try {
            foreach (['selfie', 'government_id'] as $field) {
                if (!is_array($_FILES[$field] ?? [])) throw new IdentityUploadException('Select one supported image for each identity photo.');
            }
            $selfie=IdentityUploadService::inspect($_FILES['selfie']??[],self::MAX_BYTES);
            $id=IdentityUploadService::inspect($_FILES['government_id']??[],self::MAX_BYTES);
            if (!is_string($_POST['id_type'] ?? null)) throw new IdentityUploadException('A valid government ID type is required.');
            $idType=strtolower(trim($_POST['id_type']));
            if (!in_array($idType,self::ALLOWED_ID_TYPES,true)) { throw new IdentityUploadException('A valid government ID type is required.'); }
            if (!is_string($_POST['ocr_data'] ?? '{}')) throw new IdentityUploadException('Invalid scanned ID details. Please scan the ID again.');
            $ocr=json_decode($_POST['ocr_data']??'{}',true); if (!is_array($ocr)) { $ocr=[]; }
            foreach (['full_name', 'address', 'birthdate', 'id_number'] as $field) {
                if (isset($ocr[$field]) && !is_string($ocr[$field])) throw new IdentityUploadException('Invalid scanned ID details. Please scan the ID again.');
            }
            $photo=static::storeImage($selfie,self::UPLOAD_SUBDIR); $owned[]=$photo;
            $government=static::storeImage($id,self::ID_UPLOAD_SUBDIR); $owned[]=$government;
            // Guest OCR images are discarded; there is no reusable server-owned
            // registration proof. Always recheck THIS operation-owned upload.
            // Client ocr_data and any claimed classification cannot bypass it.
            $ocr=IdentityDocumentValidator::inspectStored($government,$idType);
            $notes='One reference selfie and one government ID image submitted for manual identity review. Guided capture steps were not biometrically validated.';
            $risk=VerificationService::computeRiskLevel($pdo,0,false,null,$userId);
            $stmt=$pdo->prepare('INSERT INTO face_verification_logs (user_id,selfie_path,government_id_type,government_id_path,ocr_data_json,liveness_passed,face_detected,match_confidence,verification_status,masterlist_match_status,matched_resident_id,masterlist_match_reason,verification_notes,risk_level) VALUES (?,?,?,?,?,0,0,0,?,?,?,?,?,?)');
            if (!$stmt->execute([$userId,$photo->reference,$idType,$government->reference,json_encode([
                'full_name'=>(string)($ocr['full_name']??''),'address'=>(string)($ocr['address']??''),
                'birthdate'=>(string)($ocr['birthdate']??''),'id_number'=>(string)($ocr['id_number']??'')],JSON_THROW_ON_ERROR),
                'pending',$masterlistMatch['status']??null,$masterlistMatch['resident_id']??null,$masterlistMatch['reason']??null,$notes,$risk])) { throw new RuntimeException('Registration evidence insert failed.'); }
            $logId=(int)$pdo->lastInsertId(); if ($logId<1) { throw new RuntimeException('Registration evidence insert failed.'); }
            VerificationService::logTimelineEventStrict($pdo,$userId,$logId,'verification_submitted','Identity verification submitted','Your registration selfie was submitted for manual administrator review.');
            return ['selfie_path'=>$photo->reference,'government_id_path'=>$government->reference,'verification_log_id'=>$logId,'owned_files'=>$owned];
        } catch (Throwable $e) {
            // The caller receives ownership even on failure and decides cleanup
            // only after confirming its surrounding transaction rolled back.
            throw $e;
        }
    }

    public static function verify(): void
    {
        if (($_SERVER['REQUEST_METHOD']??'GET')!=='POST') { self::respondVerify(false,'Method not allowed',self::emptyPayload(),405); }
        $user=oroconnect_current_user();
        if ($user===null) { self::respondVerify(false,'Please sign in to submit identity verification.',self::emptyPayload(),401); }
        $userId=(int)$user['id'];
        if ((isset($_POST['user_id']) && (int)$_POST['user_id']>0 && (int)$_POST['user_id']!==$userId) || strtolower((string)$user['role'])==='admin') {
            self::respondVerify(false,'Forbidden request scope.',self::emptyPayload(),403);
        }
        $owned=null;
        try {
            if (!oroconnect_rate_limit_allow('face_verify','user:' . $userId,self::RATE_LIMIT_MAX_PER_MIN,60)) { throw new IdentityUploadException('Too many verification attempts. Please wait and try again.',429); }
            $pdo=static::database(); $revision=FaceVerificationPersistence::revision($pdo,$userId);
            if (VerificationService::findActiveSubmission($pdo,$userId)!==null) { throw new IdentityUploadException('You already have a verification under review. Please wait for barangay staff.',409); }
            try {
                $image=IdentityUploadService::inspect($_FILES['selfie']??[],self::MAX_BYTES);
                $owned=static::storeImage($image,self::UPLOAD_SUBDIR);
            } catch (IdentityUploadException $e) {
                // Failed validation/storage remains a failed attempt; a failed
                // audit transaction instead returns a storage failure below.
                FaceVerificationPersistence::save($pdo,$userId,$revision,(string)$user['verification_status'],null,false,false,0,'failed',$e->getMessage(),'blurry_image');
                throw $e;
            }
            $info=getimagesizefromstring($image['bytes']);
            $weak=strlen($image['bytes'])<70000 || min($info[0],$info[1])<360;
            $liveness=self::readBoolPost('liveness_passed');
            $notes=$weak?'Image passed upload validation but may need closer manual quality review. No automated face or biometric liveness check was performed.'
                :'Image passed upload validation. No automated face or biometric liveness check was performed; queued for manual review.';
            if ($liveness) { $notes.=' The submitted liveness steps are recorded as a user-completed capture check only.'; }
            $logId=FaceVerificationPersistence::save($pdo,$userId,$revision,(string)$user['verification_status'],$owned->reference,$liveness,false,0,'pending',$notes,null);
            $owned->retain();
            self::respondVerify(true,'Verification submitted for review',[
                'face_detected'=>false,'liveness_passed'=>$liveness,'match_confidence'=>0,
                'verification_status'=>'pending','failure_reason'=>null,'verification_log_id'=>$logId],200);
        } catch (IdentityUploadException $e) {
            if ($owned!==null) { $e->cleanupSafe?$owned->discard():$owned->retain(); }
            self::respondVerify(false,$e->getMessage(),self::emptyPayload(),$e->httpStatus);
        } catch (Throwable $e) {
            // Without a confirmed transaction outcome, preserve newly created
            // evidence for reconciliation instead of risking a dangling row.
            if ($owned!==null) { $owned->retain(); }
            error_log('[face] Submission could not be confirmed.');
            self::respondVerify(false,'Could not save verification. Please retry later.',self::emptyPayload(),503);
        }
    }
    public static function queue(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        oroconnect_require_admin();

        $page = max(1, (int) ($_GET['page'] ?? 1));
        $limit = min(100, max(1, (int) ($_GET['limit'] ?? 20)));
        $offset = ($page - 1) * $limit;

        $statusFilter = strtolower(trim((string) ($_GET['status'] ?? '')));
        $allowed = ['pending', 'under_review', 'failed', 'all'];
        if ($statusFilter === '' || $statusFilter === 'all') {
            $statusFilter = 'all';
        }
        if (!in_array($statusFilter, $allowed, true)) {
            jsonResponse(false, 'Invalid status filter.', [], 400);
        }

        $q = trim((string) ($_GET['q'] ?? ''));
        $sort = strtolower(trim((string) ($_GET['sort'] ?? 'newest')));
        $sortAllowed = ['newest', 'lowest_confidence', 'oldest_pending', 'highest_risk', 'highest_priority'];
        if (!in_array($sort, $sortAllowed, true)) {
            jsonResponse(false, 'Invalid sort.', [], 400);
        }

        $riskFilter = strtolower(trim((string) ($_GET['risk'] ?? '')));
        $lowConfOnly = filter_var($_GET['low_confidence_only'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $orderSql = match ($sort) {
            'lowest_confidence' => 'f.match_confidence ASC, f.created_at DESC',
            'oldest_pending' => "CASE WHEN f.verification_status = 'pending' THEN 0 ELSE 1 END ASC, f.created_at ASC",
            'highest_risk' => "FIELD(f.risk_level, 'high_risk', 'medium_risk', 'low_risk'), f.created_at ASC",
            'highest_priority' => 'f.match_confidence ASC, f.created_at ASC',
            default => 'f.created_at DESC',
        };

        $where = ['f.verification_status IN (\'pending\',\'under_review\',\'failed\')'];
        $params = [];

        if ($statusFilter !== 'all') {
            $where = ['f.verification_status = :st'];
            $params[':st'] = $statusFilter;
        }

        if ($q !== '') {
            $where[] = '(u.name LIKE :q_name OR u.email LIKE :q_email)';
            $like = '%' . $q . '%';
            $params[':q_name'] = $like;
            $params[':q_email'] = $like;
        }

        if ($riskFilter === 'high_risk') {
            $where[] = "f.risk_level = 'high_risk'";
        } elseif ($riskFilter === 'low_risk') {
            $where[] = "f.risk_level = 'low_risk'";
        }

        if ($lowConfOnly) {
            $where[] = 'f.match_confidence < 80';
        }

        $whereSql = implode(' AND ', $where);

        try {
            $pdo = getDatabase();

            $countSql = "SELECT COUNT(*) FROM face_verification_logs f
                         LEFT JOIN users u ON u.id = f.user_id
                         WHERE {$whereSql}";
            $cstmt = $pdo->prepare($countSql);
            foreach ($params as $k => $v) {
                $cstmt->bindValue($k, $v);
            }
            $cstmt->execute();
            $total = (int) $cstmt->fetchColumn();

            $sql = "SELECT f.id,
                           f.user_id,
                           u.name AS user_name,
                           u.email AS user_email,
                           f.liveness_passed,
                           f.face_detected,
                           f.match_confidence,
                           f.verification_status,
                           f.masterlist_match_status,
                           f.matched_resident_id,
                           f.masterlist_match_reason,
                           f.failure_reason,
                           f.risk_level,
                           f.verification_notes,
                           f.created_at
                    FROM face_verification_logs f
                    LEFT JOIN users u ON u.id = f.user_id
                    WHERE {$whereSql}
                    ORDER BY {$orderSql}
                    LIMIT :lim OFFSET :off";

            $stmt = $pdo->prepare($sql);
            foreach ($params as $k => $v) {
                $stmt->bindValue($k, $v);
            }
            $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($rows as &$r) {
                $id = (int) ($r['id'] ?? 0);
                $r['selfie_preview_url'] = '/face/selfie/' . $id;
                $r['priority_score'] = VerificationService::computePriorityScore(
                    (int) ($r['match_confidence'] ?? 0),
                    (string) ($r['risk_level'] ?? VerificationService::RISK_MEDIUM),
                    (int) ($r['liveness_passed'] ?? 0) === 1,
                    isset($r['failure_reason']) ? (string) $r['failure_reason'] : null,
                    (string) ($r['created_at'] ?? '')
                );
                unset($r['selfie_path']);
            }
            unset($r);

            if ($sort === 'highest_priority') {
                usort($rows, static fn ($a, $b) => ($b['priority_score'] ?? 0) <=> ($a['priority_score'] ?? 0));
            }

            jsonResponse(true, 'Verification queue loaded.', [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'items' => $rows,
            ]);
        } catch (\Throwable $e) {
            error_log('[Face queue] ' . 'Operation failed.');
            jsonResponse(false, 'Could not load verification queue.', [], 500);
        }
    }

    public static function analytics(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        oroconnect_require_admin();

        try {
            $pdo = getDatabase();
            $total = (int) self::scalar($pdo, 'SELECT COUNT(*) FROM face_verification_logs');

            $verified = (int) self::scalar($pdo, "SELECT COUNT(*) FROM face_verification_logs WHERE verification_status='verified'");
            $failed = (int) self::scalar($pdo, "SELECT COUNT(*) FROM face_verification_logs WHERE verification_status='failed'");
            $pending = (int) self::scalar($pdo, "SELECT COUNT(*) FROM face_verification_logs WHERE verification_status='pending'");
            $underReview = (int) self::scalar($pdo, "SELECT COUNT(*) FROM face_verification_logs WHERE verification_status='under_review'");
            $manualApproved = (int) self::scalar($pdo, "SELECT COUNT(*) FROM face_verification_logs WHERE verification_status='manually_approved'");
            $manualRejected = (int) self::scalar($pdo, "SELECT COUNT(*) FROM face_verification_logs WHERE verification_status='manually_rejected'");
            // DB-RECOVERY-13C.4: automatic masterlist approvals are counted
            // separately and never merged into manual/biometric totals.
            $autoApproved = (int) self::scalar($pdo, "SELECT COUNT(*) FROM face_verification_logs WHERE verification_status='auto_approved'");

            $avgConf = (int) round((float) self::scalar(
                $pdo,
                'SELECT AVG(match_confidence) FROM face_verification_logs WHERE match_confidence > 0'
            ));

            $lowConfRate = $total > 0
                ? round(((int) self::scalar($pdo, 'SELECT COUNT(*) FROM face_verification_logs WHERE match_confidence < 80') / $total) * 100, 2)
                : 0.0;

            $livenessTotal = (int) self::scalar($pdo, 'SELECT COUNT(*) FROM face_verification_logs WHERE liveness_passed IN (0,1)');
            $livenessPass = (int) self::scalar($pdo, 'SELECT COUNT(*) FROM face_verification_logs WHERE liveness_passed = 1');
            $livenessRate = $livenessTotal > 0 ? round(($livenessPass / $livenessTotal) * 100, 2) : 0.0;
            $livenessFailRate = $livenessTotal > 0 ? round(100 - $livenessRate, 2) : 0.0;

            $manualReviewCount = $manualApproved + $manualRejected;
            $pendingQueueCount = $pending + $underReview;

            $avgTurn = (int) round((float) self::scalar(
                $pdo,
                'SELECT AVG(approval_turnaround_minutes) FROM face_verification_logs WHERE approval_turnaround_minutes IS NOT NULL'
            ));

            $trendRows = $pdo->query(
                "SELECT DATE(created_at) AS date, COUNT(*) AS count
                 FROM face_verification_logs
                 WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 13 DAY)
                 GROUP BY DATE(created_at)
                 ORDER BY DATE(created_at) ASC"
            )->fetchAll();

            $manualTrend = $pdo->query(
                "SELECT DATE(reviewed_at) AS date, COUNT(*) AS count
                 FROM face_verification_logs
                 WHERE verification_status = 'manually_approved'
                   AND reviewed_at IS NOT NULL
                   AND reviewed_at >= DATE_SUB(CURDATE(), INTERVAL 13 DAY)
                 GROUP BY DATE(reviewed_at)
                 ORDER BY DATE(reviewed_at) ASC"
            )->fetchAll();

            $statusRows = $pdo->query(
                "SELECT verification_status AS status, COUNT(*) AS count
                 FROM face_verification_logs
                 GROUP BY verification_status"
            )->fetchAll();

            $failureRows = $pdo->query(
                "SELECT failure_reason, COUNT(*) AS count
                 FROM face_verification_logs
                 WHERE failure_reason IS NOT NULL AND failure_reason <> ''
                 GROUP BY failure_reason"
            )->fetchAll();

            $statusDistribution = [];
            foreach ($statusRows as $r) {
                $statusDistribution[(string) ($r['status'] ?? '')] = (int) ($r['count'] ?? 0);
            }

            $failureReasonDistribution = [];
            foreach ($failureRows as $r) {
                $failureReasonDistribution[(string) ($r['failure_reason'] ?? '')] = (int) ($r['count'] ?? 0);
            }

            $avgReview = (int) round((float) self::scalar(
                $pdo,
                "SELECT AVG(approval_turnaround_minutes) FROM face_verification_logs
                 WHERE approval_turnaround_minutes IS NOT NULL
                   AND verification_status IN ('manually_approved','manually_rejected')"
            ));

            $oldestPendingHours = (int) round((float) self::scalar(
                $pdo,
                "SELECT COALESCE(TIMESTAMPDIFF(HOUR, MIN(created_at), NOW()), 0)
                 FROM face_verification_logs
                 WHERE verification_status IN ('pending','under_review')"
            ));

            $approvalsToday = (int) self::scalar(
                $pdo,
                "SELECT COUNT(*) FROM face_verification_logs
                 WHERE verification_status = 'manually_approved'
                   AND DATE(reviewed_at) = CURDATE()"
            );

            $rejectionsToday = (int) self::scalar(
                $pdo,
                "SELECT COUNT(*) FROM face_verification_logs
                 WHERE verification_status = 'manually_rejected'
                   AND DATE(reviewed_at) = CURDATE()"
            );

            $queueAging = $pdo->query(
                "SELECT
                    SUM(CASE WHEN TIMESTAMPDIFF(HOUR, created_at, NOW()) < 6 THEN 1 ELSE 0 END) AS under_6h,
                    SUM(CASE WHEN TIMESTAMPDIFF(HOUR, created_at, NOW()) BETWEEN 6 AND 24 THEN 1 ELSE 0 END) AS h6_24,
                    SUM(CASE WHEN TIMESTAMPDIFF(HOUR, created_at, NOW()) > 24 THEN 1 ELSE 0 END) AS over_24h
                 FROM face_verification_logs
                 WHERE verification_status IN ('pending','under_review')"
            )->fetch(PDO::FETCH_ASSOC) ?: [];

            $riskRows = $pdo->query(
                "SELECT risk_level, COUNT(*) AS count FROM face_verification_logs GROUP BY risk_level"
            )->fetchAll();
            $riskDistribution = [];
            foreach ($riskRows as $r) {
                $riskDistribution[(string) ($r['risk_level'] ?? '')] = (int) ($r['count'] ?? 0);
            }

            jsonResponse(true, 'Verification analytics loaded.', [
                'analytics' => [
                    'total_verifications' => $total,
                    'verified_count' => $verified,
                    'failed_count' => $failed,
                    'pending_count' => $pending,
                    'under_review_count' => $underReview,
                    'manually_approved_count' => $manualApproved,
                    'manually_rejected_count' => $manualRejected,
                    'auto_approved_count' => $autoApproved,
                    'average_confidence' => $avgConf,
                    'low_confidence_rate' => $lowConfRate,
                    'liveness_pass_rate' => $livenessRate,
                    'liveness_failure_rate' => $livenessFailRate,
                    'manual_review_count' => $manualReviewCount,
                    'pending_queue_count' => $pendingQueueCount,
                    'average_turnaround_minutes' => $avgTurn,
                    'average_review_time_minutes' => $avgReview,
                    'oldest_pending_hours' => $oldestPendingHours,
                    'approvals_today' => $approvalsToday,
                    'rejections_today' => $rejectionsToday,
                    'average_approval_turnaround_minutes' => $avgReview,
                    'queue_aging' => $queueAging,
                    'risk_distribution' => $riskDistribution,
                    'daily_trend' => $trendRows,
                    'manual_approval_trend' => $manualTrend,
                    'status_distribution' => $statusDistribution,
                    'failure_reason_distribution' => $failureReasonDistribution,
                ],
            ]);
        } catch (\Throwable $e) {
            error_log('[Face analytics] ' . 'Operation failed.');
            jsonResponse(false, 'Could not load verification analytics.', [], 500);
        }
    }

    public static function recent(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        oroconnect_require_admin();

        try {
            $pdo = getDatabase();
            $stmt = $pdo->query(
                "SELECT f.id,
                        f.user_id,
                        u.name AS user_name,
                        u.email AS user_email,
                        r.address AS resident_address,
                        r.purok AS resident_purok,
                        f.government_id_type,
                        f.liveness_passed,
                        f.face_detected,
                        f.match_confidence,
                        f.verification_status,
                        f.masterlist_match_status,
                        f.matched_resident_id,
                        f.masterlist_match_reason,
                        mr.first_name AS matched_first_name,
                        mr.middle_name AS matched_middle_name,
                        mr.last_name AS matched_last_name,
                        mr.suffix AS matched_suffix,
                        mr.birthdate AS matched_birthdate,
                        mr.purok AS matched_purok,
                        mr.address AS matched_address,
                        mr.user_id AS matched_user_id,
                        mr.masterlist_status AS matched_masterlist_status,
                        mr.record_source AS matched_record_source,
                        f.failure_reason,
                        f.risk_level,
                        f.verification_notes,
                        f.reviewed_at,
                        f.review_notes,
                        f.approval_turnaround_minutes,
                        ru.name AS reviewer_name,
                        f.created_at
                 FROM face_verification_logs f
                 LEFT JOIN users u ON u.id = f.user_id
                 LEFT JOIN residents r ON r.user_id = f.user_id
                 LEFT JOIN residents mr ON mr.id = f.matched_resident_id
                 LEFT JOIN users ru ON ru.id = f.reviewed_by
                 ORDER BY f.created_at DESC
                 LIMIT 50"
            );
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as &$r) {
                $id = (int) ($r['id'] ?? 0);
                $r['selfie_preview_url'] = '/face/selfie/' . $id;
            }
            unset($r);

            jsonResponse(true, 'Recent verifications loaded.', [
                'verifications' => $rows,
            ]);
        } catch (\Throwable $e) {
            error_log('[Face recent] ' . 'Operation failed.');
            jsonResponse(false, 'Could not load recent verifications.', [], 500);
        }
    }

    public static function detail(int $id): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        if ($id < 1) {
            jsonResponse(false, 'Invalid id.', [], 400);
        }
        oroconnect_require_admin();

        try {
            $pdo = getDatabase();
            $stmt = $pdo->prepare(
                "SELECT f.id,
                        f.user_id,
                        u.name AS user_name,
                        u.email AS user_email,
                        r.address AS resident_address,
                        r.purok AS resident_purok,
                        f.government_id_type,
                        f.liveness_passed,
                        f.face_detected,
                        f.match_confidence,
                        f.verification_status,
                        f.masterlist_match_status,
                        f.matched_resident_id,
                        f.masterlist_match_reason,
                        mr.first_name AS matched_first_name,
                        mr.middle_name AS matched_middle_name,
                        mr.last_name AS matched_last_name,
                        mr.suffix AS matched_suffix,
                        mr.birthdate AS matched_birthdate,
                        mr.purok AS matched_purok,
                        mr.address AS matched_address,
                        mr.user_id AS matched_user_id,
                        mr.masterlist_status AS matched_masterlist_status,
                        mr.record_source AS matched_record_source,
                        f.failure_reason,
                        f.verification_notes,
                        f.ocr_data_json,
                        f.reviewed_by,
                        f.reviewed_at,
                        f.review_notes,
                        f.approval_turnaround_minutes,
                        ru.name AS reviewer_name,
                        ru.email AS reviewer_email,
                        u.verification_status AS account_verification_status,
                        f.created_at
                 FROM face_verification_logs f
                 LEFT JOIN users u ON u.id = f.user_id
                 LEFT JOIN residents r ON r.user_id = f.user_id
                 LEFT JOIN residents mr ON mr.id = f.matched_resident_id
                 LEFT JOIN users ru ON ru.id = f.reviewed_by
                 WHERE f.id = :id
                 LIMIT 1"
            );
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                jsonResponse(false, 'Verification log not found.', [], 404);
            }
            $registrationSubmission = RegistrationSubmissionService::getForVerificationLog($pdo, $id);

            $row['selfie_preview_url'] = '/face/selfie/' . $id;
            $row['government_id_preview_url'] = '/face/id-image/' . $id;
            $registrationOcr = json_decode((string) ($row['ocr_data_json'] ?? ''), true);
            unset($row['ocr_data_json']);

            $uid = (int) ($row['user_id'] ?? 0);
            $latestOcr = null;
            if ($uid > 0) {
                try {
                    require_once __DIR__ . '/../helpers/OcrLogsSchema.php';
                    OcrLogsSchema::ensure($pdo);
                    $ocrStmt = $pdo->prepare(
                        'SELECT id, id_type, extracted_name, extracted_address, extracted_birthdate,
                                extracted_id_number, confidence, status, image_path, created_at
                         FROM ocr_logs
                         WHERE user_id = :uid AND status = \'success\'
                         ORDER BY created_at DESC
                         LIMIT 1'
                    );
                    $ocrStmt->execute([':uid' => $uid]);
                    $latestOcr = $ocrStmt->fetch(PDO::FETCH_ASSOC) ?: null;
                } catch (\Throwable $e) {
                    error_log('[Face detail OCR] ' . 'Operation failed.');
                }

                $timelineStmt = $pdo->prepare(
                    'SELECT id, event_type, event_title, event_description, created_at
                     FROM verification_timelines
                     WHERE verification_log_id = :id OR user_id = :uid
                     ORDER BY created_at ASC, id ASC
                     LIMIT 50'
                );
                $timelineStmt->execute([':id' => $id, ':uid' => $uid]);
            } else {
                $timelineStmt = $pdo->prepare(
                    'SELECT id, event_type, event_title, event_description, created_at
                     FROM verification_timelines
                     WHERE verification_log_id = :id
                     ORDER BY created_at ASC, id ASC
                     LIMIT 50'
                );
                $timelineStmt->execute([':id' => $id]);
            }
            $timeline = $timelineStmt->fetchAll(PDO::FETCH_ASSOC);

            $auditStmt = $pdo->prepare(
                'SELECT vrl.id, vrl.action, vrl.previous_status, vrl.new_status, vrl.notes, vrl.created_at,
                        u.name AS admin_name
                 FROM verification_review_logs vrl
                 LEFT JOIN users u ON u.id = vrl.admin_id
                 WHERE vrl.verification_log_id = :id
                 ORDER BY vrl.created_at ASC'
            );
            $auditStmt->execute([':id' => $id]);
            $reviewAudit = $auditStmt->fetchAll(PDO::FETCH_ASSOC);

            jsonResponse(true, 'Verification log loaded.', [
                'verification' => $row,
                'registration_submission' => $registrationSubmission,
                'latest_ocr' => $latestOcr ?: (is_array($registrationOcr) ? [
                    'id_type' => $row['government_id_type'] ?? null,
                    'extracted_name' => $registrationOcr['full_name'] ?? null,
                    'extracted_address' => $registrationOcr['address'] ?? null,
                    'extracted_birthdate' => $registrationOcr['birthdate'] ?? null,
                    'extracted_id_number' => $registrationOcr['id_number'] ?? null,
                    'confidence' => null,
                ] : null),
                'timeline' => $timeline,
                'review_audit' => $reviewAudit,
            ]);
        } catch (\Throwable $e) {
            oroconnect_log_controller_exception($e, 'GET /face/detail/' . $id);
            jsonResponse(false, 'Could not load verification log.', [], 500);
        }
    }

    public static function serveSelfie(int $id): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        if ($id < 1) {
            jsonResponse(false, 'Invalid id.', [], 400);
        }
        $requester = oroconnect_current_user();
        if ($requester === null) {
            jsonResponse(false, 'Unauthorized.', [], 401);
        }
        $requesterId = (int) $requester['id'];
        $isAdmin = strtolower((string) ($requester['role'] ?? '')) === 'admin';

        try {
            $pdo = getDatabase();
            $stmt = $pdo->prepare(
                'SELECT selfie_path, user_id FROM face_verification_logs WHERE id = :id LIMIT 1'
            );
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                jsonResponse(false, 'Verification log not found.', [], 404);
            }

            $ownerId = (int) ($row['user_id'] ?? 0);
            if (!$isAdmin && ($requesterId < 1 || $requesterId !== $ownerId)) {
                jsonResponse(false, 'Forbidden.', [], 403);
            }
            $rel = (string) ($row['selfie_path'] ?? '');
            if ($rel === '') {
                jsonResponse(false, 'No selfie on file for this log.', [], 404);
            }

            $image = IdentityUploadService::resolve($rel,self::UPLOAD_SUBDIR);
            if ($image === null) {
                jsonResponse(false, 'Selfie file missing.', [], 404);
            }
            header('Content-Type: ' . $image['mime']);
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: private, no-store');
            readfile($image['path']);
            exit;
        } catch (\Throwable $e) {
            error_log('[Face selfie] ' . 'Operation failed.');
            jsonResponse(false, 'Could not load selfie.', [], 500);
        }
    }

    public static function serveGovernmentId(int $id): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        if ($id < 1) {
            jsonResponse(false, 'Invalid id.', [], 400);
        }
        oroconnect_require_admin();

        try {
            $pdo = getDatabase();
            $stmt = $pdo->prepare('SELECT government_id_path FROM face_verification_logs WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $id]);
            $path = (string) ($stmt->fetchColumn() ?: '');
            if ($path === '') {
                jsonResponse(false, 'No government ID on file for this log.', [], 404);
            }
            $image = IdentityUploadService::resolve($path,self::ID_UPLOAD_SUBDIR);
            if ($image === null) {
                jsonResponse(false, 'Government ID file missing.', [], 404);
            }
            header('Content-Type: ' . $image['mime']);
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: private, no-store');
            readfile($image['path']);
            exit;
        } catch (Throwable $e) {
            error_log('[Face government ID] ' . 'Operation failed.');
            jsonResponse(false, 'Could not load government ID.', [], 500);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function emptyPayload(): array
    {
        return [
            'face_detected' => false,
            'liveness_passed' => false,
            'match_confidence' => 0,
            'verification_status' => 'failed',
            'failure_reason' => null,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function respondVerify(bool $success, string $message, array $data, int $httpCode): void
    {
        if (!array_key_exists('failure_reason', $data)) {
            $data['failure_reason'] = null;
        }

        http_response_code($httpCode);
        header('Cache-Control: no-store');
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(
            [
                'success' => $success,
                'message' => $message,
                'data' => $data,
            ],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        exit;
    }

    private static function readBoolPost(string $key): bool
    {
        if (!isset($_POST[$key])) {
            return false;
        }
        $v = strtolower(trim((string) $_POST[$key]));

        return in_array($v, ['1', 'true', 'yes', 'on'], true);
    }

    private static function scalar(PDO $pdo, string $sql)
    {
        $stmt = $pdo->query($sql);

        return $stmt ? $stmt->fetchColumn() : null;
    }
}
