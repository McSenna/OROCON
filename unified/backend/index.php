<?php
/**
 * OROCONNECT - API entry point
 *
 * Reads the request path and HTTP method, then dispatches to the right controller.
 * Test with Postman:
 *   POST http://localhost/oroconnect/backend/register
 *   POST http://localhost/oroconnect/backend/login
 *   POST http://localhost/oroconnect/backend/document/create
 *   GET  http://localhost/oroconnect/backend/document/user/1
 *
 * If clean URLs fail, enable mod_rewrite in XAMPP and use .htaccess,
 * or call: POST http://localhost/oroconnect/backend/index.php/register
 */

declare(strict_types=1);

// Unified development candidate only. Refuse before legacy bootstrap, mail or DB.
require_once __DIR__.'/config/UnifiedDevelopment.php';
try {
    if(!defined('OROCONNECT_UNIFIED_ROUTER_ACTIVE')||OROCONNECT_UNIFIED_ROUTER_ACTIVE!==true)throw new RuntimeException('UNIFIED_ROUTER_REQUIRED');
    UnifiedDevelopment::admitHttp();
}
catch (Throwable) { http_response_code(503); header('Content-Type: application/json');
    echo '{"success":false,"message":"Unified development lab is not admitted."}'; exit; }

require_once __DIR__.'/helpers/exception.php';
oroconnect_install_error_handlers();
oroconnect_security_headers();
oroconnect_require_transport();
$security=oroconnect_security_config();
// Explicit origin list is necessary for credentials; CSRF is checked separately.
$requestOrigin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
if ($requestOrigin!=='' && in_array($requestOrigin,array_merge([$security['api_origin']],$security['cors_origins']),true)) {
    header('Access-Control-Allow-Origin: '.$requestOrigin);
    header('Access-Control-Allow-Credentials: true');
}
header('Vary: Origin');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-CSRF-Token');
header('Access-Control-Allow-Methods: GET, HEAD, POST, PUT, PATCH, DELETE, OPTIONS');

require_once __DIR__ . '/helpers/response.php';

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

/**
 * Resolve the route path from REQUEST_URI (e.g. "register", "document/create").
 */
