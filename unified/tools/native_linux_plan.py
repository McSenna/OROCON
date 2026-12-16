"""Pure Linux acceptance command/configuration preparation; NO execution path.

The reviewed compatibility probe must establish actual binary/module/font paths.
This module neither starts services nor authorizes database operations.
"""
from pathlib import Path,PurePosixPath
import re,runpy

UNIT='oroconnect-unified-acceptance.service'
DB_PORT=33965
HTTP_PORT=33939
MIN_AVAILABLE=4*1024**3
RESERVE=2*1024**3
MEMORY_MAX=2*1024**3
TESTING_SECONDS=1200
CLEANUP_SECONDS=300
RUNTIME_SECONDS=1800
MODULE_ORDER=runpy.run_path(str(Path(__file__).with_name('php_runtime_requirements.py')))['LOAD_ORDER']

def token(value,length):
    if not isinstance(value,str)or not re.fullmatch('[a-f0-9]{'+str(length)+'}',value):
        raise ValueError('SERVER_GENERATED_TOKEN_REQUIRED')
    return value

def runtime(lab_id):return '/run/oroconnect-unified-acceptance-'+token(lab_id,16)
def source(source_pin):return '/opt/oroconnect-unified-acceptance-source-'+token(source_pin,64)

def account(name):
    if not isinstance(name,str)or not re.fullmatch('[a-z_][a-z0-9_-]{0,30}',name)or name in ('root','mysql','www-data'):
        raise ValueError('ISOLATED_DYNAMIC_USER_REQUIRED')
    return name

def properties(lab_id):
    root=runtime(lab_id);name=PurePosixPath(root).name
    return ['Type=exec','DynamicUser=yes','NoNewPrivileges=yes',
        'CPUAccounting=yes','MemoryAccounting=yes','CPUQuota=100%','CPUAffinity=0',
        'MemoryHigh=1536M','MemoryMax=2G','MemorySwapMax=0','Nice=10','IOWeight=10',
        'TasksMax=64','Restart=no','RuntimeMaxSec=1800','TimeoutStopSec=120',
        'KillMode=control-group','KillSignal=SIGTERM','SendSIGKILL=no',
        'ProtectSystem=strict','ProtectHome=yes','PrivateTmp=yes','PrivateDevices=yes',
        'PrivateNetwork=yes','RestrictAddressFamilies=AF_UNIX AF_INET AF_INET6',
        'IPAddressDeny=any','IPAddressAllow=localhost','RestrictSUIDSGID=yes',
        'ProtectKernelTunables=yes','ProtectKernelModules=yes','ProtectControlGroups=yes',
        'CapabilityBoundingSet=','UMask=0077','RuntimeDirectory='+name,
        'RuntimeDirectoryMode=0700','RuntimeDirectoryPreserve=yes',
        'WorkingDirectory='+root,
        'InaccessiblePaths=-/var/www -/var/lib/mysql -/run/mysqld -/etc/mysql -/etc/oroconnect']

def unit_command(lab_id,source_pin):
    # Proposed argv only. A reviewed outer custodian must verify absent attempt/
    # target, source integrity, host/unit metadata and >=4GiB BEFORE executing it.
    return ['/usr/bin/systemd-run','--quiet','--wait','--pipe','--collect',
        '--unit='+UNIT,*['--property='+p for p in properties(lab_id)],'--',
        '/usr/bin/python3','-I','-S','-B',source(source_pin)+'/tools/registration-native-linux.py',
        '--lab-id',token(lab_id,16),'--source-pin',token(source_pin,64)]

def initialize(lab_id,dynamic_user):
    root=runtime(lab_id)
    return ['/usr/bin/mariadb-install-db','--no-defaults','--basedir=/usr',
        '--datadir='+root+'/data','--auth-root-authentication-method=socket',
        '--auth-root-socket-user='+account(dynamic_user),'--skip-test-db','--skip-name-resolve',
        '--skip-networking']

def daemon(lab_id):
    root=runtime(lab_id)
    return ['/usr/sbin/mariadbd','--no-defaults','--basedir=/usr','--datadir='+root+'/data',
        '--socket='+root+'/database.sock','--pid-file='+root+'/database.pid',
        '--log-error='+root+'/database-error.log','--bind-address=127.0.0.1',
        '--port='+str(DB_PORT),'--skip-name-resolve','--skip-log-bin','--event-scheduler=OFF',
        '--sql-mode=STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION','--innodb-buffer-pool-size=32M',
        '--innodb-log-file-size=8M','--max-connections=12']

def bootstrap_client(lab_id,dynamic_user):
    return ['/usr/bin/mariadb','--no-defaults','--protocol=socket',
        '--socket='+runtime(lab_id)+'/database.sock','--user='+account(dynamic_user),
        '--batch','--skip-column-names']

