"""Shared isolated PHP capability contract; no PHP/application execution on import.
Derived from the pinned source audit, with explicit GD/crypto/PDF capabilities.
Optional SVG/barcode tooling is reported separately, never installed implicitly.
"""
import json

LOAD_ORDER=('mysqlnd','pdo','pdo_mysql','ctype','mbstring','fileinfo','gd','openssl','curl','iconv','libxml','xmlwriter')
REQUIRED_EXTENSIONS=('pdo_mysql','ctype','mbstring','fileinfo','gd','openssl','curl','iconv','xmlwriter','session','filter','hash','json','pcre','zlib')
REQUIRED_FUNCTIONS=("abs","acos","array_chunk","array_column","array_diff","array_diff_key","array_fill","array_fill_keys","array_filter","array_flip","array_intersect","array_intersect_key","array_is_list","array_key_exists","array_keys","array_map","array_merge","array_pop","array_push","array_reduce","array_replace","array_reverse","array_search","array_shift","array_slice","array_splice","array_sum","array_unique","array_unshift","array_values","atan2","base64_decode","base64_encode","basename","bin2hex","ceil","checkdate","chmod","chr","class_exists","clearstatcache","compact","count","crc32","ctype_alnum","ctype_digit","curl_close","curl_exec","curl_getinfo","curl_init","curl_setopt_array","date","date_parse","define","defined","dirname","end","error_get_last","error_log","error_reporting","explode","extension_loaded","fclose","fflush","file_exists","file_get_contents","fileperms","filesize","filter_var","flock","floor","flush","fopen","fread","fstat","fsync","ftruncate","function_exists","fwrite","gd_info","get_class","get_object_vars","getdate","getenv","getimagesize","getimagesizefromstring","getmypid","gmdate","gzcompress","gzinflate","gzuncompress","hash","hash_equals","hash_file","hash_hmac","header","hex2bin","hrtime","htmlspecialchars","http_response_code","hypot","iconv","ignore_user_abort","imagecolorallocate","imagecopyresampled","imagecreatefromstring","imagecreatetruecolor","imagedestroy","imagefill","imagejpeg","imagepng","imagesx","imagesy","imagettftext","implode","in_array","ini_get","ini_set","intdiv","is_array","is_bool","is_dir","is_executable","is_file","is_finite","is_float","is_int","is_link","is_numeric","is_object","is_readable","is_resource","is_scalar","is_string","is_uploaded_file","is_writable","json_decode","json_encode","json_last_error_msg","ksort","levenshtein","lstat","max","mb_check_encoding","mb_convert_encoding","mb_stripos","mb_strlen","mb_strtolower","mb_substr","microtime","min","mkdir","nl2br","number_format","ob_end_clean","ob_end_flush","ob_get_clean","ob_get_contents","ob_get_level","ob_start","openssl_decrypt","openssl_digest","openssl_encrypt","openssl_get_cipher_methods","ord","pack","parse_url","password_hash","password_verify","pathinfo","preg_match","preg_match_all","preg_quote","preg_replace","preg_replace_callback","preg_split","proc_close","proc_get_status","proc_open","proc_terminate","property_exists","putenv","rad2deg","random_bytes","random_int","rawurlencode","readfile","realpath","register_shutdown_function","rename","reset","restore_error_handler","rewind","round","rtrim","session_destroy","session_name","session_regenerate_id","session_set_cookie_params","session_start","session_status","session_write_close","set_error_handler","set_exception_handler","setcookie","sort","sprintf","str_contains","str_ends_with","str_pad","str_repeat","str_replace","str_split","str_starts_with","strcasecmp","strcmp","stream_get_contents","stream_get_meta_data","stream_set_blocking","strip_tags","stripos","strlen","strpos","strtolower","strtotime","strtoupper","strtr","substr","substr_compare","time","tmpfile","trim","ucfirst","ucwords","unlink","unpack","usleep","usort",)
REQUIRED_CLASSES=("Closure","DateTime","DateTimeImmutable","DateTimeZone","DomainException","ErrorException","InvalidArgumentException","LogicException","PDO","PDOException","RuntimeException","WeakMap","XMLWriter","finfo","stdClass",)
OPTIONAL_EXTENSIONS=('dom','SimpleXML','xml','bcmath','tokenizer')
DISABLED_FUNCTIONS=('mail','fsockopen','pfsockopen','stream_socket_client')
VERSION='oroconnect.php-runtime-capabilities.v1'


def probe_code():
    """Fixed source strings/names only, not a request or configuration reader."""
    # Each capability is reported before the caller evaluates the complete gate.
    return ("$e="+json.dumps(list(REQUIRED_EXTENSIONS))+";"
        "$f="+json.dumps(list(REQUIRED_FUNCTIONS))+";"
        "$c="+json.dumps(list(REQUIRED_CLASSES))+";"
        "$o="+json.dumps(list(OPTIONAL_EXTENSIONS))+";"
        "$d="+json.dumps(list(DISABLED_FUNCTIONS))+";"
        "$r=['extensions'=>array_map('extension_loaded',$e),"
        "'finfo'=>class_exists('finfo',false),'font'=>function_exists('imagettftext'),"
        "'process'=>function_exists('proc_open'),"
        "'missing_extensions'=>array_values(array_filter($e,fn($v)=>!extension_loaded($v))),"
        "'missing_functions'=>array_values(array_filter($f,fn($v)=>!function_exists($v))),"
        "'missing_classes'=>array_values(array_filter($c,fn($v)=>!class_exists($v,false))),"
        "'available_optional_extensions'=>array_values(array_filter($o,'extension_loaded')),"
        "'disabled_functions'=>array_values(array_filter($d,fn($v)=>!function_exists($v))),"
        "'pdo_mysql_driver'=>class_exists('PDO',false)&&in_array('mysql',PDO::getAvailableDrivers(),true),"
        "'aes_256_gcm'=>function_exists('openssl_get_cipher_methods')&&in_array('aes-256-gcm',openssl_get_cipher_methods(),true),"
        "'gd_png_jpeg_freetype'=>false];"
        "if(function_exists('gd_info')){$g=gd_info();$r['gd_png_jpeg_freetype']=($g['PNG Support']??false)&&($g['JPEG Support']??false)&&($g['FreeType Support']??false);}"
        "echo json_encode($r);")


def missing(ready):
    if not isinstance(ready,dict):
        return {'contract':['INVALID_CAPABILITY_REPORT']}
    expected=('missing_extensions','missing_functions','missing_classes')
    problems={key:ready.get(key,['MISSING_REPORT_FIELD'])for key in expected if ready.get(key)!=[]}
    for key in ('finfo','font','process','pdo_mysql_driver','aes_256_gcm','gd_png_jpeg_freetype'):
        if ready.get(key)is not True:problems[key]=['UNAVAILABLE']
    if ready.get('extensions')!=[True]*len(REQUIRED_EXTENSIONS):
        problems['extension_contract']=['INCOMPLETE']
    if ready.get('disabled_functions')!=list(DISABLED_FUNCTIONS):
        problems['denied_transport_contract']=['MISMATCH']
    return problems
