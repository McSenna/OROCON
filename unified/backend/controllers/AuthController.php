<?php
/**
 * OROCONNECT - Authentication controller
 *
 * Handles registration and login using PDO prepared statements.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/exception.php';
require_once __DIR__ . '/../helpers/rate_limit.php';
require_once __DIR__ . '/../helpers/session.php';
require_once __DIR__ . '/../helpers/audit.php';
require_once __DIR__ . '/../services/MailService.php';
require_once __DIR__ . '/../services/SMSService.php';
require_once __DIR__ . '/../services/ResidentNotificationService.php';
require_once __DIR__ . '/../services/ResidentMatchingService.php';
require_once __DIR__ . '/../services/RegistrationEmailOtpService.php';
require_once __DIR__ . '/../services/RegistrationNameInput.php';
require_once __DIR__ . '/../services/RegistrationMasterlistLock.php';
require_once __DIR__ . '/../services/AdminLoginOtpService.php';
require_once __DIR__ . '/../services/LoginThrottleService.php';
require_once __DIR__ . '/../services/RegistrationAutoApprovalPolicy.php';
require_once __DIR__ . '/../services/VerificationService.php';
require_once __DIR__ . '/../services/ResidentEnrichmentService.php';
require_once __DIR__ . '/../services/RegistrationSubmissionService.php';
require_once __DIR__ . '/FaceVerificationController.php';

class AuthController
{
    /**
     * Read JSON body (Postman raw JSON) and merge with $_POST for form submissions.
     */
    private static function input(): array
    {
        $raw = file_get_contents('php://input') ?: '';
        $json = json_decode($raw, true);

        if (is_array($json)) {
            return array_merge($_POST, $json);
        }

        return $_POST;
    }

    /**
     * Philippine mobile: 09XXXXXXXXX or 639XXXXXXXXX (digits only).
     */
    private static function isValidPhilippinePhone(string $phone): bool
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        return preg_match('/^09\d{9}$/', $digits) === 1
            || preg_match('/^639\d{9}$/', $digits) === 1;
    }

    private static function registrationText(mixed $value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        return preg_replace('/\s+/u', ' ', $value) ?: null;
    }

    /** @param array<string, mixed> $input */
    private static function composeRegistrationName(array $input): ?string
    {
        $parts = array_values(array_filter([
            $input['first_name'] ?? null,
            $input['middle_name'] ?? null,
            $input['last_name'] ?? null,
        ], static fn (?string $value): bool => $value !== null && $value !== ''));
        $suffix = $input['suffix'] ?? null;
        if ($suffix !== null && $suffix !== '') {
            $parts[] = $suffix;
        }
        return $parts === [] ? null : implode(' ', $parts);
    }

    /** @param array<string, mixed> $match */
    private static function masterlistMatchReason(array $match): string
    {
        return match ((string) ($match['classification'] ?? '')) {
            ResidentMatchingService::POSSIBLE_MATCH => 'single_official_candidate',
            ResidentMatchingService::AMBIGUOUS_MATCH => 'multiple_possible_candidates',
            ResidentMatchingService::ALREADY_LINKED => 'candidate_already_linked',
            ResidentMatchingService::CONFLICTING_IDENTITY => 'conflicting_identity_attributes',
            default => 'no_candidate',
        };
    }

    /**
     * POST /register
     * multipart/form-data: first_name, last_name, email, password, phone_number,
     * selfie, government_id; middle_name and suffix are optional.
     * New users default to role "resident".
     */
    public static function register(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }

        try {
            $input = self::input();

            if (array_key_exists('role', $input) && $input['role'] !== 'resident') {
                jsonResponse(false, 'Public registration accepts resident accounts only.', [], 422);
            }

            [$validatedNameFields, $nameErrors] = RegistrationNameInput::validate($input);
            if ($nameErrors !== []) {
                // Fixed field messages are safe to expose in every environment.
                jsonValidationFailed('Please correct the highlighted name fields.', [], ['errors' => $nameErrors]);
            }
            $input = array_replace($input, $validatedNameFields);
            // Reject nested multipart/JSON values before scalar conversions can
            // raise warnings through the API's exception boundary (HTTP 500).
            $fieldErrors=[];
            foreach (['email','password','phone_number','address','purok','birthdate','place_of_birth','gender','house_no','id_number'] as $field) {
                if (isset($input[$field]) && !is_scalar($input[$field])) $fieldErrors[$field]='Enter a valid text value.';
            }
            if ($fieldErrors!==[]) jsonValidationFailed('Please correct the highlighted fields.',[],['errors'=>$fieldErrors]);
            $name = (string) (self::composeRegistrationName($input) ?? '');
            $email = RegistrationEmailOtpService::normalizeEmail($input['email'] ?? null);
            $password = (string) ($input['password'] ?? '');
            $phone = trim((string) ($input['phone_number'] ?? ''));
            $address = trim((string) ($input['address'] ?? ''));
            $purok = trim((string) ($input['purok'] ?? ''));
            $firstName = $input['first_name'] ?? null;
            $middleName = $input['middle_name'] ?? null;
            $lastName = $input['last_name'] ?? null;
            $suffix = $input['suffix'] ?? null;
            $birthdate = self::registrationText($input['birthdate'] ?? null);
            $placeOfBirth = self::registrationText($input['place_of_birth'] ?? null);
            $gender = self::registrationText($input['gender'] ?? null);
            $houseNo = self::registrationText($input['house_no'] ?? null);
            $idNumber = self::registrationText($input['id_number'] ?? null);

            if ($name === '' || $email === '' || $password === '' || $phone === '') {
                if (oroconnect_is_development()) {
                    error_log('[AuthController::register] validation failed: missing required fields');
                }
                jsonValidationFailed('Name, email, password, and phone number are required.');
            }

            if (mb_strlen($name) < 2) {
                jsonValidationFailed('Please enter your full name.');
            }

            if (mb_strlen($name) > 120) {
                jsonValidationFailed('Name is too long.');
            }

            if ($birthdate !== null && ResidentMatchingService::normalizeDate($birthdate) === '') {
                jsonValidationFailed('Birthdate must use YYYY-MM-DD format.');
            }
            if ($idNumber !== null && mb_strlen($idNumber) > 100) {
                jsonValidationFailed('ID number is too long.');
            }

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                if (oroconnect_is_development()) {
                    error_log('[AuthController::register] validation failed: invalid email');
                }
                jsonValidationFailed('Invalid email format.');
            }

            if (strlen($password) < 8) {
                if (oroconnect_is_development()) {
                    error_log('[AuthController::register] validation failed: password too short');
                }
                jsonValidationFailed('Password must be at least 8 characters.');
            }

            if (!self::isValidPhilippinePhone($phone)) {
                jsonValidationFailed('Enter a valid Philippine mobile number (e.g. 09XXXXXXXXX).');
            }

            // DB-RECOVERY-13C.3: fail-closed registration throttling (IP +
            // normalized email) before any account state is touched. Storage
            // failure denies; no existence information is disclosed.
            if (!RegistrationEmailOtpService::throttleAllows(RegistrationEmailOtpService::normalizeEmail($email))) {
                $failure=RegistrationEmailOtpService::throttleFailure();
                header('Retry-After: '.(string)$failure['retry_after']);
                jsonResponse(false,$failure['error'],['retry_after'=>$failure['retry_after']],$failure['status']);
            }

            $hash = password_hash($password, PASSWORD_DEFAULT);

            $pdo = getDatabase();

            $storedRegistrationFiles = [];
            $registrationCommitted = false;
            $registrationCommitAttempted = false;
            // Four-field candidate comparison preserves these submitted values;
            // matching ignores case/whitespace only. Purok, address
            // and other attributes remain stored on the resident row below.
            $matchInput = [
                'first_name' => $firstName,
                'middle_name' => $middleName,
                'last_name' => $lastName,
                'suffix' => $suffix,
                'birthdate' => $birthdate,
                'address' => $address,
                'house_no' => $houseNo,
                'purok' => $purok,
            ];

            // Serialize candidate classification against same-name admin
            // inserts and official imports. Locks are acquired before BEGIN,
            // so a waiter starts its transaction with a fresh visibility point.
            $databaseName = $pdo->query('SELECT DATABASE()')->fetchColumn();
            if (!is_string($databaseName) || $databaseName === '') {
                jsonResponse(false, 'Registration matching is temporarily unavailable.', [], 503);
            }
            try {
                $matchingLocks = RegistrationMasterlistLock::acquire($pdo, $databaseName, $matchInput);
            } catch (Throwable $e) {
                jsonResponse(false, 'Registration matching is temporarily unavailable. Please try again.', [], 503);
            }
            register_shutdown_function(static function () use ($pdo, &$matchingLocks): void {
                RegistrationMasterlistLock::releaseBestEffort($pdo, $matchingLocks);
                $matchingLocks = [];
            });

            // Start transaction for atomic users + residents inserts
            $pdo->beginTransaction();
            try {
                // Prove this attempt owns the email before reading account or
                // masterlist state. Consumption rolls back with any failed insert,
                // evidence validation, or duplicate account response.
                try {
                    RegistrationEmailOtpService::consumeVerified($pdo, $email, $input);
                } catch (RuntimeException $e) {
                    $pdo->rollBack();
                    jsonResponse(false, 'Email verification is invalid or expired. Please verify your email address again.', ['verification_required' => true], 422);
                }
                $duplicateStmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
                $duplicateStmt->execute([':email' => $email]);
                if ($duplicateStmt->fetch()) {
                    $pdo->rollBack();
                    jsonResponse(false, 'Registration could not be completed. Try signing in or contact support.', [], 409);
                }

                $match = [
                    'classification' => ResidentMatchingService::NO_MATCH,
                    'candidate_count' => 0,
                    'unlinked_candidate_count' => 0,
                    'strong_candidate_count' => 0,
                    'candidates' => [],
                ];
                try {
                    $match = ResidentMatchingService::classifyForRegistration($pdo, $matchInput);

                    // C2 only proposes a single unlinked candidate. Lock it and
                    // re-evaluate before persisting the proposal; C3 owns linking.
                    if (
                        $match['classification'] === ResidentMatchingService::POSSIBLE_MATCH
                        && count($match['candidates']) === 1
                    ) {
                        $candidateId = (int) ($match['candidates'][0]['id'] ?? 0);
                        $candidateStmt = $pdo->prepare(
                            'SELECT id, user_id, first_name, middle_name, last_name, suffix,
                                    purok, record_source, masterlist_status
                             FROM residents WHERE id = :id LIMIT 1 FOR UPDATE'
                        );
                        $candidateStmt->execute([':id' => $candidateId]);
                        $lockedCandidate = $candidateStmt->fetch(PDO::FETCH_ASSOC);
                        if (!$lockedCandidate) {
                            $match['classification'] = ResidentMatchingService::CONFLICTING_IDENTITY;
                            $match['candidate_count'] = 0;
                            $match['candidates'] = [];
                        } else {
                            $match = ResidentMatchingService::classifyCandidates($matchInput, [$lockedCandidate]);
                        }
                    }

                    $matchedResidentId = null;
                    if (
                        count($match['candidates']) === 1
                        && in_array($match['classification'], [
                            ResidentMatchingService::POSSIBLE_MATCH,
                            ResidentMatchingService::ALREADY_LINKED,
                            ResidentMatchingService::CONFLICTING_IDENTITY,
                        ], true)
                    ) {
                        $matchedResidentId = (int) ($match['candidates'][0]['id'] ?? 0) ?: null;
                    }
                    error_log(
                        '[AuthController::register] masterlist_match classification='
                        . $match['classification']
                        . ' candidates=' . $match['candidate_count']
                    );
                } catch (Throwable $e) {
                    error_log('[AuthController::register] masterlist_match unavailable: ' . 'Operation failed.');
                    // Deadlocks can abort the entire InnoDB transaction. Do
                    // not let subsequent registration inserts autocommit.
                    if (!$pdo->inTransaction()) throw $e;
                    // A prior possible match is no longer authoritative after
                    // a failed locking read. Never retry it as an approval.
                    $match = [
                        'classification' => ResidentMatchingService::CONFLICTING_IDENTITY,
                        'candidate_count' => 0,
                        'unlinked_candidate_count' => 0,
                        'strong_candidate_count' => 0,
                        'candidates' => [],
                    ];
                    $matchedResidentId = null;
                }

                $stmt = $pdo->prepare(
                    'INSERT INTO users (name, email, password, role, phone_number, verification_status) VALUES (:name, :email, :password, :role, :phone_number, :verification_status)'
                );
                $stmt->execute([
                    ':name'         => $name,
                    ':email'        => $email,
                    ':password'     => $hash,
                    ':role'         => 'resident',
                    ':phone_number' => $phone,
                    ':verification_status' => 'pending',
                ]);

                $id = (int) $pdo->lastInsertId();

                if ($match['classification'] === ResidentMatchingService::NO_MATCH) {
                    // Existing candidate outcomes intentionally have no resident
                    // row yet; C3 will decide whether an existing row is linked.
                    $residentStmt = $pdo->prepare(
                        'INSERT INTO residents
                            (user_id, first_name, middle_name, last_name, suffix, birthdate,
                             place_of_birth, gender, house_no, address, purok, contact_number,
                             record_source, verification_status)
                         VALUES
                            (:user_id, :first_name, :middle_name, :last_name, :suffix, :birthdate,
                             :place_of_birth, :gender, :house_no, :address, :purok, :contact_number,
                             :record_source, :verification_status)'
                    );
                    $residentStmt->execute([
                        ':user_id'              => $id,
                        ':first_name'           => $firstName,
                        ':middle_name'          => $middleName,
                        ':last_name'            => $lastName,
                        ':suffix'               => $suffix,
                        ':birthdate'            => $birthdate,
                        ':place_of_birth'       => $placeOfBirth,
                        ':gender'               => $gender,
                        ':house_no'             => $houseNo,
                        ':address'              => $address !== '' ? $address : null,
                        ':purok'                => $purok !== '' ? $purok : null,
                        ':contact_number'      => $phone,
                        ':record_source'        => 'online_registration',
                        ':verification_status' => 'pending',
                    ]);
                }

                $registrationEvidence = FaceVerificationController::createRegistrationSubmission($pdo, $id, [
                    'status' => (string) $match['classification'],
                    'resident_id' => $matchedResidentId,
                    'reason' => self::masterlistMatchReason($match),
                ], $storedRegistrationFiles);
                RegistrationSubmissionService::create($pdo, $id, $registrationEvidence['verification_log_id'], [
                    'submitted_name' => $name,
                    'first_name' => $firstName,
                    'middle_name' => $middleName,
                    'last_name' => $lastName,
                    'suffix' => $suffix,
                    'email' => $email,
                    'phone_number' => $phone,
                    'birthdate' => $birthdate,
                    'place_of_birth' => $placeOfBirth,
                    'gender' => $gender,
                    'house_no' => $houseNo,
                    'address' => $address,
                    'purok' => $purok,
                    'id_number' => $idNumber,
                ]);

                // DB-RECOVERY-13C.4: automatic masterlist approval. Isolated
                // test path only (policy stays disabled in normal
                // configuration). Requires exactly one eligible active
                // unlinked four-field match plus freshly consumed email proof.
                // Every write below joins this transaction; any failure rolls
                // back the entire registration. Never claims ID, biometric,
                // liveness, or manual review.
                $autoApproved = false;
                $approvalReasons = [];
                if ($match['classification'] === ResidentMatchingService::POSSIBLE_MATCH
                    && count($match['candidates']) === 1
                ) {
                    $autoCandidateId = (int) ($match['candidates'][0]['id'] ?? 0);
                    $policyEvidence = [
                        'user_id' => $id,
                        'verification_log_id' => $registrationEvidence['verification_log_id'],
                        'verification_status' => 'pending',
                        'government_id_type' => strtolower(trim((string) ($_POST['id_type'] ?? ''))),
                        'selfie_path' => $registrationEvidence['selfie_path'],
                        'government_id_path' => $registrationEvidence['government_id_path'],
                        'email_ownership_verified' => true,
                        'pdo' => $pdo,
                    ];
                    $policySubmission = [
                        'user_id' => $id,
                        'submitted_name' => $name,
                        'first_name' => $firstName,
                        'middle_name' => $middleName,
                        'last_name' => $lastName,
                        'suffix' => $suffix,
                        'email' => $email,
                        'phone_number' => $phone,
                    ];
                    $autoEvaluation = RegistrationAutoApprovalPolicy::evaluate($match, $policySubmission, $policyEvidence);
                    $approvalReasons = $autoEvaluation['reasons'];
                    if ($autoEvaluation['eligible'] === true && $autoCandidateId > 0) {
                        VerificationService::linkMasterlistResident($pdo, $id, $autoCandidateId);
                        // DB-RECOVERY-13D.2: name-only approval records
                        // pending/conflict enrichment proposals from the
                        // immutable snapshot. Official fields stay unchanged.
                        $autoSnapshot = RegistrationSubmissionService::getForVerificationLog(
                            $pdo,
                            $registrationEvidence['verification_log_id']
                        );
                        $autoNote = 'Automatic masterlist approval: unique four-field name match with verified email contact. '
                            . 'Name-match-only; not independent identity verification.';
                        $autoUpdate = $pdo->prepare(
                            "UPDATE face_verification_logs
                              SET verification_status = 'auto_approved',
                                  reviewed_at = CURRENT_TIMESTAMP,
                                  reviewed_by = NULL,
                                  review_notes = :notes,
                                  failure_reason = NULL
                              WHERE id = :id LIMIT 1"
                        );
                        $autoUpdate->execute([
                            ':notes' => $autoNote,
                            ':id' => $registrationEvidence['verification_log_id'],
                        ]);
                        if ($autoUpdate->rowCount() !== 1) {
                            throw new RuntimeException('Automatic approval could not finalize verification state.');
                        }
                        VerificationService::syncNameOnlyAccountApproval($pdo, $id, $autoNote);
                        // Mandatory audit writes, fail-closed inline: the shared
                        // helpers are best-effort and must not silently drop these.
                        $pdo->prepare(
                            'INSERT INTO verification_review_logs (verification_log_id, admin_id, action, previous_status, new_status, notes)
                              VALUES (:log_id, NULL, :action, :prev, :new_st, :notes)'
                        )->execute([
                            ':log_id' => $registrationEvidence['verification_log_id'],
                            ':action' => 'auto_approved',
                            ':prev' => 'pending',
                            ':new_st' => 'auto_approved',
                            ':notes' => $autoNote,
                        ]);
                        $pdo->prepare(
                            'INSERT INTO verification_timelines (user_id, verification_log_id, event_type, event_title, event_description)
                              VALUES (:user_id, :log_id, :event_type, :title, :description)'
                        )->execute([
                            ':user_id' => $id,
                            ':log_id' => $registrationEvidence['verification_log_id'],
                            ':event_type' => 'masterlist_auto_approved',
                            ':title' => 'Masterlist approval completed',
                            ':description' => 'Your registration matched an official masterlist record and your account was approved. Identity documents were not manually reviewed.',
                        ]);
                        if (is_array($autoSnapshot)) {
                            ResidentEnrichmentService::enrichFromSnapshot($pdo, $autoCandidateId, $autoSnapshot, [
                                'user_id'=>$id,'verification_log_id'=>$registrationEvidence['verification_log_id'],
                                'admin_id'=>null,'approval_method'=>'automatic','mode' => 'propose',
                            ]);
                        }
                        $autoApproved = true;
                        error_log('[AuthController::register] automatic masterlist approval completed.');
                    }
                } else {
                    $approvalReasons = match ($match['classification']) {
                        ResidentMatchingService::NO_MATCH => ['no_masterlist_match'],
                        ResidentMatchingService::AMBIGUOUS_MATCH => ['multiple_exact_masterlist_matches'],
                        ResidentMatchingService::ALREADY_LINKED => ['candidate_already_linked'],
                        ResidentMatchingService::CONFLICTING_IDENTITY => ['conflicting_identity_attributes'],
                        default => ['manual_review_required'],
                    };
                }

                $pdo->prepare(
                    'INSERT INTO admin_action_audit_logs (action_type, actor_user_id, target_user_id, metadata_json)
                     VALUES (:action_type, :actor_user_id, :target_user_id, :metadata_json)'
                )->execute([
                    ':action_type' => $autoApproved
                        ? 'resident_masterlist_auto_approved'
                        : 'resident_registration_manual_review_required',
                    ':actor_user_id' => $id,
                    ':target_user_id' => $id,
                    ':metadata_json' => json_encode([
                        'decision' => $autoApproved ? 'approved' : 'pending_manual_review',
                        'method' => $autoApproved ? 'automatic_four_field_masterlist' : 'manual_administrator_review',
                        'match_classification' => $match['classification'],
                        'reason_codes' => $autoApproved ? ['unique_four_field_match', 'email_ownership_verified'] : $approvalReasons,
                        'identity_assurance' => 'name_match_only',
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                ]);

                $registrationCommitAttempted = true;
                if (!$pdo->commit()) { throw new RuntimeException('Registration persistence could not be confirmed.'); }
                $registrationCommitted = true;
                if (RegistrationMasterlistLock::release($pdo, $matchingLocks)) {
                    $matchingLocks = [];
                } else {
                    // The request shutdown handler retries; connection teardown
                    // remains MariaDB's final release boundary.
                    error_log('[AuthController::register] matching lock release will be retried at request shutdown.');
                }
                foreach ($storedRegistrationFiles as $storedImage) { $storedImage->retain(); }

                if (oroconnect_is_development()) {
                    error_log('[AuthController::register] user created id=' . $id . ' with residents row');
                }

                $payload = [
                    'success' => true,
                    'message' => $autoApproved
                        ? 'Registration approved through official masterlist matching. You may now sign in.'
                        : 'Registration successful.',
                    'data'    => [
                        'user' => [
                            'id'                      => $id,
                            'name'                    => $name,
                            'email'                   => $email,
                            'phone_number'            => $phone,
                            'role'                    => 'resident',
                            'verification_status'     => $autoApproved ? 'verified' : 'pending',
                            'verification_updated_at' => null,
                            'verification_notes'      => null,
                        ],
                    ],
                ];

                $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if ($body === false) {
                    jsonResponse(false, 'Could not encode response.', [], 500);
                }

                ignore_user_abort(true);
                http_response_code(200);
                header('Content-Type: application/json; charset=utf-8');
                header('Connection: close');
                header('Content-Length: ' . (string) strlen($body));
                echo $body;

                while (ob_get_level() > 0) {
                    ob_end_flush();
                }
                flush();

                if (function_exists('fastcgi_finish_request')) {
                    fastcgi_finish_request();
                }

                try {
                    MailService::sendWelcomeEmail($email, $name, $id);
                } catch (\Throwable $e) {
                    error_log('[AuthController::register] welcome email: ' . 'Operation failed.');
                }
                try {
                    $smsBody = 'Welcome to OroConnect! Your account has been created successfully.';
                    SMSService::send(
                        $phone,
                        $smsBody,
                        $id,
                        null,
                        [
                            'body'      => $smsBody,
                            'metadata'  => [
                                'channel'  => 'sms',
                                'provider' => 'textbee',
                            ],
                            'variables' => [
                                'name' => $name,
                            ],
                        ],
                        'sms_registration',
                        0,
                        3
                    );
                } catch (\Throwable $e) {
                    error_log('[AuthController::register] welcome SMS: ' . 'Operation failed.');
                }
                if ($autoApproved) {
                    ResidentNotificationService::notify($id, 'Registration approved', 'Your registration matched an official masterlist record and your account was approved. Identity documents were not manually reviewed.', false, false, 'registration_auto_approved');
                } else {
                    ResidentNotificationService::notify($id, 'Registration submitted', 'Your registration was submitted for administrator verification.', false, false, 'registration_submitted');
                }
            } catch (\Throwable $e) {
                // Rollback on any error
                $cleanupSafe = !$registrationCommitAttempted && !$pdo->inTransaction();
                if ($pdo->inTransaction()) {
                    try { $cleanupSafe = $pdo->rollBack() === true; }
                    catch (Throwable $ignored) { $cleanupSafe = false; error_log('[registration] Rollback could not be confirmed.'); }
                }
                if (!$registrationCommitted) {
                    foreach ($storedRegistrationFiles as $storedImage) {
                        $cleanupSafe ? $storedImage->discard() : $storedImage->retain();
                    }
                }
                if (oroconnect_is_development()) {
                    error_log('[AuthController::register] transaction failed: ' . 'Operation failed.');
                }
                throw $e;
            }

            exit;
        } catch (IdentityUploadException $e) {
            jsonResponse(false, $e->getMessage(), [], $e->httpStatus);
        } catch (PDOException $e) {
            oroconnect_log_controller_exception($e, 'AuthController::register');

            if ((int) $e->errorInfo[1] === 1062) {
                jsonResponse(false, 'An account with this email already exists.', [], 409);
            }

            jsonResponse(false, 'Database error. Please try again later.', []);
        } catch (\Throwable $e) {
            oroconnect_report_controller_exception($e, 'AuthController::register');
        }
    }

    /**
     * POST /login
     * Body: email, password
     */
    public static function login(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            jsonResponse(false, 'Method not allowed', []);
        }

        $input = self::input();
        $email = is_string($input['email'] ?? null) ? trim($input['email']) : '';
        $password = is_string($input['password'] ?? null) ? $input['password'] : '';
        header('Cache-Control: no-store');

        if ($email === '' || $password === '') {
            jsonResponse(false, 'Email and password are required.', []);
        }

        $email = LoginThrottleService::normalizeAccount($email);
        if ($email === '') jsonResponse(false, 'Invalid email or password.', []);
        try {
            $result = LoginThrottleService::authenticate(static::loginDatabase(), $email, $password,
                static fn(#[SensitiveParameter] string $candidate, #[SensitiveParameter] string $hash): bool => static::verifyLoginPassword($candidate, $hash));
        } catch (Throwable $e) {
            error_log('[login] Authentication storage or verification unavailable.');
            jsonResponse(false, 'Login is temporarily unavailable. Please try again later.', [], 503);
        }
        if (!$result['ok']) jsonResponse(false, $result['message'], [], $result['status']);
        $user = $result['user'];
        $provedVersion=$user['auth_version']??null;
        unset($user['auth_version']);
        try {
            if (!CredentialVersion::current(static::loginDatabase(),(int)$user['id'],$provedVersion)) {
                jsonResponse(false,'Credentials changed. Please sign in again.',[],401);
            }
        } catch (Throwable $e) {jsonResponse(false,'Login is temporarily unavailable. Please try again later.',[],503);}
        try {
            if ((string) $user['role'] === 'resident' && (string) $user['verification_status'] !== 'verified') {
                oroconnect_registration_status_session((int)$user['id'],$provedVersion);
                $message=match((string)$user['verification_status']) {
                    'rejected'=>'Your identity verification was rejected. Please contact the barangay office.',
                    'suspended'=>'Your account has been suspended. Please contact the barangay office.',
                    default=>'Your account is pending administrator verification.',
                };
                header('Cache-Control: no-store');
                jsonResponse(false,$message,['status_only'=>true],403);
            }

            if ((string) $user['verification_status'] === 'suspended') {
                jsonResponse(false, 'Your account has been suspended. Please contact the barangay office.', [], 403);
            }

            if ((string) $user['role'] === 'admin') {
                header('Cache-Control: no-store');
                oroconnect_session_start();
                if (!oroconnect_session_rotate()) {
                    $_SESSION = [];
                    jsonResponse(false, 'Could not prepare administrator verification.', [], 503);
                }
                $_SESSION = [];
                if (!oroconnect_rate_limit_allow('admin_otp_issue', strtolower($email), 5, 900, true)) {
                    jsonResponse(false, 'Too many verification requests. Please try again later.', [], 429);
                }
                try {
                    $issued = AdminLoginOtpService::issue(static::adminOtpDatabase(), (int)$user['id'], null,
                        static fn(string $to, #[SensitiveParameter] string $code): bool => static::deliverAdminOtp($to, $code),null,$provedVersion);
                    self::finishAdminOtpIssue($issued, false, (string)$user['email']);
                } catch (Throwable $e) {
                    unset($_SESSION['pending_admin_2fa']);
                    error_log('[admin OTP] Issuance failed.');
                    jsonResponse(false, 'Could not prepare administrator verification. Please log in again.', [], 503);
                }
            }

            oroconnect_session_start();
            if (!oroconnect_session_rotate()) {
                $_SESSION=[];
                jsonResponse(false,'Could not establish session. Please sign in again.',[],503);
            }
            $_SESSION = [
                'user_id' => (int) $user['id'],
            ];
            if ($provedVersion!==null) $_SESSION['auth_version']=$provedVersion;
            unset($user['password']);

            jsonResponse(true, 'Login successful.', [
                'user' => $user,
            ]);
        } catch (PDOException $e) {
            jsonResponse(false, 'Database error. Please try again later.', []);
        }
    }

    protected static function loginDatabase(): PDO { return getDatabase(); }

    protected static function verifyLoginPassword(#[SensitiveParameter] string $password, #[SensitiveParameter] string $hash): bool
    {
        return password_verify($password, $hash);
    }

    /** Injection seams keep test transports/faults outside normal configuration. */
    protected static function adminOtpDatabase(): PDO { return getDatabase(); }

    protected static function deliverAdminOtp(string $to, #[SensitiveParameter] string $code): bool
    {
        return MailService::sendAdminLoginOtp($to, $code);
    }

    private static function finishAdminOtpIssue(array $result, bool $resend, string $email = ''): void
    {
        if (!$result['ok']) {
            if ($result['clear_pending']) unset($_SESSION['pending_admin_2fa']);
            jsonResponse(false, $result['message'], $result['data'], $result['status']);
        }
        $_SESSION['pending_admin_2fa'] = $result['pending'];
        jsonResponse(true, $resend ? 'A new verification code was sent.' : 'Verification code sent.',
            $resend ? ['retry_after' => 60] : ['pending_2fa' => true, 'email' => $email]);
    }

    public static function verifyAdminOtp(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') jsonResponse(false, 'Method not allowed', [], 405);
        header('Cache-Control: no-store');
        oroconnect_session_start();
        $pending = AdminLoginOtpService::pending($_SESSION['pending_admin_2fa'] ?? null);
        if ($pending === null) {
            unset($_SESSION['pending_admin_2fa']);
            jsonResponse(false, 'Administrator verification is not pending. Please log in again.', [], 401);
        }
        $input = self::input();
        $otp = is_string($input['otp'] ?? null) ? trim($input['otp']) : null;
        if (!is_string($otp) || !preg_match('/^\d{6}$/D', $otp)) {
            jsonResponse(false, 'Enter the 6-digit verification code.', [], 422);
        }
        try {
            $result = AdminLoginOtpService::verify(static::adminOtpDatabase(), $pending, $otp);
            if (!$result['ok']) {
                // The pending challenge is server-issued and belongs to a known
                // administrator. Record only that the verification failed; the
                // submitted OTP and session/challenge values never enter audit data.
                oroconnect_audit_log('admin_login_otp_failed', (int) $pending['admin_id'], (int) $pending['admin_id'], ['method' => 'email_otp']);
                if ($result['clear_pending']) unset($_SESSION['pending_admin_2fa']);
                jsonResponse(false, $result['message'], $result['data'], $result['status']);
            }
            // The service returns success only after a confirmed consume commit.
            if (!oroconnect_session_rotate()) {
                $_SESSION = [];
                jsonResponse(false, 'Could not establish administrator session. Please log in again.', [], 503);
            }
            $_SESSION = ['user_id' => (int)$result['user']['id'], 'last_activity' => time()];
            if (isset($result['user']['auth_version'])) $_SESSION['auth_version']=$result['user']['auth_version'];
            unset($result['user']['auth_version']);
            oroconnect_audit_log('admin_login_success', (int)$result['user']['id'], (int)$result['user']['id'], ['method' => 'email_otp']);
            jsonResponse(true, 'Login successful.', ['user' => $result['user']]);
        } catch (Throwable $e) {
            error_log('[admin OTP] Verification failed.');
            jsonResponse(false, 'Could not verify the administrator code. Please retry.', [], 503);
        }
    }

    public static function resendAdminOtp(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') jsonResponse(false, 'Method not allowed', [], 405);
        header('Cache-Control: no-store');
        oroconnect_session_start();
        $pending = AdminLoginOtpService::pending($_SESSION['pending_admin_2fa'] ?? null);
        if ($pending === null) {
            unset($_SESSION['pending_admin_2fa']);
            jsonResponse(false, 'Administrator verification is not pending. Please log in again.', [], 401);
        }
        try {
            $issued = AdminLoginOtpService::issue(static::adminOtpDatabase(), $pending['admin_id'], $pending,
                static fn(string $to, #[SensitiveParameter] string $code): bool => static::deliverAdminOtp($to, $code),
                static fn(): bool => oroconnect_rate_limit_allow('admin_otp_resend', (string)$pending['admin_id'], 5, 900, true));
            self::finishAdminOtpIssue($issued, true);
        } catch (Throwable $e) {
            error_log('[admin OTP] Resend failed.');
            jsonResponse(false, 'Could not resend the administrator code. Please retry.', [], 503);
        }
    }

    /**
     * POST /register/email-otp/request
     * Body: email. Issues a single-use ownership code. Responses never reveal
     * whether the address is already registered.
     */
    public static function requestRegistrationOtp(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }

        $input = self::input();
        $email = RegistrationEmailOtpService::normalizeEmail($input['email'] ?? null);
        if ($email === '') {
            jsonResponse(false, 'Enter a valid email address.', [], 422);
        }

        try {
            if (!RegistrationEmailOtpService::throttleAllows($email,'otp')) {
                $failure=RegistrationEmailOtpService::throttleFailure();
                header('Retry-After: '.(string)$failure['retry_after']);
                jsonResponse(false,$failure['error'],['retry_after'=>$failure['retry_after']],$failure['status']);
            }
            $pdo = getDatabase();
            $issueLock=RegistrationEmailOtpService::acquireIssueLock($pdo,$email);
            if ($issueLock===null) jsonResponse(false,'Another code request is being processed. Please wait and try again.',['retry_after'=>5],503);
            try {
            $pdo->beginTransaction();
            try {
                $result = RegistrationEmailOtpService::requestOtp(
                    $pdo,
                    $email,
                    static fn (string $to, string $code): bool => MailService::sendRegistrationOtp($to, $code),
                    array_intersect_key($input, array_flip(['registration_challenge_id', 'registration_attempt_id']))
                );
                if (!$pdo->commit()) {
                    throw new PDOException('Registration OTP persistence could not be confirmed.');
                }
            } catch (\Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
            } finally { RegistrationEmailOtpService::releaseIssueLock($pdo,$issueLock); }

            if (!$result['ok']) {
                $data = [];
                if (isset($result['retry_after'])) {
                    $data['retry_after'] = $result['retry_after'];
                }
                jsonResponse(false, (string) ($result['error'] ?? 'Could not issue a verification code.'), $data, (int) ($result['status'] ?? 500));
            }

            header('Cache-Control: no-store');
            jsonResponse(true, 'If the address is valid, a verification code was sent.', [
                'retry_after' => $result['retry_after'],
                'registration_challenge_id' => $result['registration_challenge_id'],
                'registration_attempt_id' => $result['registration_attempt_id'],
                'expires_in' => $result['expires_in'],
            ]);
        } catch (PDOException $e) {
            jsonResponse(false, 'Could not issue a verification code. Please try again later.', [], 500);
        }
    }

    /**
     * POST /register/email-otp/verify
     * Body: email, otp, registration_challenge_id, registration_attempt_id.
     */
    public static function verifyRegistrationOtp(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }

        $input = self::input();
        $email = RegistrationEmailOtpService::normalizeEmail($input['email'] ?? null);
        $otp = trim((string) ($input['otp'] ?? ''));

        try {
            $pdo = getDatabase();
            $pdo->beginTransaction();
            try {
                $result = RegistrationEmailOtpService::verifyOtp($pdo, $email, $otp, $input);
                if (!$pdo->commit()) {
                    throw new PDOException('Registration OTP verification persistence could not be confirmed.');
                }
            } catch (\Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }

            if (!$result['ok']) {
                $data = [];
                if (isset($result['attempts_remaining'])) {
                    $data['attempts_remaining'] = $result['attempts_remaining'];
                }
                if (isset($result['retry_after'])) {
                    $data['retry_after'] = $result['retry_after'];
                }
                jsonResponse(false, (string) ($result['error'] ?? 'Verification failed.'), $data, (int) ($result['status'] ?? 422));
            }

            jsonResponse(true, 'Email address verified. You may now complete registration.', []);
        } catch (PDOException $e) {
            jsonResponse(false, 'Could not verify the code. Please try again later.', [], 500);
        }
    }

    /**
     * GET /me
     */
    public static function me(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }

        $user = oroconnect_current_user();
        if ($user === null) {
            jsonResponse(false, 'Authentication required.', [], 401);
        }

        require_once __DIR__ . '/../helpers/service_capabilities.php';
        $capabilityPdo = null;
        try {
            $capabilityPdo = getDatabase();
        } catch (Throwable $e) {
            // A capability lookup failure must preserve the authenticated user.
        }
        $user['service_capabilities'] = oroconnect_service_capabilities($capabilityPdo, $user);

        jsonResponse(true, 'Authenticated user loaded.', [
            'user' => $user,
        ]);
    }

    /**
     * POST /logout
     */
    public static function logout(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }

        $user = oroconnect_current_user();
        $destroyed = oroconnect_session_destroy();
        if ($destroyed && is_array($user) && ($user['role'] ?? null) === 'admin') {
            // Write after a confirmed session teardown so the event represents a
            // completed logout. The writer is best-effort and contains no cookie.
            oroconnect_audit_log('admin_logout', (int) $user['id'], (int) $user['id']);
        }
        jsonResponse(true, 'Logged out.', []);
    }
}
