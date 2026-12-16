<?php
/** Complaint workflow and authorized evidence access. */
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/admin.php';
require_once __DIR__ . '/../helpers/session.php';
require_once __DIR__ . '/../services/ResidentNotificationService.php';
require_once __DIR__ . '/../services/ComplaintWorkflowService.php';
class ComplaintController
{
    private static function input(): array { $json=json_decode(file_get_contents('php://input')?:'',true); return is_array($json)?array_merge($_POST,$json):$_POST; }
    private static function assertSessionOwnsUser(int $id): void { oroconnect_assert_session_owns_user($id); }
    private static function method(string $method): void { if ($_SERVER['REQUEST_METHOD']!==$method) jsonResponse(false,'Method not allowed.',[],405); }
    private static function send(callable $work,string $message): void {
        try { jsonResponse(true,$message,$work()); }
        catch (ComplaintWorkflowException $e) { jsonResponse(false,$e->getMessage(),$e->data,$e->httpStatus); }
        catch (Throwable $e) { error_log('[complaint] Operation failed.'); jsonResponse(false,'Could not complete this complaint operation. Please retry.',[],503); }
    }
    public static function createComplaint(): void {
        self::method('POST'); $actor=oroconnect_require_session_user_id(); $input=self::input();
        if ((int)($_SERVER['CONTENT_LENGTH']??0)>7*1024*1024) jsonResponse(false,'Photo request exceeds upload limits.',[],413);
        self::send(static function() use($actor,$input): array {
            if (array_diff(array_keys($_FILES),['image'])) throw new ComplaintWorkflowException('Attach one image using the image field.');
            $result=ComplaintWorkflowService::create(getDatabase(),$actor,$input,$_FILES['image']??null);
            if (!$result['replayed']) ResidentNotificationService::notify($actor,'Complaint submitted','Your ' . $result['complaint']['category'] . ' complaint has been submitted for review.',true,false,'complaint_submitted');
            return $result;
        },'Complaint submitted.');
    }
    public static function getAllComplaints(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            jsonResponse(false, 'Method not allowed', [],405);
        }

        oroconnect_require_admin();

