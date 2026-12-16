"""Install locked public SDK in a new private directory; no AWS credentials/calls."""
import hashlib,json,os,shutil,subprocess,time,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1];REPORT=ROOT/'reports/module01b-build-recovery';DEST=ROOT/'provider-sdk-recovery'
PHP='C:/xampp/php/php.exe';COMPOSER='C:/composer/composer.phar'
FLAGS=['-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=openssl','-d','extension=curl','-d','extension=mbstring','-d','extension=zip']
def main():
    if DEST.exists():raise RuntimeError('SDK_RECOVERY_DESTINATION_EXISTS')
    probe='echo json_encode(["php"=>PHP_VERSION,"openssl"=>extension_loaded("openssl"),"curl"=>extension_loaded("curl"),"simplexml"=>extension_loaded("simplexml"),"zip"=>extension_loaded("zip")]);'
    p=subprocess.run([PHP,*FLAGS,'-r',probe],capture_output=True,text=True,check=True); capabilities=json.loads(p.stdout)
    if not all(capabilities[k] for k in ['openssl','curl','simplexml','zip']):raise RuntimeError('SDK_PHP_EXTENSION_UNAVAILABLE')
    probes=[]
    for url in ['https://repo.packagist.org/packages.json','https://api.github.com/repos/aws/aws-sdk-php']:
        started=time.monotonic()
        with urllib.request.urlopen(urllib.request.Request(url,headers={'User-Agent':'OroConnect-development-sdk-review'}),timeout=20) as r:
            assert r.status==200;r.read(1024);probes.append({'url':url,'status':r.status,'seconds':round(time.monotonic()-started,2),'tls_verified':True})
    DEST.mkdir()
    for name in ['composer.json','composer.lock']:shutil.copyfile(ROOT/'provider-sdk'/name,DEST/name)
    lock_pin=hashlib.sha256((DEST/'composer.lock').read_bytes()).hexdigest()
    env={k:v for k,v in os.environ.items() if k not in ['COMPOSER_AUTH','AWS_ACCESS_KEY_ID','AWS_SECRET_ACCESS_KEY','AWS_SESSION_TOKEN','AWS_PROFILE']}
    env.update({'COMPOSER_HOME':str(ROOT/'.build/composer-recovery-home'),'COMPOSER_CACHE_DIR':str(ROOT/'.build/composer-recovery-cache'),'COMPOSER_NO_INTERACTION':'1','COMPOSER_MAX_PARALLEL_HTTP':'2','COMPOSER_MAX_PARALLEL_PROCESSES':'1','COMPOSER_PROCESS_TIMEOUT':'120','AWS_EC2_METADATA_DISABLED':'true'})
    command=[PHP,*FLAGS,COMPOSER,'install','--no-interaction','--no-scripts','--no-plugins','--prefer-dist','--no-progress']
    with (REPORT/'SDK-INSTALL.txt').open('xb') as log:
        start=time.monotonic();p=subprocess.run(command,cwd=DEST,env=env,stdout=log,stderr=log)
    result={'php':capabilities,'network':probes,'command':command,'exit_code':p.returncode,'seconds':round(time.monotonic()-start,2),'lockfile_unchanged':hashlib.sha256((DEST/'composer.lock').read_bytes()).hexdigest()==lock_pin,'autoload_present':(DEST/'vendor/autoload.php').is_file(),'tls_verification_disabled':False,'live_provider_calls':0}
    (REPORT/'SDK-INSTALL.json').write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result,indent=2))
if __name__=='__main__':main()
