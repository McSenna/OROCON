<?php
declare(strict_types=1);
require_once __DIR__.'/CoreReleasePolicy.php';
/** Pure admission policy. A genuine vhost marker is a server/FastCGI parameter,
 * never an HTTP_X_* header. No forwarded header is trusted by this candidate.
 */
final class RegistrationHttpAdmission
{
    public static function admitted(array $c,array $server,string $sapi,?array $a=null):bool
    {
        foreach(['HTTP_FORWARDED','HTTP_X_FORWARDED_FOR','HTTP_X_FORWARDED_PROTO']as $key)if(isset($server[$key]))return false;
        require_once __DIR__.'/../services/BasicRegistrationProductionRuntime.php';
        if(BasicRegistrationProductionPolicy::active($c)){
            return ($c['environment']??null)==='genuine-development'&&($c['production_enabled']??null)===false
                &&($server['HTTP_HOST']??null)==='oroconnect.tech'
                &&BasicRegistrationProductionRuntime::httpAdmitted($c,$server,$sapi,$c['official_release']['sha256']??'');
        }
        if(CoreReleasePolicy::active($c)){
            $marker=hash('sha256','oroconnect-core-release:'.$c['db_name'].':'.CoreReleasePolicy::ORIGIN);
            return ($c['environment']??null)==='genuine-development'&&($c['production_enabled']??null)===false
                &&in_array($sapi,['apache2handler','fpm-fcgi'],true)&&($c['backend_sapi']??null)===$sapi
                &&($c['backend_port']??null)===443&&($server['HTTP_HOST']??null)==='oroconnect.tech'
                &&in_array(strtolower((string)($server['HTTPS']??'')),['on','1'],true)&&(string)($server['SERVER_PORT']??'')==='443'
                &&is_string($server['OROCONNECT_CORE_VHOST']??null)&&hash_equals($marker,$server['OROCONNECT_CORE_VHOST'])
                &&filter_var($server['REMOTE_ADDR']??'',FILTER_VALIDATE_IP)!==false;
        }
        if(($c['environment']??null)==='isolated-development'){
            if($sapi!=='cli-server')return false;
            if(($server['REMOTE_ADDR']??null)==='127.0.0.1'&&($server['HTTP_HOST']??null)==='127.0.0.1:33939'&&(string)($server['SERVER_PORT']??'')==='33939')return true;
            require_once __DIR__.'/LocalLanDevelopment.php';
            $p=LocalLanDevelopment::profile($c,time(),getenv('OROCONNECT_LOCAL_LAN_ENABLED'));
            return $p!==null && LocalLanDevelopment::admitted($p,$server);
        }
        if(($c['environment']??null)!=='genuine-development'||($c['production_enabled']??null)!==false||!$a
            ||($c['backend_sapi']??null)!==$sapi||!in_array($sapi,['cli-server','apache2handler','fpm-fcgi'],true)
            ||($server['HTTP_HOST']??null)!==parse_url($a['trial']['api_origin'],PHP_URL_HOST)
            ||!in_array(strtolower((string)($server['HTTPS']??'')),['on','1'],true)
            ||(string)($server['SERVER_PORT']??'')!==(string)($c['backend_port']??''))return false;
        if($sapi==='cli-server')return $c['backend_port']===33939&&($server['REMOTE_ADDR']??null)==='127.0.0.1';
        $marker=hash('sha256','oroconnect-genuine-development:'.$c['db_name'].':'.$a['trial']['api_origin']);
        return $c['backend_port']===443&&is_string($server['OROCONNECT_GENUINE_VHOST']??null)
            &&hash_equals($marker,$server['OROCONNECT_GENUINE_VHOST'])&&filter_var($server['REMOTE_ADDR']??'',FILTER_VALIDATE_IP)!==false;
    }
}
