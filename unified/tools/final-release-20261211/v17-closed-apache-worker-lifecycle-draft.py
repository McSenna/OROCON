"""Bounded www-data Apache probe; no main service operation or runtime switch."""
from pathlib import Path
import hashlib,http.client,json,os,secrets,signal,socket,subprocess,time
ROOT=Path('/run/oroconnect-v17-closed-apache-r2')
SOURCE=Path('/opt/oroconnect-v17-closed-apache-20261211-r2')
UNIT='oroconnect-v17-closed-apache-20261211-r2.service'


def finish_component(result,child):
    # Capture the original outcome BEFORE cleanup. A late unit stop must not
    # replace it with a second exception and leave no component receipt.
    value=dict(result or dict(status='V17_NATIVE_CLOSED_APACHE_STOP_PRESERVE',
                             worker_safe_code='COMPONENT_RESULT_MISSING'))
    value.update(production_changed=False,cleanup_complete=False)
    def save(name):
        with (ROOT/name).open('x') as f:
            json.dump(value,f);f.flush();os.fsync(f.fileno())
    save('PENDING-COMPONENT-RESULT.json')
    previous={s:signal.getsignal(s) for s in (signal.SIGTERM,signal.SIGINT)}
    for s in previous:signal.signal(s,signal.SIG_IGN)
    outcome='PARENT_ALREADY_CLOSED'
    try:
        if child is not None and child.poll() is None:
            # Only the exact Popen child created by this worker, never a PID
            # lookup, process group, system service or unrelated Apache.
            child.send_signal(signal.SIGWINCH)
            try:
                child.wait(timeout=3);outcome='GRACEFUL_PARENT_CLOSE'
            except subprocess.TimeoutExpired:
                child.terminate()
                try:
                    child.wait(timeout=3);outcome='TERMINATED_OWNED_PARENT'
                except subprocess.TimeoutExpired:
                    child.kill();child.wait(timeout=2);outcome='KILLED_OWNED_PARENT'
    except Exception as e:
        value['cleanup_error_class']=type(e).__name__
        value['status']='V17_NATIVE_CLOSED_APACHE_STOP_PRESERVE'
        outcome='OWNED_PARENT_CLEANUP_STOP'
    finally:
        value['private_apache_parent_closed']=child is None or child.poll() is not None
        value['cleanup_complete']=value['private_apache_parent_closed']
        value['cleanup_outcome']=outcome
        value['sapi_identity_uid']=os.geteuid()
        if not value['cleanup_complete']:
            value['status']='V17_NATIVE_CLOSED_APACHE_STOP_PRESERVE'
        try:save('RESULT.json')
        finally:
            for s,handler in previous.items():signal.signal(s,handler)
    print(json.dumps(value),flush=True)
    return value

