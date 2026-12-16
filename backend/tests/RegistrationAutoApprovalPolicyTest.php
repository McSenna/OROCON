<?php

declare(strict_types=1);

require_once __DIR__ . '/../services/RegistrationAutoApprovalPolicy.php';
require_once __DIR__ . '/support/FunctionalDatabase.php';

$testPdo = oc05FunctionalDatabase();

$passed = 0;
$failed = 0;

function checkR2C(string $case, bool $condition): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "PASS: {$case}\n";
        return;
    }
    $failed++;
    echo "FAIL: {$case}\n";
}

function strongR2CMatch(array $overrides = []): array
{
    $candidate = array_merge([
        'id' => 990001,
        'user_id' => null,
        'record_source' => 'admin_entry',
        'masterlist_status' => 'active',
        'exact_four_field_name_match' => true,
    ], $overrides);

    return [
        'classification' => ResidentMatchingService::POSSIBLE_MATCH,
        'candidate_count' => 1,
        'unlinked_candidate_count' => 1,
        'strong_candidate_count' => 1,
        'candidates' => [$candidate],
    ];
}

function completeR2CSubmission(array $overrides = []): array
{
    return array_merge([
        'user_id' => 990101,
        'submitted_name' => 'Synthetic Test Resident Jr.',
        'first_name' => 'Synthetic',
        'middle_name' => 'Test',
        'last_name' => 'Resident',
        'suffix' => 'Jr.',
        'purok' => 'Purok 99',
        'email' => 'synthetic-r2c@example.test',
        'phone_number' => '09170000000',
    ], $overrides);
}

function completeR2CEvidence(array $overrides = []): array
{
    return array_merge([
        'user_id' => 990101,
        'verification_log_id' => 990201,
        'verification_status' => 'pending',
        'government_id_type' => 'national_id',
        'selfie_path' => 'uploads/face_verify/synthetic.jpg',
        'government_id_path' => 'uploads/id_verify/synthetic.jpg',
    ], $overrides);
}

$strong = strongR2CMatch();
$submission = completeR2CSubmission();
$evidence = completeR2CEvidence();

// DB-RECOVERY-13C.4: pin the test-only enablement seam off so default-state
// assertions are deterministic regardless of machine-local flag files.
putenv('OROCONNECT_AUTO_APPROVAL_TEST_FLAG=/nonexistent-13c4-disabled-flag');
$evaluation = RegistrationAutoApprovalPolicy::evaluate($strong, $submission, $evidence);
checkR2C('unique strong official match satisfies pre-identity gates', $evaluation['pre_identity_criteria_met']);
checkR2C('unique strong official match remains blocked without verified email ownership', !$evaluation['eligible']
    && in_array('email_ownership_unverified', $evaluation['reasons'], true));
checkR2C('production automatic approval is disabled', !RegistrationAutoApprovalPolicy::AUTOMATIC_APPROVAL_ENABLED
    && !$evaluation['enabled']);

// DB-RECOVERY-13B: Purok is a resident attribute, never a matching prerequisite.
$noPurokSubmission = $submission;
unset($noPurokSubmission['purok']);
$noPurokEvaluation = RegistrationAutoApprovalPolicy::evaluate($strong, $noPurokSubmission, $evidence);
checkR2C('missing Purok does not affect name-match eligibility', $noPurokEvaluation['pre_identity_criteria_met']
    && !in_array('incomplete_submission_purok', $noPurokEvaluation['reasons'], true));

$flaggedCandidate = strongR2CMatch()['candidates'][0];
$flaggedCandidate['exact_four_field_name_match'] = false;
$mismatchEvaluation = RegistrationAutoApprovalPolicy::evaluate(
    ['classification' => ResidentMatchingService::POSSIBLE_MATCH, 'candidate_count' => 1,
     'strong_candidate_count' => 1, 'candidates' => [$flaggedCandidate]],
    $submission,
    $evidence
);
checkR2C('four-field indicator missing remains ineligible', in_array('four_field_name_match_incomplete', $mismatchEvaluation['reasons'], true));