function oroconnect_route_path(): string
{
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $path = '/' . trim($path, '/');

    // PATH_INFO style: /backend/index.php/register
    $pathInfo = $_SERVER['PATH_INFO'] ?? '';
    if (is_string($pathInfo) && $pathInfo !== '' && $pathInfo !== '/') {
        return trim($pathInfo, '/');
    }

    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    $scriptDir = rtrim($scriptDir, '/');

    // Strip base path (folder containing index.php), e.g. /oroconnect/backend
    if ($scriptDir !== '' && str_starts_with($path, $scriptDir)) {
        $path = substr($path, strlen($scriptDir)) ?: '/';
    }

    // Remove index.php if present
    $path = preg_replace('#/index\.php$#i', '', $path) ?? $path;
    $path = trim($path, '/');

    // Turn "index.php/register" into "register"
    if (str_starts_with(strtolower($path), 'index.php/')) {
        $path = substr($path, strlen('index.php/'));
    } elseif (strcasecmp($path, 'index.php') === 0) {
        return '';
    }

    if ($path !== '') {
        $parts = explode('/', $path);
        $parts = array_values(array_filter($parts, static fn ($s) => $s !== ''));
        return implode('/', $parts);
    }

    return '';
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$fullPath = oroconnect_route_path();
// Also fence the legacy dispatcher before CSRF/body parsing or controller loading.
if(CoreReleasePolicy::active(UnifiedDevelopment::configuration())&&CoreReleasePolicy::blocked($fullPath))
    jsonResponse(false,'Identity verification is unavailable pending institutional approval.',['code'=>'KYC_POLICY_APPROVAL_REQUIRED'],503);

// PHP can empty both POST and FILES when post_max_size is exceeded. Return a
// size error before field/CSRF parsing; no mutation or authorization is granted.
if ($method === 'POST' && in_array($fullPath, ['register', 'ocr/register-extract-id', 'ocr/extract-id', 'face/verify'], true)) {
    require_once __DIR__ . '/services/IdentityRequestLimits.php';
    if (IdentityRequestLimits::exceeded($_SERVER, (string) ini_get('post_max_size'))) {
        jsonResponse(false, 'The combined image upload is too large. Please choose smaller photos.', ['code' => 'UPLOAD_TOO_LARGE'], 413);
    }
}

require_once __DIR__.'/helpers/csrf.php';
if ($method==='GET' && $fullPath==='csrf-token') {
    jsonResponse(true,'Request security token loaded.',['csrf_token'=>oroconnect_csrf_token()]);
}
if (in_array($method,['POST','PUT','PATCH','DELETE'],true)) oroconnect_csrf_require();

/** @var array<string, array<string, array{0:string,1:string}>> $routes */
$routes = require __DIR__ . '/routes/api.php';

// GET /document/user/{numeric_id} → route key "document/user" + id argument
$routeKey = $fullPath;
$routeArg = null;

if ($method === 'GET' && preg_match('#^document/user/(\d+)$#', $fullPath, $m)) {
    $routeKey = 'document/user';
    $routeArg = (int) $m[1];
}
if ($method === 'GET' && preg_match('#^documents/my-requests/(\d+)$#', $fullPath, $m)) {
    $routeKey = 'documents/my-requests';
    $routeArg = (int) $m[1];
}

if ($method === 'GET' && preg_match('#^appointment/user/(\d+)$#', $fullPath, $m)) {
    $routeKey = 'appointment/user';
    $routeArg = (int) $m[1];
}

if ($method === 'GET' && preg_match('#^complaint/user/(\d+)$#', $fullPath, $m)) {
    $routeKey = 'complaint/user';
    $routeArg = (int) $m[1];
}
if ($method === 'GET' && preg_match('#^complaint/image/(\d+)$#', $fullPath, $m)) {
    $routeKey = 'complaint/image';
    $routeArg = (int) $m[1];
}
if ($method === 'GET' && preg_match('#^notifications/detail/(\d+)$#', $fullPath, $m)) {
    $routeKey = 'notifications/detail';
    $routeArg = (int) $m[1];
}
if ($method === 'GET' && preg_match('#^admin/activity-logs/(\d+)$#', $fullPath, $m)) {
    $routeKey = 'admin/activity-logs/detail';
    $routeArg = (int) $m[1];
}

if ($method === 'GET' && preg_match('#^ocr/detail/(\d+)$#', $fullPath, $m)) {
    $routeKey = 'ocr/detail';
    $routeArg = (int) $m[1];
}

if ($method === 'GET' && preg_match('#^face/detail/(\d+)$#', $fullPath, $m)) {
    $routeKey = 'face/detail';
    $routeArg = (int) $m[1];
}

if ($method === 'GET' && preg_match('#^face/selfie/(\d+)$#', $fullPath, $m)) {
    $routeKey = 'face/selfie';
    $routeArg = (int) $m[1];
}

if ($method === 'GET' && preg_match('#^face/id-image/(\d+)$#', $fullPath, $m)) {
    $routeKey = 'face/id-image';
    $routeArg = (int) $m[1];
}

if ($method === 'GET' && preg_match('#^verification/status/(\d+)$#', $fullPath, $m)) {
    $routeKey = 'verification/status';
    $routeArg = (int) $m[1];
}

if ($method === 'GET' && preg_match('#^verification/timeline/(\d+)$#', $fullPath, $m)) {
    $routeKey = 'verification/timeline';
    $routeArg = (int) $m[1];
}

if ($method === 'GET' && preg_match('#^resident/profile/(\d+)$#', $fullPath, $m)) {
    $routeKey = 'resident/profile';
    $routeArg = (int) $m[1];
}
if ($method === 'GET' && preg_match('#^resident/(\d+)$#', $fullPath, $m)) {
    $routeKey = 'resident';
    $routeArg = (int) $m[1];
}
if ($method === 'POST' && preg_match('#^admin/documents/(\d+)/approve$#', $fullPath, $m)) {
    $routeKey = 'admin/documents/approve';
    $routeArg = (int) $m[1];
}
if ($method === 'POST' && in_array($fullPath, ['admin/auth/verify-otp', 'admin/auth/resend-otp'], true)) {
    $routeKey = $fullPath;
}
if ($method === 'POST' && preg_match('#^admin/documents/(\d+)/reject$#', $fullPath, $m)) {
    $routeKey = 'admin/documents/reject';
    $routeArg = (int) $m[1];
}
if ($method === 'POST' && preg_match('#^admin/documents/(\d+)/update-status$#', $fullPath, $m)) {
    $routeKey = 'admin/documents/update-status';
    $routeArg = (int) $m[1];
}

if ($method === 'GET' && preg_match('#^admin/document-request/(\d+)/clearance-preview$#', $fullPath, $m)) {
    $routeKey = 'admin/document-request/clearance-preview';
    $routeArg = (int) $m[1];
}
if ($method === 'GET' && preg_match('#^admin/document-request/(\d+)/clearance-pdf$#', $fullPath, $m)) {
    $routeKey = 'admin/document-request/clearance-pdf';
    $routeArg = (int) $m[1];
}
if ($method === 'GET' && preg_match('#^admin/document-request/(\d+)/certification-pdf$#', $fullPath, $m)) {
    $routeKey = 'admin/document-request/certification-pdf';
    $routeArg = (int) $m[1];
}
if ($method === 'GET' && preg_match('#^admin/document-request/(\d+)/indigency-pdf$#', $fullPath, $m)) {
    $routeKey = 'admin/document-request/indigency-pdf';
    $routeArg = (int) $m[1];
}
if ($method === 'GET' && preg_match('#^admin/document-request/(\d+)/business-clearance-pdf$#', $fullPath, $m)) {
    $routeKey = 'admin/document-request/business-clearance-pdf';
    $routeArg = (int) $m[1];
}

if ($method === 'GET' && preg_match('#^admin/residents/(\d+)/documents$#', $fullPath, $m)) {
    $routeKey = 'admin/residents/documents';
    $routeArg = (int) $m[1];
}
if ($method === 'GET' && preg_match('#^admin/residents/(\d+)/appointments$#', $fullPath, $m)) {
    $routeKey = 'admin/residents/appointments';
    $routeArg = (int) $m[1];
}
if ($method === 'GET' && preg_match('#^admin/residents/(\d+)/complaints$#', $fullPath, $m)) {
    $routeKey = 'admin/residents/complaints';
    $routeArg = (int) $m[1];
}

if (!isset($routes[$method][$routeKey])) {
    header('HTTP/1.1 404 Not Found');
    jsonResponse(false, 'Route not found.', [
        'hint' => 'See routes/api.php (residents, documents, appointments, complaints, login, …).',
    ]);
}

[$className, $methodName] = $routes[$method][$routeKey];

require_once __DIR__ . '/controllers/' . $className . '.php';

if (!class_exists($className) || !method_exists($className, $methodName)) {
    header('HTTP/1.1 500 Internal Server Error');
    jsonResponse(false, 'Handler not found.', []);
}

/** Handlers below are only registered with a numeric path segment (see regex blocks above). */
$pathIdRequiredRoutes = [
    'document/user',
    'documents/my-requests',
    'appointment/user',
    'complaint/user',
    'complaint/image',
    'notifications/detail',
    'admin/activity-logs/detail',
    'ocr/detail',
    'face/detail',
    'face/selfie',
    'face/id-image',
    'verification/status',
    'verification/timeline',
    'resident/profile',
    'resident',
    'admin/documents/approve',
    'admin/documents/reject',
    'admin/documents/update-status',
    'admin/document-request/clearance-preview',
    'admin/document-request/clearance-pdf',
    'admin/document-request/certification-pdf',
    'admin/document-request/indigency-pdf',
    'admin/document-request/business-clearance-pdf',
    'admin/residents/documents',
    'admin/residents/appointments',
    'admin/residents/complaints',
];
if ($routeArg === null && in_array($routeKey, $pathIdRequiredRoutes, true)) {
    jsonResponse(false, 'A valid numeric id is required in the URL path.', [], 422);
}

if ($routeArg !== null) {
    call_user_func([$className, $methodName], $routeArg);
} else {
    call_user_func([$className, $methodName]);
}