def provisioning_sql(lab_id,password,stop_password):
    # Caller must independently bind this new Unix socket/datadir/process/cgroup
    # before sending SQL via stdin. No password or SQL is printed by this module.
    token(lab_id,16);token(password,64);token(stop_password,64)
    db='oroconnect_defense2_unified_'+lab_id;user='oc_unified_'+lab_id[:8]
    return ("CREATE DATABASE "+db+" CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\n"
        +"CREATE USER '"+user+"'@'127.0.0.1' IDENTIFIED BY '"+password+"';\n"
        +"GRANT ALL ON "+db+".* TO '"+user+"'@'127.0.0.1';\n"
        +"CREATE USER 'oro_unified_stop'@'127.0.0.1' IDENTIFIED BY '"+stop_password+"';\n"
        +"GRANT SHUTDOWN ON *.* TO 'oro_unified_stop'@'127.0.0.1';\n")

def shutdown(lab_id):
    # --defaults-file FIRST overrides ALL host option files. stop.ini is 0600,
    # inside this exact lab and contains only this instance's shutdown account.
    return ['/usr/bin/mariadb-admin','--defaults-file='+runtime(lab_id)+'/stop.ini','shutdown']

def php_flags(module_directory,explicit_modules,lab_id):
    if not isinstance(module_directory,str)or not re.fullmatch('/usr/lib/php/[0-9]{8}',module_directory):
        raise ValueError('REVIEWED_PHP_MODULE_DIRECTORY_REQUIRED')
    if not isinstance(explicit_modules,list)or len(set(explicit_modules))!=len(explicit_modules) \
        or any(name not in MODULE_ORDER for name in explicit_modules):
        raise ValueError('REVIEWED_PHP_MODULES_REQUIRED')
    if explicit_modules!=[m for m in MODULE_ORDER if m in explicit_modules]:
        raise ValueError('PHP_MODULE_DEPENDENCY_ORDER_REQUIRED')
    flags=['-n']
    for name in explicit_modules:flags+=['-d','extension='+module_directory+'/'+name+'.so']
    return flags+['-d','allow_url_fopen=0','-d','disable_functions=mail,fsockopen,pfsockopen,stream_socket_client',
        '-d','display_errors=0','-d','log_errors=1','-d','error_log='+runtime(lab_id)+'/php-errors.log',
        '-d','date.timezone=UTC','-d','memory_limit=128M','-d','upload_max_filesize=8M','-d','post_max_size=8M']

def configuration(lab_id,password,review_key,setup_token,font_path,font_pin):
    root=runtime(lab_id);token(password,64);token(review_key,64);token(setup_token,64);token(font_pin,64)
    font=PurePosixPath(font_path)
    if not font.is_relative_to('/usr/share/fonts')or '..'in font.parts or font.as_posix()!=font_path:
        raise ValueError('REVIEWED_SYNTHETIC_FONT_REQUIRED')
    return {'environment':'isolated-development','production_enabled':False,
        'provider_dispatch_enabled':False,'mail_transport':'fake','db_host':'127.0.0.1',
        'db_port':DB_PORT,'db_name':'oroconnect_defense2_unified_'+lab_id,
        'db_user':'oc_unified_'+lab_id[:8],'db_password':password,'private_root':root,
        'private_datadir':root+'/data','review_key':review_key,'identity_key_file':root+'/identity.key',
        'identity_key_id':'fictional-native-key','kyc_metadata_key_file':root+'/metadata.key',
        'kyc_metadata_key_id':'fictional-metadata-key','synthetic_reviewer_ids':[2],
        'setup_token':setup_token,'automatic_approval_fixture_setup':True,
        'synthetic_approval':{'enabled':False},'synthetic_font_path':font_path,
        'synthetic_font_sha256':font_pin,'tesseract_binary':'/usr/bin/tesseract'}

def application_environment(lab_id,setup_token=None):
    root=runtime(lab_id)
    env={'PATH':'/usr/sbin:/usr/bin:/sbin:/bin','LC_ALL':'C.UTF-8','TZ':'UTC',
        'HOME':root,'TMPDIR':root+'/scratch','OROCONNECT_UNIFIED_CONFIG':root+'/configuration.json',
        'OROCONNECT_ENV':'testing','OMP_NUM_THREADS':'1','OPENBLAS_NUM_THREADS':'1'}
    if setup_token is not None:env['OROCONNECT_UNIFIED_NATIVE_SETUP']=token(setup_token,64)
    return env

if __name__=='__main__':
    print('LINUX_NATIVE_PLAN_ONLY_NO_EXECUTION_APPROVAL')
    raise SystemExit(2)
