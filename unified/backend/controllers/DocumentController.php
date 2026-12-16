<?php
/**
 * OROCONNECT - Document request system (residents + admin).
 *
 * Endpoints:
 *   POST /document/create           — resident: submit request (status pending)
 *   GET  /document/user/{id}       — resident: list own requests
 *   GET  /documents                — admin: all requests + user name/email
 *   POST /document/update-status   — admin: change status using the existing lifecycle
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/exception.php';
require_once __DIR__ . '/../helpers/admin.php';
require_once __DIR__ . '/../helpers/verification.php';
require_once __DIR__ . '/../services/MailService.php';
require_once __DIR__ . '/../services/ResidentNotificationService.php';
require_once __DIR__ . '/../services/TemplatePreviewService.php';
require_once __DIR__ . '/../services/DocumentPrintPolicy.php';
require_once __DIR__ . '/../services/DocumentQueueService.php';
require_once __DIR__ . '/../services/DocumentRequestCatalog.php';
require_once __DIR__ . '/../services/DocumentWorkflowService.php';
require_once __DIR__ . '/../services/RegistrationIntakeJson.php';

class DocumentController
{
    private static function generationRow(PDO $db,int $id,array $row):array
    {
        $service=DocumentComplianceService::forRuntime($db);
        return $service===null?$row:array_replace($row,$service->generationFields($id));
    }
    private static function authorizePrint(PDO $db,int $id,string $template):void
    {
        require_once __DIR__.'/../services/DocumentPdfWorkflow.php';
        try{
            if(DocumentPdfWorkflow::hasRetainedPdf($db,$id)||DocumentPdfWorkflow::forRuntime($db)!==null)jsonResponse(false,'Use the retained PDF review workflow. Dynamic legacy generation is disabled for these requests.',[],409);
            $service=DocumentComplianceService::forRuntime($db);if($service)$service->authorizePrint((int)oroconnect_require_admin()['id'],$id,$template);
        }
        catch(DocumentWorkflowException $e){jsonResponse(false,$e->getMessage(),$e->data,$e->httpStatus);}
    }
    public static function getStatusHistory(): void { self::statusHistoryResponse(false); }
    public static function getAdminStatusHistory(): void { self::statusHistoryResponse(true); }

    private static function statusHistoryResponse(bool $administrator): void
    {
        if (($_SERVER['REQUEST_METHOD']??'GET')!=='GET') jsonResponse(false,'Method not allowed.',[],405);
        $actorId=$administrator ? (int)oroconnect_require_admin()['id'] : self::requireSessionUserId();
        $id=filter_var($_GET['request_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if ($id===false) jsonResponse(false,'A valid request_id is required.',[],422);
        try {
            $result=DocumentWorkflowService::statusHistory(getDatabase(),$actorId,$id,$administrator);
        } catch (DocumentWorkflowException $e) {
            jsonResponse(false,$e->getMessage(),[],$e->httpStatus);
        } catch (Throwable $e) {
            error_log('[Document history] Read failed.');
            jsonResponse(false,'Could not load document status history. Please try again.',[],503);
        }
        jsonResponse(true,'Document status history loaded.',$result);
    }

    /** @return array<string, mixed> */
    private static function input(string $operation='document_create'): array
    {
        $raw=file_get_contents('php://input',false,null,0,RegistrationIntakeJson::MAX_BYTES+1);
        $v=RegistrationIntakeJson::decode($raw===false?'':$raw,$operation,$_SERVER['CONTENT_TYPE']??'');
        if(!$v['valid'])jsonResponse(false,'Invalid document request.',['code'=>$v['code'],'errors'=>$v['errors']],$v['http_status']);
        return (array)$v['data'];
    }

    /**
     * Active document types with real DB ids when available.
     *
     * @return array<int, array{id:int,name:string}>
     */
    private static function activeDocumentTypeRows(\PDO $pdo): array
    {
        $rows=$pdo->query('SELECT id, name FROM document_types WHERE is_active=1 ORDER BY name ASC')->fetchAll(\PDO::FETCH_ASSOC);
        return array_values(array_filter($rows,static fn(array $row): bool=>DocumentRequestCatalog::isRequestable((string)$row['name'])));
    }

    /**
     * Resolve document_type / document_type_id to the canonical DB name.
     *
     * Accepts:
     * - exact or case-insensitive name in document_type
     * - numeric id in document_type or document_type_id
     *
     * @param array<string, mixed> $input
     * @return array{ok:bool,name:?string,errors:array<int,string>,allowed:array<int,string>}
     */
    private static function resolveDocumentType(\PDO $pdo, array $input): array
    {
        if (isset($input['document_type']) && !is_string($input['document_type']) && !is_int($input['document_type'])) {
            throw new DocumentWorkflowException('Enter a valid document type.');
        }
        if (isset($input['document_type_id']) && filter_var($input['document_type_id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])===false) {
            throw new DocumentWorkflowException('Enter a valid document type identifier.');
        }
        $rows = self::activeDocumentTypeRows($pdo);
        $allowed = array_values(array_map(static fn (array $r): string => $r['name'], $rows));
        $rawType = trim((string) ($input['document_type'] ?? ''));
        $typeId = isset($input['document_type_id']) ? (int) $input['document_type_id'] : 0;

        if ($typeId < 1 && $rawType !== '' && ctype_digit($rawType)) {
            $typeId = (int) $rawType;
        }

        if ($typeId > 0) {
            foreach ($rows as $row) {
                if ((int)$row['id'] === $typeId) {
                    return ['ok' => true, 'name' => $row['name'], 'errors' => [], 'allowed' => $allowed];
                }
            }
            return [
                'ok' => false,
                'name' => null,
                'errors' => ["document_type_id {$typeId} is not an active document type."],
                'allowed' => $allowed,
            ];
        }

        if ($rawType === '') {
            return [
                'ok' => false,
                'name' => null,
                'errors' => ['document_type or document_type_id is required.'],
                'allowed' => $allowed,
            ];
        }

        foreach ($rows as $row) {
            if (strcasecmp($row['name'], $rawType) === 0) {
                return ['ok' => true, 'name' => $row['name'], 'errors' => [], 'allowed' => $allowed];
            }
        }

        return [
            'ok' => false,
            'name' => null,
            'errors' => ["Invalid document_type \"{$rawType}\". Use an allowed name or document_type_id."],
            'allowed' => $allowed,
        ];
    }

    private static function requireSessionUserId(): int
    {
        return oroconnect_require_session_user_id();
    }

    private static function isBusinessClearance(string $documentType): bool
    {
        return strcasecmp(trim($documentType), 'Barangay Business Clearance') === 0;
    }

    /** @return array{values:array<string,string>,errors:array<int,string>} */
    private static function businessClearanceDetails(array $input, bool $required): array
    {
        if (!$required) { return ['values'=>[], 'errors'=>[]]; }
        foreach (['application_type','business_name','business_location','owner_manager','postal_address'] as $field) {
            if (isset($input[$field]) && !is_string($input[$field])) {
                return ['values'=>[], 'errors'=>[$field . ' must be text.']];
            }
        }
        $values = [
            'application_type' => strtolower(trim((string) ($input['application_type'] ?? ''))),
            'business_name' => trim((string) ($input['business_name'] ?? '')),
            'business_location' => trim((string) ($input['business_location'] ?? '')),
            'owner_manager' => trim((string) ($input['owner_manager'] ?? '')),
            'postal_address' => trim((string) ($input['postal_address'] ?? '')),
        ];
        if (!$required) {
            return ['values' => $values, 'errors' => []];
        }

        $errors = [];
        if (!in_array($values['application_type'], ['new', 'renewal'], true)) {
            $errors[] = 'application_type must be new or renewal.';
        }
        foreach (['business_name', 'business_location', 'owner_manager', 'postal_address'] as $field) {
            if ($values[$field] === '') {
                $errors[] = $field . ' is required.';
            }
        }
        $limits = [
            'business_name' => 255,
            'business_location' => 500,
            'owner_manager' => 255,
            'postal_address' => 500,
        ];
        foreach ($limits as $field => $max) {
            if (mb_strlen($values[$field]) > $max) {
                $errors[] = $field . " must be {$max} characters or fewer.";
            }
        }
        return ['values' => $values, 'errors' => $errors];
    }

    private static function updateStatusInternal(int $id, string $status, mixed $adminNotes, mixed $expected = null): void
    {
        if ($_SERVER['REQUEST_METHOD']!=='POST') { jsonResponse(false,'Method not allowed.',[],405); }
        $admin=oroconnect_require_admin();
        try {
            if (!is_string($adminNotes)) { throw new DocumentWorkflowException('Admin notes must be text.'); }
            $adminNotes=trim($adminNotes);
            $pdo=getDatabase();
            $result=DocumentWorkflowService::updateStatus($pdo,(int)$admin['id'],$id,$status,$expected,$adminNotes);
            $request=$result['request'];
            require_once __DIR__.'/../services/CommittedServiceSmsDispatch.php';
            if($status!=='ready_for_pickup')CommittedServiceSmsDispatch::document($pdo,(int)$admin['id'],$id);
            $pickupNotice=null;
            if($status==='ready_for_pickup'&&DocumentComplianceService::forRuntime($pdo)!==null){
                require_once __DIR__.'/../services/DocumentPickupNotification.php';
                try{$pickupNotice=DocumentPickupNotification::dispatch($pdo,(int)$admin['id'],$id,SMSService::documentPickupSender());}
                catch(Throwable){$pickupNotice=['status'=>'dispatch_uncertain_do_not_resend'];error_log('[Document pickup] Reconcile retained dispatch evidence.');}
            }
            if (!$result['replayed'] && !empty($request['user_id']) && $status!=='ready_for_pickup') {
                try {
                    $s=$pdo->prepare('SELECT name,email FROM users WHERE id=:id');
                    $s->execute(['id'=>$request['user_id']]); $recipient=$s->fetch(PDO::FETCH_ASSOC);
                    if ($recipient) {
                        MailService::sendDocumentStatusEmail((string)$recipient['email'],(string)$recipient['name'],(string)$request['document_type'],$status,(int)$request['user_id']);
                    }
                    $message=$status==='ready_for_pickup'
                        ? 'Your ' . $request['document_type'] . ' is ready for pickup at the barangay office.'
                        : ($status==='released' ? 'Your ' . $request['document_type'] . ' has been released.'
                        : 'Your ' . $request['document_type'] . ' request is now ' . str_replace('_',' ',$status) . '.');
                    ResidentNotificationService::notify((int)$request['user_id'],'Document request update',$message,false,in_array($status,['ready_for_pickup','released','rejected'],true),'document_status');
                } catch (Throwable $e) { error_log('[Document status] Post-commit notification failed.'); }
            }
            jsonResponse(true,$result['replayed']?'Status already set.':'Status updated.',['id'=>$id,'status'=>$request['status'],'replayed'=>$result['replayed'],'pickup_notification'=>$pickupNotice]);
        } catch (DocumentWorkflowException $e) { jsonResponse(false,$e->getMessage(),$e->data,$e->httpStatus); }
        catch (Throwable $e) { error_log('[Document status] Mutation failed.'); jsonResponse(false,'Could not update this request. Please try again.',[],503); }
    }
    public static function submitRequest(): void
    {
        if ($_SERVER['REQUEST_METHOD']!=='POST') { jsonResponse(false,'Method not allowed.',[],405); }
        $sessionUserId=self::requireSessionUserId();
        oroconnect_require_verified_user();
        oroconnect_require_full_identity_assurance();
        $input=self::input();
        $userId=filter_var($input['user_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if ($userId===false) { jsonValidationFailed('A valid user_id is required.'); }
        if (!DocumentWorkflowService::residentOwnsSubmission($sessionUserId,$userId)) { jsonResponse(false,'Cannot submit request for another user.',[],403); }
        $purposeCode=$input['purpose_code']??null;
        $customPurpose=$input['custom_purpose']??null;
        if (($purposeCode!==null && !is_string($purposeCode)) || ($customPurpose!==null && !is_string($customPurpose))) {
            jsonValidationFailed('Purpose selection and custom purpose must be text.');
        }
        if ((isset($input['document_type']) && !is_scalar($input['document_type'])) || (isset($input['document_type_id']) && !is_scalar($input['document_type_id']))) { jsonValidationFailed('Enter a valid document type.'); }
        try {
            $pdo=getDatabase(); $resolved=self::resolveDocumentType($pdo,$input);
            if (!$resolved['ok'] || $resolved['name']===null) { jsonValidationFailed('Invalid document_type.',$resolved['errors'],['allowed_document_types'=>$resolved['allowed']]); }
            $purposeResult=DocumentRequestCatalog::resolvePurpose($resolved['name'],$purposeCode,$customPurpose);
            if (!$purposeResult['ok'] || $purposeResult['purpose']===null) { jsonValidationFailed($purposeResult['error']??'Select a supported purpose.'); }
            $business=self::businessClearanceDetails($input,self::isBusinessClearance($resolved['name']));
            if ($business['errors']!==[]) { jsonValidationFailed('Business Clearance details are required.',$business['errors']); }
            $result=DocumentWorkflowService::create($pdo,$sessionUserId,$userId,null,$resolved['name'],$purposeResult['purpose'],$business['values'],'online',$input['request_key']??null,$purposeCode,$customPurpose,$input['expected_fee_version']??null,$input['expected_policy_sha256']??null);
            require_once __DIR__.'/../services/CommittedServiceSmsDispatch.php';
            CommittedServiceSmsDispatch::document($pdo,$sessionUserId,(int)$result['request']['id']);
            if (DocumentWorkflowService::shouldNotifySubmission($result,$userId)) { ResidentNotificationService::notify($userId,'Document request submitted','Your ' . $resolved['name'] . ' request has been submitted.',true,false,'document_submitted'); }
            jsonResponse(true,$result['replayed']?'Your existing document request was found.':'Document request submitted.',$result);
        } catch (DocumentWorkflowException $e) { jsonResponse(false,$e->getMessage(),$e->data,$e->httpStatus); }
        catch (Throwable $e) { error_log('[Document create] Mutation failed.'); jsonResponse(false,'Could not submit this request. Please try again.',[],503); }
    }
    /**
     * POST /admin/document-request/create
     * Creates a document request for an existing active resident, with or without an account.
     */
    public static function createWalkInRequest(): void
    {
        if ($_SERVER['REQUEST_METHOD']!=='POST') { jsonResponse(false,'Method not allowed.',[],405); }
        $admin=oroconnect_require_admin(); $input=self::input();
        $residentId=filter_var($input['resident_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $purposeCode=$input['purpose_code']??null;
        $customPurpose=$input['custom_purpose']??null;
        if ($residentId===false) { jsonValidationFailed('A valid resident is required.'); }
        if (($purposeCode!==null && !is_string($purposeCode)) || ($customPurpose!==null && !is_string($customPurpose))) {
            jsonValidationFailed('Purpose selection and custom purpose must be text.');
        }
        try {
            $pdo=getDatabase(); $resolved=self::resolveDocumentType($pdo,$input);
            if (!$resolved['ok'] || $resolved['name']===null) { jsonValidationFailed('Invalid document_type.',$resolved['errors'],['allowed_document_types'=>$resolved['allowed']]); }
            $purposeResult=DocumentRequestCatalog::resolvePurpose($resolved['name'],$purposeCode,$customPurpose);
            if (!$purposeResult['ok'] || $purposeResult['purpose']===null) { jsonValidationFailed($purposeResult['error']??'Select a supported purpose.'); }
            $business=self::businessClearanceDetails($input,self::isBusinessClearance($resolved['name']));
            if ($business['errors']!==[]) { jsonValidationFailed('Business Clearance details are required.',$business['errors']); }
            $result=DocumentWorkflowService::create($pdo,(int)$admin['id'],0,$residentId,$resolved['name'],$purposeResult['purpose'],$business['values'],'walk_in',$input['request_key']??null,$purposeCode,$customPurpose,$input['expected_fee_version']??null,$input['expected_policy_sha256']??null);
            require_once __DIR__.'/../services/CommittedServiceSmsDispatch.php';
            CommittedServiceSmsDispatch::document($pdo,(int)$admin['id'],(int)$result['request']['id']);
            $notificationUserId=$result['request']['user_id']??null;
            if (DocumentWorkflowService::shouldNotifySubmission($result,$notificationUserId)) { ResidentNotificationService::notify((int)$notificationUserId,'Document request submitted','A walk-in ' . $resolved['name'] . ' request has been submitted.',true,false,'document_submitted'); }
            jsonResponse(true,$result['replayed']?'The existing walk-in request was found.':'Walk-in document request created.',$result);
        } catch (DocumentWorkflowException $e) { jsonResponse(false,$e->getMessage(),$e->data,$e->httpStatus); }
        catch (Throwable $e) { error_log('[Document walk-in] Mutation failed.'); jsonResponse(false,'Could not submit this request. Please try again.',[],503); }
    }
    public static function getMyRequests(int $userId): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            jsonResponse(false, 'Method not allowed', []);
        }
        $sessionUserId = self::requireSessionUserId();
        if ($userId < 1 || $sessionUserId !== $userId) {
            jsonResponse(false, 'Forbidden request scope.', [], 403);
        }
        try {
            $pdo = getDatabase();
            $stmt = $pdo->prepare(
                'SELECT id, user_id, resident_id, request_source, created_by, document_type, purpose, status, admin_notes, created_at, updated_at, processed_at
                 FROM document_requests WHERE user_id = :user_id ORDER BY created_at DESC'
            );
            $stmt->execute([':user_id' => $userId]);
            jsonResponse(true, 'Requests loaded.', ['requests' => $stmt->fetchAll()]);
        } catch (PDOException $e) {
            jsonResponse(false, 'Database error. Please try again later.', [], 500);
        }
    }

    /**
     * GET /admin/residents/{resident_id}/documents (admin) — resident-scoped history.
     */
    public static function getResidentDocuments(int $residentId): void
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
                'SELECT id, user_id, resident_id, request_source, created_by, document_type, purpose, status, admin_notes, created_at, updated_at, processed_at
                 FROM document_requests WHERE resident_id = :resident_id ORDER BY created_at DESC'
            );
            $stmt->execute([':resident_id' => $residentId]);
            jsonResponse(true, 'Resident document history loaded.', ['requests' => $stmt->fetchAll()]);
        } catch (PDOException $e) {
            jsonResponse(false, 'Database error. Please try again later.', [], 500);
        }
    }

    /** GET /admin/document-request/{id}/clearance-preview. */
    public static function clearancePreview(int $id): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        oroconnect_require_admin();
        if ($id < 1) {
            jsonResponse(false, 'Invalid document request id.', [], 422);
        }

        try {
            $pdo = getDatabase();
            $stmt = $pdo->prepare(
                'SELECT dr.id, dr.resident_id, dr.document_type, dr.purpose,
                        dr.user_id AS request_user_id, r.user_id AS resident_user_id,
                        r.first_name, r.middle_name, r.last_name, r.suffix,
                        r.address, r.house_no, r.birthdate, r.place_of_birth,
                        r.gender, r.civil_status, r.height, r.weight, r.weight_unit,
                        r.educational_attainment
                 FROM document_requests dr
                 LEFT JOIN residents r ON r.id = dr.resident_id
                 WHERE dr.id = :id
                 LIMIT 1'
            );
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                jsonResponse(false, 'Document request not found.', [], 404);
            }
            if ((int) ($row['resident_id'] ?? 0) < 1) {
                jsonResponse(false, 'This document request has no resident ownership.', [
                    'missing_fields' => ['resident_id'],
                ], 422);
            }
            if (!DocumentPrintPolicy::ownershipConsistent($row)) jsonResponse(false, 'Document request and resident account ownership do not agree. Administrator review is required.', ['missing_fields'=>['resident_ownership']], 422);
            if (strcasecmp(trim((string) ($row['document_type'] ?? '')), 'Barangay Clearance') !== 0) {
                jsonResponse(false, 'This preview is only available for Barangay Clearance requests.', [], 422);
            }

            $missing = [];
            foreach (['first_name', 'last_name'] as $field) {
                if (trim((string) ($row[$field] ?? '')) === '') {
                    $missing[] = $field;
                }
            }
            if (trim((string) ($row['purpose'] ?? '')) === '') {
                $missing[] = 'purpose';
            }
            if ($missing !== []) {
                jsonResponse(false, 'Complete the required resident and request fields before generating a preview.', [
                    'missing_fields' => $missing,
                ], 422);
            }

            $fullName = trim(implode(' ', array_filter([
                $row['first_name'],
                $row['middle_name'],
                $row['last_name'],
                $row['suffix'],
            ], static fn ($value): bool => trim((string) $value) !== '')));
            $address = trim(implode(', ', array_filter([
                $row['house_no'],
                $row['address'],
            ], static fn ($value): bool => trim((string) $value) !== '')));

            self::authorizePrint($pdo,$id,'barangay-clearance.jpg');
            $preview = TemplatePreviewService::renderBarangayClearance([
                'full_name' => $fullName,
                'address' => $address,
                'birthdate' => (string) $row['birthdate'],
                'place_of_birth' => (string) $row['place_of_birth'],
                'gender' => (string) $row['gender'],
                'civil_status' => (string) $row['civil_status'],
                'height' => (string) $row['height'],
                'weight' => trim((string) $row['weight'] . ' ' . (string) $row['weight_unit']),
                'educational_attainment' => (string) $row['educational_attainment'],
                'purpose' => (string) $row['purpose'],
            ], DocumentPrintPolicy::issueDate());

            header('Content-Type: ' . $preview['mime']);
            header('Cache-Control: private, no-store, max-age=0');
            header('Content-Disposition: inline; filename="barangay-clearance-preview.svg"');
            echo $preview['content'];
            exit;
        } catch (PDOException $e) {
            jsonResponse(false, 'Database error.', [], 500);
        } catch (Throwable $e) {
            error_log('[clearance preview] ' . 'Operation failed.');
            jsonResponse(false, 'Could not generate clearance preview.', [], 500);
        }
    }

    /** GET /admin/document-request/{id}/clearance-pdf. */
    public static function clearancePdf(int $id): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        oroconnect_require_admin();
        if ($id < 1) {
            jsonResponse(false, 'Invalid document request id.', [], 422);
        }

        try {
            $pdo = getDatabase();
            $stmt = $pdo->prepare(
                'SELECT dr.id, dr.resident_id, dr.document_type, dr.purpose,
                        dr.user_id AS request_user_id, r.user_id AS resident_user_id,
                        r.first_name, r.middle_name, r.last_name, r.suffix,
                        r.address, r.house_no, r.birthdate, r.place_of_birth,
                        r.gender, r.civil_status, r.height, r.weight, r.weight_unit,
                        r.educational_attainment
                 FROM document_requests dr
                 LEFT JOIN residents r ON r.id = dr.resident_id
                 WHERE dr.id = :id
                 LIMIT 1'
            );
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                jsonResponse(false, 'Document request not found.', [], 404);
            }
            if ((int) ($row['resident_id'] ?? 0) < 1) {
                jsonResponse(false, 'This document request has no resident ownership.', ['missing_fields' => ['resident_id']], 422);
            }
            if (!DocumentPrintPolicy::ownershipConsistent($row)) jsonResponse(false, 'Document request and resident account ownership do not agree. Administrator review is required.', ['missing_fields'=>['resident_ownership']], 422);
            if (strcasecmp(trim((string) ($row['document_type'] ?? '')), 'Barangay Clearance') !== 0) {
                jsonResponse(false, 'This PDF is only available for Barangay Clearance requests.', [], 422);
            }

            $missing = [];
            foreach (['first_name', 'last_name'] as $field) {
                if (trim((string) ($row[$field] ?? '')) === '') {
                    $missing[] = $field;
                }
            }
            if (trim((string) ($row['purpose'] ?? '')) === '') {
                $missing[] = 'purpose';
            }
            if ($missing !== []) {
                jsonResponse(false, 'Complete the required resident and request fields before generating a PDF.', ['missing_fields' => $missing], 422);
            }

            $fullName = trim(implode(' ', array_filter([
                $row['first_name'], $row['middle_name'], $row['last_name'], $row['suffix'],
            ], static fn ($value): bool => trim((string) $value) !== '')));
            $address = trim(implode(', ', array_filter([
                $row['house_no'], $row['address'],
            ], static fn ($value): bool => trim((string) $value) !== '')));
            self::authorizePrint($pdo,$id,'barangay-clearance.pdf');
            $pdf = TemplatePreviewService::renderBarangayClearancePdf([
                'full_name' => $fullName,
                'address' => $address,
                'birthdate' => (string) $row['birthdate'],
                'place_of_birth' => (string) $row['place_of_birth'],
                'gender' => (string) $row['gender'],
                'civil_status' => (string) $row['civil_status'],
                'height' => (string) $row['height'],
                'weight' => trim((string) $row['weight'] . ' ' . (string) $row['weight_unit']),
                'educational_attainment' => (string) $row['educational_attainment'],
                'purpose' => (string) $row['purpose'],
            ], DocumentPrintPolicy::issueDate());

            header('Content-Type: application/pdf');
            header('Cache-Control: private, no-store, max-age=0');
            header('Content-Disposition: inline; filename="barangay-clearance-' . $id . '.pdf"');
            echo $pdf['content'];
            exit;
        } catch (PDOException $e) {
            jsonResponse(false, 'Database error.', [], 500);
        } catch (Throwable $e) {
            error_log('[clearance PDF] ' . 'Operation failed.');
            if ($e instanceof DocumentPrintLayoutException) jsonResponse(false, $e->getMessage(), ['layout_fields' => [$e->field]], 422);
            jsonResponse(false, 'Could not generate clearance PDF.', [], 500);
        }
    }

    /** GET /admin/document-request/{id}/certification-pdf. */
    public static function certificationPdf(int $id): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        oroconnect_require_admin();
        if ($id < 1) {
            jsonResponse(false, 'Invalid document request id.', [], 422);
        }
        try {
            $pdo = getDatabase();
            $stmt = $pdo->prepare(
                'SELECT dr.id, dr.resident_id, dr.document_type, dr.purpose,
                        dr.user_id AS request_user_id, r.user_id AS resident_user_id,
                        r.first_name, r.middle_name, r.last_name, r.suffix,
                        r.birthdate, r.house_no, r.purok
                 FROM document_requests dr
                 LEFT JOIN residents r ON r.id = dr.resident_id
                 WHERE dr.id = :id LIMIT 1'
            );
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                jsonResponse(false, 'Document request not found.', [], 404);
            }
            if ((int) ($row['resident_id'] ?? 0) < 1) {
                jsonResponse(false, 'This document request has no resident ownership.', ['missing_fields' => ['resident_id']], 422);
            }
            if (!DocumentPrintPolicy::ownershipConsistent($row)) jsonResponse(false, 'Document request and resident account ownership do not agree. Administrator review is required.', ['missing_fields'=>['resident_ownership']], 422);
            if (!in_array(strtolower(trim((string) ($row['document_type'] ?? ''))), ['certification', 'barangay certification'], true)) {
                jsonResponse(false, 'This PDF is only available for Certification requests.', [], 422);
            }
            $row=self::generationRow($pdo,$id,$row);
            $missing = [];
            foreach (['first_name', 'last_name'] as $field) {
                if (trim((string) ($row[$field] ?? '')) === '') {
                    $missing[] = $field;
                }
            }
            if (trim((string) ($row['purpose'] ?? '')) === '') {
                $missing[] = 'purpose';
            }
            if ($missing !== []) {
                jsonResponse(false, 'Complete the required resident and request fields before generating a Certification PDF.', ['missing_fields' => $missing], 422);
            }
            $issueDate = DocumentPrintPolicy::issueDate();
            try {
                $age = DocumentPrintPolicy::ageOn($row['birthdate'] ?? null, $issueDate);
            } catch (\InvalidArgumentException $e) {
                jsonResponse(false, $e->getMessage(), ['missing_fields' => ['birthdate']], 422);
            }
            $fullName = trim(implode(' ', array_filter([$row['first_name'], $row['middle_name'], $row['last_name'], $row['suffix']], static fn ($value): bool => trim((string) $value) !== '')));
            self::authorizePrint($pdo,$id,'certification.pdf');
            $pdf = TemplatePreviewService::renderCertificationPdf([
                'full_name' => $fullName,
                'age' => (string) $age,
                'house_no' => (string) $row['house_no'],
                'purok' => (string) $row['purok'],
                'purpose' => (string) $row['purpose'],
            ], $issueDate);
            header('Content-Type: application/pdf');
            header('Cache-Control: private, no-store, max-age=0');
            header('Content-Disposition: inline; filename="certification-' . $id . '.pdf"');
            echo $pdf['content'];
            exit;
        } catch (PDOException $e) {
            jsonResponse(false, 'Database error.', [], 500);
        } catch (Throwable $e) {
            error_log('[certification PDF] ' . 'Operation failed.');
            if ($e instanceof DocumentPrintLayoutException) jsonResponse(false, $e->getMessage(), ['layout_fields' => [$e->field]], 422);
            jsonResponse(false, 'Could not generate Certification PDF.', [], 500);
        }
    }

    /** GET /admin/document-request/{id}/indigency-pdf. */
    public static function indigencyPdf(int $id): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        oroconnect_require_admin();
        if ($id < 1) jsonResponse(false, 'Invalid document request id.', [], 422);
        try {
            $pdo = getDatabase();
            $stmt = $pdo->prepare(
                'SELECT dr.id, dr.resident_id, dr.document_type, dr.purpose,
                        dr.user_id AS request_user_id, r.user_id AS resident_user_id,
                        r.first_name, r.middle_name, r.last_name, r.suffix,
                        r.birthdate, r.house_no, r.purok
                 FROM document_requests dr
                 LEFT JOIN residents r ON r.id = dr.resident_id
                 WHERE dr.id = :id LIMIT 1'
            );
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) jsonResponse(false, 'Document request not found.', [], 404);
            if ((int) ($row['resident_id'] ?? 0) < 1) jsonResponse(false, 'This document request has no resident ownership.', ['missing_fields' => ['resident_id']], 422);
            if (!DocumentPrintPolicy::ownershipConsistent($row)) jsonResponse(false, 'Document request and resident account ownership do not agree. Administrator review is required.', ['missing_fields'=>['resident_ownership']], 422);
            if (strcasecmp(trim((string) ($row['document_type'] ?? '')), 'Certificate of Indigency') !== 0) jsonResponse(false, 'This PDF is only available for Certificate of Indigency requests.', [], 422);
            $row=self::generationRow($pdo,$id,$row);
            $missing = [];
            foreach (['first_name', 'last_name'] as $field) if (trim((string) ($row[$field] ?? '')) === '') $missing[] = $field;
            if (trim((string) ($row['purpose'] ?? '')) === '') $missing[] = 'purpose';
            if ($missing !== []) jsonResponse(false, 'Complete the required resident and request fields before generating a Certificate of Indigency PDF.', ['missing_fields' => $missing], 422);
            $issueDate = DocumentPrintPolicy::issueDate();
            try {
                $age = DocumentPrintPolicy::ageOn($row['birthdate'] ?? null, $issueDate);
            } catch (\InvalidArgumentException $e) {
                jsonResponse(false, $e->getMessage(), ['missing_fields' => ['birthdate']], 422);
            }
            $fullName = trim(implode(' ', array_filter([$row['first_name'], $row['middle_name'], $row['last_name'], $row['suffix']], static fn ($value): bool => trim((string) $value) !== '')));
            self::authorizePrint($pdo,$id,'certificate-of-indigency.pdf');
            $pdf = TemplatePreviewService::renderIndigencyPdf([
                'full_name' => $fullName,
                'age' => $age,
                'house_no' => (string) $row['house_no'],
                'purok' => (string) $row['purok'],
                'purpose' => (string) $row['purpose'],
            ], $issueDate);
            header('Content-Type: application/pdf');
            header('Cache-Control: private, no-store, max-age=0');
            header('Content-Disposition: inline; filename="certificate-of-indigency-' . $id . '.pdf"');
            echo $pdf['content'];
            exit;
        } catch (PDOException $e) {
            jsonResponse(false, 'Database error.', [], 500);
        } catch (Throwable $e) {
            error_log('[indigency PDF] ' . 'Operation failed.');
            if ($e instanceof DocumentPrintLayoutException) jsonResponse(false, $e->getMessage(), ['layout_fields' => [$e->field]], 422);
            jsonResponse(false, 'Could not generate Certificate of Indigency PDF.', [], 500);
        }
    }

    /** GET /admin/document-request/{id}/business-clearance-pdf. */
    public static function businessClearancePdf(int $id): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') jsonResponse(false, 'Method not allowed', [], 405);
        oroconnect_require_admin();
        if ($id < 1) jsonResponse(false, 'Invalid document request id.', [], 422);
        try {
            $pdo = getDatabase();
            $stmt = $pdo->prepare(
                'SELECT dr.id, dr.resident_id, dr.document_type, dr.purpose,
                        bcd.application_type, bcd.business_name, bcd.business_location,
                        bcd.owner_manager, bcd.postal_address
                 FROM document_requests dr
                 LEFT JOIN business_clearance_details bcd ON bcd.document_request_id = dr.id
                 WHERE dr.id = :id LIMIT 1'
            );
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) jsonResponse(false, 'Document request not found.', [], 404);
            if ((int) ($row['resident_id'] ?? 0) < 1) jsonResponse(false, 'This document request has no resident ownership.', ['missing_fields' => ['resident_id']], 422);
            if (!self::isBusinessClearance((string) $row['document_type'])) jsonResponse(false, 'This PDF is only available for Barangay Business Clearance requests.', [], 422);
            $row=self::generationRow($pdo,$id,$row);
            if ($row['application_type'] === null) jsonResponse(false, 'Business Clearance details are missing for this request.', ['missing_fields' => ['business_clearance_details']], 422);
            $missing = [];
            if (!in_array($row['application_type'], ['new', 'renewal'], true)) $missing[] = 'application_type';
            foreach (['business_name', 'business_location', 'owner_manager', 'postal_address'] as $field) if (trim((string) ($row[$field] ?? '')) === '') $missing[] = $field;
            if ($missing !== []) jsonResponse(false, 'Complete the stored Business Clearance details before generating a PDF.', ['missing_fields' => $missing], 422);
            self::authorizePrint($pdo,$id,'barangay-business-clearance.pdf');
            $pdf = TemplatePreviewService::renderBusinessClearancePdf([
                'application_type' => $row['application_type'],
                'business_name' => $row['business_name'],
                'business_location' => $row['business_location'],
                'owner_manager' => $row['owner_manager'],
                'postal_address' => $row['postal_address'],
            ], DocumentPrintPolicy::issueDate());
            header('Content-Type: application/pdf');
            header('Cache-Control: private, no-store, max-age=0');
            header('Content-Disposition: inline; filename="barangay-business-clearance-' . $id . '.pdf"');
            echo $pdf['content'];
            exit;
        } catch (PDOException $e) {
            jsonResponse(false, 'Database error.', [], 500);
        } catch (Throwable $e) {
            error_log('[business clearance PDF] ' . 'Operation failed.');
            jsonResponse(false, 'Could not generate Business Clearance PDF.', [], 500);
        }
    }

    private static function loadAdminQueue(bool $allStatuses = false): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') { jsonResponse(false, 'Method not allowed.', [], 405); }
        oroconnect_require_admin();
        try {
            $data=DocumentQueueService::read(getDatabase(),$_GET,$allStatuses?'all':'queue');
            jsonResponse(true,'Document queue loaded.',$data);
        } catch (DocumentWorkflowException $e) { jsonResponse(false,$e->getMessage(),$e->data,$e->httpStatus); }
    }
    public static function getAdminQueue(): void
    {
        try {
            self::loadAdminQueue();
        } catch (\Throwable $e) {
            error_log('[document-queue] Read failed.');
            jsonResponse(false,'Could not load document queue. Please retry.',[],503);
        }
    }

    public static function approve(int $id): void
    {
        $input=self::input('document_status');
        $adminNotes = $input['admin_notes']??'';
        self::updateStatusInternal($id, 'approved', $adminNotes,$input['expected_status']??null);
    }

    public static function reject(int $id): void
    {
        $input=self::input('document_status');
        $adminNotes = $input['admin_notes']??'';
        self::updateStatusInternal($id, 'rejected', $adminNotes,$input['expected_status']??null);
    }

    public static function updateStatusById(int $id): void
    {
        $input = self::input('document_status');
        $status = (is_string($input['status'] ?? null) ? strtolower(trim($input['status'])) : '');
        $adminNotes = $input['admin_notes']??'';
        self::updateStatusInternal($id, $status, $adminNotes,$input['expected_status']??null);
    }

    public static function getDocumentTypes(): void
    {
        if ($_SERVER['REQUEST_METHOD']!=='GET') { jsonResponse(false,'Method not allowed.',[],405); }
        try {
            require_once __DIR__.'/../services/DocumentServiceCatalog.php';
            $policy=null;
            try{$policy=DocumentServicePolicy::fromConfiguration(UnifiedDevelopment::configuration());}catch(Throwable){/* Await institutional policy. */}
            $requestable=DocumentServiceCatalog::read(getDatabase(),$policy,self::requireSessionUserId());
            jsonResponse(true,'Document types loaded.',['document_types'=>$requestable,'purpose_options_provisional'=>DocumentRequestCatalog::isProvisional()]);
        } catch (Throwable $e) {
            error_log('[document-types] Read failed.');
            jsonResponse(false,'Could not load document types. Please retry.',[],503);
        }
    }

    public static function getAdminDocumentTypes(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        oroconnect_require_admin();

        try {
            $pdo = getDatabase();
            $rows = $pdo->query(
                'SELECT id, name, description, is_active, created_at, updated_at
                 FROM document_types ORDER BY name ASC'
            )->fetchAll(\PDO::FETCH_ASSOC);
            jsonResponse(true, 'Document types loaded.', [
                'document_types' => array_map([DocumentRequestCatalog::class,'administration'],$rows),
                'supported_services' => array_keys(DocumentRequestCatalog::services()),
            ]);
        } catch (\PDOException $e) {
            jsonResponse(false, 'Database error.', [], 500);
        }
    }

    public static function createDocumentType(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        oroconnect_require_admin();
        [$name, $description] = self::documentTypeContent(self::input('document_type'));
        $canonical=DocumentRequestCatalog::canonicalType($name);
        if ($canonical===null) {
            jsonResponse(false,'Choose one of the three supported document services.',[
                'errors'=>['name'=>'This document type is not supported for new requests.'],
            ],422);
        }
        $name=$canonical;

        try {
            $pdo = getDatabase();
            $stmt = $pdo->prepare(
                'INSERT INTO document_types (name, description, is_active) VALUES (:name, :description, 1)'
            );
            $stmt->execute([':name' => $name, ':description' => $description]);
            jsonResponse(true, 'Document type created.', ['id' => (int) $pdo->lastInsertId()]);
        } catch (\PDOException $e) {
            if ((string) $e->getCode() === '23000') {
                jsonResponse(false, 'A document type with that name already exists.', [], 409);
            }
            jsonResponse(false, 'Database error.', [], 500);
        }
    }

    public static function updateDocumentType(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        oroconnect_require_admin();
        $input = self::input('document_type');
        $id = filter_var($input['id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if ($id === false) {
            jsonResponse(false, 'Valid document type id is required.', [], 422);
        }

        try {
            $pdo = getDatabase();
            $existing=$pdo->prepare('SELECT id,name FROM document_types WHERE id = :id LIMIT 1');
            $existing->execute([':id'=>$id]);
            $type=$existing->fetch(\PDO::FETCH_ASSOC);
            if (!$type) jsonResponse(false,'Document type not found.',[],404);
            if (array_key_exists('name',$input) && $input['name']!==$type['name']) {
                jsonResponse(false,'Document type names are fixed. You can edit the description.',[
                    'errors'=>['name'=>'The existing document type name cannot be changed.'],
                ],422);
            }
            [, $description] = self::documentTypeContent(array_replace($input,['name'=>$type['name']]));
            $stmt = $pdo->prepare(
                'UPDATE document_types SET description = :description WHERE id = :id LIMIT 1'
            );
            $stmt->execute([':id' => $id, ':description' => $description]);
            if ($stmt->rowCount() === 0 && !self::documentTypeExists($pdo, $id)) {
                jsonResponse(false, 'Document type not found.', [], 404);
            }
            jsonResponse(true, 'Document type updated.', []);
        } catch (\PDOException $e) {
            if ((string) $e->getCode() === '23000') {
                jsonResponse(false, 'A document type with that name already exists.', [], 409);
            }
            jsonResponse(false, 'Database error.', [], 500);
        }
    }

    public static function updateDocumentTypeStatus(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        oroconnect_require_admin();
        $input = self::input('document_type');
        $id = filter_var($input['id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $isActive = isset($input['is_active']) ? filter_var($input['is_active'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) : null;
        if ($id === false || $isActive === null) {
            jsonResponse(false, 'Valid id and is_active are required.', [], 422);
        }

        try {
            $pdo = getDatabase();
            // Preserve explicit activation/deactivation for every existing record.
            // Only supported active names can enter the resident catalogue.
            $stmt = $pdo->prepare('UPDATE document_types SET is_active = :is_active WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $id, ':is_active' => $isActive ? 1 : 0]);
            if ($stmt->rowCount() === 0 && !self::documentTypeExists($pdo, $id)) {
                jsonResponse(false, 'Document type not found.', [], 404);
            }
            jsonResponse(true, $isActive ? 'Document type activated.' : 'Document type deactivated.', []);
        } catch (\PDOException $e) {
            jsonResponse(false, 'Database error.', [], 500);
        }
    }

    /** @return array{string, ?string} */
    private static function documentTypeContent(array $input): array
    {
        $rawName=$input['name']??null;$rawDescription=$input['description']??'';$errors=[];
        if (!is_string($rawName) || preg_match('//u',$rawName)!==1 || trim($rawName)==='' || mb_strlen($rawName)>150) $errors['name']='Enter a document type name of 150 characters or fewer.';
        if (!is_string($rawDescription) || preg_match('//u',$rawDescription)!==1 || mb_strlen($rawDescription)>5000) $errors['description']='Enter a description of 5000 characters or fewer.';
        if ($errors!==[]) jsonResponse(false,'Please correct the document type fields.',['errors'=>$errors],422);
        $name = trim($rawName);
        $description = trim($rawDescription);
        return [$name, $description !== '' ? $description : null];
    }

    private static function documentTypeExists(\PDO $pdo, int $id): bool
    {
        $stmt = $pdo->prepare('SELECT 1 FROM document_types WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        return (bool) $stmt->fetchColumn();
    }

    // Backward compatibility
    public static function createRequest(): void { self::submitRequest(); }
    public static function getAllRequests(): void
    {
        try {
            self::loadAdminQueue(true);
        } catch (\Throwable $e) {
            error_log('[document-queue] Read failed.');
            jsonResponse(false,'Could not load document queue. Please retry.',[],503);
        }
    }
    public static function getUserRequests(int $userId): void { self::getMyRequests($userId); }
    public static function updateStatus(): void
    {
        $input = self::input('document_status');
        $id = filter_var($input['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $status = (is_string($input['status'] ?? null) ? strtolower(trim($input['status'])) : '');
        $adminNotes = $input['admin_notes']??'';
        if ($id === false) {
            jsonResponse(false, 'Valid id is required.', [], 422);
        }
        self::updateStatusInternal($id, $status, $adminNotes,$input['expected_status']??null);
    }
}