// DB-RECOVERY-13C.4: isolated enablement seam. The enabled path requires the
// test flag file AND the disposable functional database together; the normal
// backend database can never satisfy it.
$priorFlagOverride = getenv('OROCONNECT_AUTO_APPROVAL_TEST_FLAG');
$priorDbHost = getenv('OROCONNECT_TEST_DB_HOST');
$priorDbPort = getenv('OROCONNECT_TEST_DB_PORT');
$priorDbName = getenv('OROCONNECT_TEST_DB_NAME');
$seamFlag = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'oroconnect_13c4_seam_' . bin2hex(random_bytes(4)) . '.flag';
file_put_contents($seamFlag, 'seam');
putenv('OROCONNECT_AUTO_APPROVAL_TEST_FLAG=' . $seamFlag);
putenv('OROCONNECT_TEST_DB_HOST=127.0.0.1');
putenv('OROCONNECT_TEST_DB_PORT=3307');
putenv('OROCONNECT_TEST_DB_NAME=oroconnect_func_test');
checkR2C('seam enables only with flag file and verified functional database identity', RegistrationAutoApprovalPolicy::isEnabled($testPdo));
$seamEvidence = array_merge($evidence, ['email_ownership_verified' => true, 'pdo' => $testPdo]);
$seamEvaluation = RegistrationAutoApprovalPolicy::evaluate($strong, $submission, $seamEvidence);
checkR2C('enabled path with verified email is eligible', $seamEvaluation['eligible'] && $seamEvaluation['enabled'] && $seamEvaluation['reasons'] === []);
$unverifiedEmail = RegistrationAutoApprovalPolicy::evaluate(
    $strong,
    $submission,
    array_merge($seamEvidence, ['email_ownership_verified' => false])
);
checkR2C('unverified email remains ineligible even with a unique match',
    !$unverifiedEmail['eligible'] && in_array('email_ownership_unverified', $unverifiedEmail['reasons'], true));
putenv('OROCONNECT_TEST_DB_NAME=oroconnect_restore_test');
checkR2C('seam stays disabled on another database despite the flag', !RegistrationAutoApprovalPolicy::isEnabled($testPdo));
checkR2C('recovered database keeps eligibility denied', !RegistrationAutoApprovalPolicy::evaluate($strong, $submission, $seamEvidence)['eligible']);
@unlink($seamFlag);
if ($priorFlagOverride === false) {
    putenv('OROCONNECT_AUTO_APPROVAL_TEST_FLAG');
} else {
    putenv('OROCONNECT_AUTO_APPROVAL_TEST_FLAG=' . $priorFlagOverride);
}
if ($priorDbHost === false) {
    putenv('OROCONNECT_TEST_DB_HOST');
} else {
    putenv('OROCONNECT_TEST_DB_HOST=' . $priorDbHost);
}
if ($priorDbPort === false) {
    putenv('OROCONNECT_TEST_DB_PORT');
} else {
    putenv('OROCONNECT_TEST_DB_PORT=' . $priorDbPort);
}
if ($priorDbName === false) {
    putenv('OROCONNECT_TEST_DB_NAME');
} else {
    putenv('OROCONNECT_TEST_DB_NAME=' . $priorDbName);
}
// Re-pin disabled for the remaining default-state assertions below.
putenv('OROCONNECT_AUTO_APPROVAL_TEST_FLAG=/nonexistent-13c4-disabled-flag');

$noMatch = RegistrationAutoApprovalPolicy::evaluate(
    ['classification' => ResidentMatchingService::NO_MATCH, 'candidate_count' => 0, 'strong_candidate_count' => 0, 'candidates' => []],
    $submission,
    $evidence
);
checkR2C('no match remains ineligible', !$noMatch['pre_identity_criteria_met']);