        try {
            $pdo = getDatabase();
            $stmt = $pdo->query(
                "SELECT c.id,
                        c.user_id,
                        c.resident_id,
                        c.request_source,
                        c.created_by,
                        c.category,
                        c.complaint_text,
                        c.image,
                        c.status,
                        c.response,
                        c.created_at,
                        c.updated_at,
                        u.name AS user_name,
                        u.email AS user_email,
                        r.resident_code AS resident_code,
                        r.purok AS resident_purok,
                        r.address AS resident_address,
                        NULLIF(TRIM(CONCAT_WS(' ', r.first_name, r.middle_name, r.last_name, r.suffix)), '') AS resident_name,
                        cu.name AS created_by_name
                 FROM complaints c
                 LEFT JOIN users u ON u.id = c.user_id
                 LEFT JOIN residents r ON r.id = c.resident_id
                 LEFT JOIN users cu ON cu.id = c.created_by
                 ORDER BY c.created_at DESC, c.id DESC"
            );
            $rows = ComplaintWorkflowService::rows($pdo,static function() use($stmt): array { $stmt->execute(); return $stmt->fetchAll(\PDO::FETCH_ASSOC); });

            jsonResponse(true, 'Complaints loaded.', [
                'complaints' => $rows,
            ]);
        } catch (\PDOException $e) {
            jsonResponse(false, 'Could not load complaints.', [],503);
        }
    }

    /**
     * GET /admin/residents/{resident_id}/complaints (admin) — resident-scoped history.
     */
    public static function getResidentComplaints(int $residentId): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        oroconnect_require_admin();
        if ($residentId < 1) {
            jsonResponse(false, 'A valid numeric resident_id is required.', [], 422);
        }
        try {
            $pdo = getDatabase();
            $exists = $pdo->prepare('SELECT 1 FROM residents WHERE id = :id LIMIT 1');
            $exists->execute([':id' => $residentId]);
            if (!$exists->fetchColumn()) {
                jsonResponse(false, 'Resident not found.', [], 404);
            }

            $stmt = $pdo->prepare(
                'SELECT id, user_id, resident_id, request_source, created_by, category, complaint_text, image, status, response, created_at, updated_at
                 FROM complaints
                 WHERE resident_id = :resident_id
                 ORDER BY created_at DESC, id DESC'
            );
            $stmt->execute([':resident_id' => $residentId]);

            jsonResponse(true, 'Resident complaint history loaded.', [
                'complaints' => ComplaintWorkflowService::rows($pdo,static function() use($stmt,$residentId): array { $stmt->execute([':resident_id'=>$residentId]); return $stmt->fetchAll(\PDO::FETCH_ASSOC); }),
            ]);
        } catch (\PDOException $e) {
            jsonResponse(false, 'Database error.', [], 500);
        }
    }

    /**
     * GET /complaint/user/{id}
     */
    public static function getUserComplaints(int $userId): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            jsonResponse(false, 'Method not allowed', [],405);
        }

        if ($userId < 1) {
            jsonResponse(false, 'Invalid user id.', []);
        }

        self::assertSessionOwnsUser($userId);

        try {
            $pdo = getDatabase();
            $stmt = $pdo->prepare(
                'SELECT id, user_id, resident_id, request_source, created_by, category, complaint_text, image, status, response, created_at, updated_at
                 FROM complaints
                 WHERE user_id = :uid
                 ORDER BY created_at DESC, id DESC'
            );
            $stmt->execute([':uid' => $userId]);
            $rows = ComplaintWorkflowService::rows($pdo,static function() use($stmt,$userId): array { $stmt->execute([':uid'=>$userId]); return $stmt->fetchAll(\PDO::FETCH_ASSOC); });

            jsonResponse(true, 'Complaints loaded.', [
                'complaints' => $rows,
            ]);
        } catch (\PDOException $e) {
            jsonResponse(false, 'Could not load complaints.', [],503);
        }
    }


    private static function mutate(bool $responseAction): void {
        self::method('POST'); $admin=oroconnect_require_admin(); $input=self::input();
        self::send(static function() use($admin,$input,$responseAction): array {
            $result=ComplaintWorkflowService::update(getDatabase(),(int)$admin['id'],$input,$responseAction); $row=$result['complaint'];
            if (!$result['replayed']) ResidentNotificationService::notify((int)$row['user_id'],$responseAction?'Complaint response received':'Complaint update',
                $responseAction?'Barangay staff responded to your ' . $row['category'] . ' complaint. Open the app to read the response.':'Your ' . $row['category'] . ' complaint is now ' . $row['status'] . '.',true,false,$responseAction?'complaint_response':'complaint_status');
            return $result;
        },$responseAction?'Response saved.':'Complaint status saved.');
    }
    public static function updateStatus(): void { self::mutate(false); }
    public static function respond(): void { self::mutate(true); }
    public static function serveImage(int $id): void {
        self::method('GET'); $requester=oroconnect_current_user();
        if (!$requester) jsonResponse(false,'Unauthorized.',[],401);
        try {
            $s=getDatabase()->prepare('SELECT user_id,image FROM complaints WHERE id=:id'); $s->execute(['id'=>$id]); $row=$s->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new ComplaintWorkflowException('Complaint not found.',404);
            if ($requester['role']!=='admin' && (int)$requester['id']!==(int)$row['user_id']) throw new ComplaintWorkflowException('Forbidden.',403);
            if (empty($row['image'])) throw new ComplaintWorkflowException('No evidence is available.',404);
            $file=ComplaintEvidenceService::resolve($row['image']);
            header('Content-Type: ' . $file['mime']); header('Cache-Control: private, no-store, max-age=0'); header('Pragma: no-cache');
            header('X-Content-Type-Options: nosniff'); header("Content-Security-Policy: default-src 'none'; sandbox");
            header('Content-Disposition: inline; filename="complaint-evidence.' . ($file['mime']==='image/png'?'png':'jpg') . '"');
            header('Content-Length: ' . filesize($file['path'])); readfile($file['path']); exit;
        } catch (ComplaintWorkflowException $e) { jsonResponse(false,$e->getMessage(),[],$e->httpStatus); }
        catch (Throwable $e) { error_log('[complaint-evidence] Read failed.'); jsonResponse(false,'Could not load evidence.',[],503); }
    }
}
