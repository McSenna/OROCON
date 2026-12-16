<?php
declare(strict_types=1);
if (PHP_SAPI!=='cgi-fcgi' || getenv('OROCONNECT_SESSION_PROBE')!=='1'
    || !str_starts_with(basename(session_save_path()),'oc_session_')) { http_response_code(403);exit('Forbidden.'); }
require_once __DIR__.'/../../helpers/exception.php';
oroconnect_install_error_handlers();oroconnect_security_headers();oroconnect_require_transport();
require_once __DIR__.'/../../helpers/csrf.php';
$action=$_SERVER['HTTP_X_TEST_ACTION']??'start';
if ($action==='exception') throw new PDOException('SYNTHETIC_SECRET SQL SELECT internal password, C:/private/path');
if ($action==='warning') trigger_error('SYNTHETIC_SECRET',E_USER_WARNING);
oroconnect_session_start();
if ($action==='logout') { oroconnect_csrf_require();oroconnect_session_destroy();jsonResponse(true,'Logged out.',[]); }
if ($action==='auth') { oroconnect_csrf_require();if (!session_regenerate_id(true)) throw new RuntimeException();$_SESSION=['synthetic_authority'=>true]; }
if ($action==='mutation') { oroconnect_csrf_require();jsonResponse(true,'Mutation accepted.',[]); }
jsonResponse(true,'Synthetic session.',['id'=>session_id(),'csrf_token'=>oroconnect_csrf_token(),'authority'=>$_SESSION['synthetic_authority']??false,'options'=>session_get_cookie_params()]);