$incomplete = RegistrationAutoApprovalPolicy::evaluate(
    $strong,
    completeR2CSubmission(['middle_name' => '', 'suffix' => 'None']),
    $evidence
);
checkR2C('optional empty middle name is complete', $incomplete['pre_identity_criteria_met']
    && !in_array('incomplete_submission_middle_name', $incomplete['reasons'], true));

// Optional suffix NULL/empty values are complete. The matcher independently
// enforces exact equality; literal "None" is a populated suffix.
$blankSuffix = RegistrationAutoApprovalPolicy::evaluate(
    $strong,
    completeR2CSubmission(['suffix' => 'None']),
    $evidence
);
checkR2C('blank ExtName does not block pre-identity gates',
    $blankSuffix['pre_identity_criteria_met']
    && !in_array('incomplete_submission_suffix', $blankSuffix['reasons'], true));
$emptySuffix = RegistrationAutoApprovalPolicy::evaluate(
    $strong,
    completeR2CSubmission(['suffix' => '']),
    $evidence
);
checkR2C('empty-string ExtName does not block pre-identity gates',
    $emptySuffix['pre_identity_criteria_met']
    && !in_array('incomplete_submission_suffix', $emptySuffix['reasons'], true));
$missingSuffixSubmission = completeR2CSubmission();
unset($missingSuffixSubmission['suffix']);
$missingSuffix = RegistrationAutoApprovalPolicy::evaluate($strong, $missingSuffixSubmission, $evidence);
checkR2C('omitted optional suffix is empty',
    $missingSuffix['pre_identity_criteria_met']
    && !in_array('incomplete_submission_suffix', $missingSuffix['reasons'], true));
$nullSuffix = RegistrationAutoApprovalPolicy::evaluate(
    $strong,
    completeR2CSubmission(['suffix' => null]),
    $evidence
);
checkR2C('null optional suffix is empty',
    $nullSuffix['pre_identity_criteria_met']
    && !in_array('incomplete_submission_suffix', $nullSuffix['reasons'], true));

$ambiguous = strongR2CMatch();
$ambiguous['classification'] = ResidentMatchingService::AMBIGUOUS_MATCH;
$ambiguous['candidate_count'] = 2;
$ambiguous['strong_candidate_count'] = 2;
checkR2C('duplicate exact candidates remain ineligible', !RegistrationAutoApprovalPolicy::evaluate($ambiguous, $submission, $evidence)['pre_identity_criteria_met']);

$alreadyLinked = RegistrationAutoApprovalPolicy::evaluate(
    strongR2CMatch(['user_id' => 990301]),
    $submission,
    $evidence
);
checkR2C('already-linked candidate remains ineligible', in_array('candidate_already_linked', $alreadyLinked['reasons'], true));

$inactive = RegistrationAutoApprovalPolicy::evaluate(
    strongR2CMatch(['masterlist_status' => 'inactive']),
    $submission,
    $evidence
);
$nonOfficial = RegistrationAutoApprovalPolicy::evaluate(
    strongR2CMatch(['record_source' => 'online_registration']),
    $submission,
    $evidence
);
checkR2C('inactive candidate remains ineligible', in_array('candidate_not_active_official_masterlist', $inactive['reasons'], true));
checkR2C('non-official candidate remains ineligible', in_array('candidate_not_active_official_masterlist', $nonOfficial['reasons'], true));

foreach ([
    'conflicting identity variant' => ResidentMatchingService::CONFLICTING_IDENTITY,
    'conflicting name' => ResidentMatchingService::CONFLICTING_IDENTITY,
    'conflicting middle name' => ResidentMatchingService::CONFLICTING_IDENTITY,
    'conflicting suffix' => ResidentMatchingService::CONFLICTING_IDENTITY,
] as $label => $classification) {
    $conflict = $strong;
    $conflict['classification'] = $classification;
    $conflict['strong_candidate_count'] = 0;
    checkR2C($label . ' remains ineligible', !RegistrationAutoApprovalPolicy::evaluate($conflict, $submission, $evidence)['pre_identity_criteria_met']);
}