def main():
    assert os.geteuid()==33 and os.uname().nodename.split('.')[0]=='srv2145834','ACTUAL_APACHE_ACCOUNT_REQUIRED'
    assert Path('/proc/self/cgroup').read_text().strip()=='0::/system.slice/'+UNIT,'OWNED_COMPONENT_CGROUP_REQUIRED'
    cg=Path('/sys/fs/cgroup/system.slice')/UNIT
    assert int((cg/'memory.max').read_text())==768*1024**2 and int((cg/'memory.swap.max').read_text())==0,'BOUNDED_COMPONENT_MEMORY_REQUIRED'
    quota,period=map(int,(cg/'cpu.max').read_text().split());assert 0<quota<=period and len(os.sched_getaffinity(0))==1,'ONE_CPU_REQUIRED'
    params=json.loads((ROOT/'PARAMETERS.json').read_bytes());assert list(params)==['server_environment','extension_dir','tesseract_sha256','admin_sha256'],'FIXED_COMPONENT_PARAMETERS_REQUIRED'
    token=secrets.token_hex(32);child=None;result=None;start=time.monotonic()
    env={'PATH':'/usr/bin:/usr/sbin','LANG':'C.UTF-8'}
    def stop(*_):raise RuntimeError('EXPLICIT_COMPONENT_STOP')
    signal.signal(signal.SIGTERM,stop);signal.signal(signal.SIGINT,stop)
    with socket.socket()as port:port.bind(('127.0.0.1',33941))
    def request(method,body=None,headers=None):
        conn=http.client.HTTPConnection('127.0.0.1',33941,timeout=25)
        try:
            conn.request(method,'/probe.php',body,headers or{});r=conn.getresponse();raw=r.read(65537)
            assert len(raw)<=65536,'BOUNDED_COMPONENT_RESPONSE_REQUIRED'
            return r.status,json.loads(raw)
        finally:conn.close()
    try:
        fixture_code=r'''$im=imagecreatetruecolor(1300,480);$w=imagecolorallocate($im,255,255,255);$b=imagecolorallocate($im,0,0,0);imagefill($im,0,0,$w);$font='/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';imagettftext($im,42,0,45,110,$b,$font,'ANA FICTIONAL RESIDENT');imagettftext($im,30,0,45,210,$b,$font,'TEST DATA ONLY - NOT A REAL ID');imagettftext($im,30,0,45,310,$b,$font,'NO REAL PERSON OR BIOMETRIC DATA');imagepng($im,$argv[1]);imagedestroy($im);'''
        p=subprocess.run(['/usr/bin/php8.3','-n','-d','extension='+params['extension_dir']+'/gd.so','-r',fixture_code,str(ROOT/'fixture.png')],env=env,stdin=subprocess.DEVNULL,capture_output=True,timeout=10)
        assert p.returncode==0 and (ROOT/'fixture.png').stat().st_size<=100000,'FICTIONAL_PNG_CREATION_REQUIRED'
        image=(ROOT/'fixture.png').read_bytes();pin=hashlib.sha256(image).hexdigest()
        phpini='\n'.join(['extension_dir="'+params['extension_dir']+'"',*['extension='+v for v in ('mysqlnd','pdo','pdo_mysql','fileinfo','gd','mbstring')],
            'display_errors=Off','log_errors=On','zend.exception_ignore_args=On','memory_limit=96M','max_execution_time=25','upload_max_filesize=4M','post_max_size=5M',
            'allow_url_fopen=Off','session.auto_start=0','upload_tmp_dir="'+str(ROOT/'tmp')+'"','error_log="'+str(ROOT/'php.private.log')+'"',
            'disable_functions=mail,curl_exec,curl_multi_exec,fsockopen,pfsockopen,stream_socket_client'])+'\n'
        (ROOT/'php.ini').write_text(phpini)
        settings=['ServerRoot /etc/apache2','Listen 127.0.0.1:33941','ServerName 127.0.0.1','DefaultRuntimeDir '+str(ROOT),
            'PidFile '+str(ROOT/'apache.pid'),'ErrorLog '+str(ROOT/'apache.private.log'),'LogLevel warn','ServerTokens Prod','ServerSignature Off',
            'Timeout 30','KeepAlive Off',
            *['LoadModule '+a+' /usr/lib/apache2/modules/'+b for a,b in (('mpm_prefork_module','mod_mpm_prefork.so'),('authz_core_module','mod_authz_core.so'),('authz_host_module','mod_authz_host.so'),('env_module','mod_env.so'),('php_module','libphp8.3.so'))],
            'StartServers 1','MinSpareServers 1','MaxSpareServers 1','MaxRequestWorkers 2','MaxConnectionsPerChild 10',
            'PHPIniDir '+str(ROOT),'DocumentRoot '+str(SOURCE/'web'),'<Directory '+str(SOURCE/'web')+'>','Require local','AllowOverride None','Options -Indexes','</Directory>',
            '<FilesMatch "\\.php$">','SetHandler application/x-httpd-php','</FilesMatch>']
        settings+=['SetEnv '+key+' "'+value+'"'for key,value in params['server_environment'].items()]
        settings+=['SetEnv OROCONNECT_CLOSED_TOKEN '+token,'SetEnv OROCONNECT_CLOSED_FIXTURE_SHA256 '+pin,
            'SetEnv OROCONNECT_CLOSED_TESSERACT_SHA256 '+params['tesseract_sha256'],'SetEnv OROCONNECT_CLOSED_ADMIN_SHA256 '+params['admin_sha256']]
        config=ROOT/'httpd.conf';config.write_text('\n'.join(settings)+'\n')
        p=subprocess.run(['/usr/sbin/apache2','-t','-f',str(config)],env=env,stdin=subprocess.DEVNULL,capture_output=True,timeout=10)
        (ROOT/'syntax.private.log').write_bytes(p.stdout+p.stderr);assert p.returncode==0,'CLOSED_APACHE_CONFIG_SYNTAX_REQUIRED'
        with (ROOT/'process.private.log').open('xb')as log:
            child=subprocess.Popen(['/usr/sbin/apache2','-f',str(config),'-DFOREGROUND'],env=env,stdin=subprocess.DEVNULL,stdout=log,stderr=log,start_new_session=True)
            due=time.monotonic()+10
            while True:
                assert child.poll()is None,'PRIVATE_APACHE_START_EXIT'
                try:
                    with socket.create_connection(('127.0.0.1',33941),timeout=.2):break
                except OSError:
                    assert time.monotonic()<due,'PRIVATE_APACHE_START_TIMEOUT';time.sleep(.1)
            status,_=request('GET');assert status==404,'NONCELESS_COMPONENT_REQUEST_MUST_BE_DENIED'
            boundary='oro'+secrets.token_hex(12)
            body=('--'+boundary+'\r\nContent-Disposition: form-data; name="image"; filename="fictional.png"\r\nContent-Type: image/png\r\n\r\n').encode()+image+('\r\n--'+boundary+'--\r\n').encode()
            status,value=request('POST',body,{'Content-Type':'multipart/form-data; boundary='+boundary,'X-OroConnect-Probe':token})
            result=value|dict(http_status=status,nonceless_request_denied=True,seconds=round(time.monotonic()-start,1))
            assert status==200 and value.get('status')=='V17_NATIVE_CLOSED_APACHE_COMPONENTS_PASS','ACTUAL_CLOSED_APACHE_COMPONENT_ACCEPTANCE_REQUIRED'
    except Exception as e:
        result=(result or{})|dict(status='V17_NATIVE_CLOSED_APACHE_STOP_PRESERVE',worker_safe_code=str(e)if str(e).replace('_','').isalnum()else type(e).__name__,production_changed=False)
    finally:
        result=finish_component(result,child)
    return 0 if result and result['status']=='V17_NATIVE_CLOSED_APACHE_COMPONENTS_PASS'else 1

if __name__=='__main__':raise SystemExit(main())