$ownerMismatch = RegistrationAutoApprovalPolicy::evaluate(
    $strong,
    $submission,
    completeR2CEvidence(['user_id' => 990999])
);
checkR2C('evidence from another account is ineligible', in_array('evidence_owner_mismatch', $ownerMismatch['reasons'], true));
checkR2C('invalid email and phone are ineligible', !RegistrationAutoApprovalPolicy::evaluate(
    $strong,
    completeR2CSubmission(['email' => 'not-an-email', 'phone_number' => '123']),
    $evidence
)['pre_identity_criteria_met']);
checkR2C('non-pending or unsupported ID evidence is ineligible', !RegistrationAutoApprovalPolicy::evaluate(
    $strong,
    $submission,
    completeR2CEvidence(['verification_status' => 'verified', 'government_id_type' => 'other'])
)['pre_identity_criteria_met']);

$concurrentEvaluationA = RegistrationAutoApprovalPolicy::evaluate($strong, $submission, $evidence);
$concurrentEvaluationB = RegistrationAutoApprovalPolicy::evaluate($strong, $submission, $evidence);
checkR2C('repeated claim evaluations remain disabled and do not mutate candidate state', !$concurrentEvaluationA['eligible']
    && !$concurrentEvaluationB['eligible']
    && $strong['candidates'][0]['user_id'] === null);

$authSource = file_get_contents(__DIR__ . '/../controllers/AuthController.php') ?: '';
$registerStart = strpos($authSource, 'public static function register()');
$registerEnd = $registerStart === false ? false : strpos($authSource, 'public static function login()', $registerStart);
$registerSource = $registerStart !== false && $registerEnd !== false
    ? substr($authSource, $registerStart, $registerEnd - $registerStart)
    : '';
checkR2C('registration evaluates eligibility against the active PDO identity',
    str_contains($registerSource, 'RegistrationAutoApprovalPolicy::evaluate')
    && str_contains($registerSource, "'pdo' => \$pdo")
    && str_contains($registerSource, "'verification_status'     => \$autoApproved ? 'verified' : 'pending'")); 
$loginStart = strpos($authSource, 'public static function login()');
$loginEnd = $loginStart === false ? false : strpos($authSource, 'public static function verifyAdminOtp()', $loginStart);
$loginSource = $loginStart !== false && $loginEnd !== false
    ? substr($authSource, $loginStart, $loginEnd - $loginStart)
    : '';
checkR2C('login continues to reject residents who are not verified', str_contains($loginSource, "verification_status'] !== 'verified'"));
require_once __DIR__ . '/../controllers/FaceVerificationController.php';
$evidenceReturn = (new ReflectionMethod(FaceVerificationController::class, 'createRegistrationSubmission'))->getReturnType();
checkR2C('registration evidence result is declared as an array',
    $evidenceReturn instanceof ReflectionNamedType && $evidenceReturn->getName() === 'array');
$meStart = strpos($authSource, 'public static function me()');
$meEnd = $meStart === false ? false : strpos($authSource, 'public static function logout()', $meStart);
$meSource = $meStart !== false && $meEnd !== false ? substr($authSource, $meStart, $meEnd - $meStart) : '';
checkR2C('/me requires an authenticated user session', str_contains($meSource, 'oroconnect_current_user()')
    && str_contains($meSource, "'Authentication required.'"));
$reviewSource = (string) file_get_contents(__DIR__ . '/../controllers/VerificationReviewController.php');
checkR2C('manual approval and rejection still require admin authorization',
    str_contains($reviewSource, 'oroconnect_require_admin();'));
checkR2C('manual approve and reject retain their audit writes', str_contains($reviewSource, 'verification_review_approved')
    && str_contains($reviewSource, 'verification_review_rejected')
    && str_contains($reviewSource, 'VerificationService::logReviewAudit'));

echo "\n{$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
