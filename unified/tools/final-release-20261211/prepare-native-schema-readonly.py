"""Prepare next privileged read-only schema/runtime inventory. Runs nothing remote."""
from pathlib import Path
import ast,base64,hashlib,json,subprocess
B=Path(__file__).resolve().parents[2];T=B/'tools/final-release-20261211'
source=B/'backend/migrations/DocumentPdfMigrationPreflight.php'
php=source.read_text().replace("require_once __DIR__.'/DocumentPdfSchema.php';\n",'')
assert "require_once"not in php and php.startswith('<?php\ndeclare(strict_types=1);')
php+='''
$phase='READ_ONLY_SCHEMA_INVENTORY';$db=null;
try{
 $db=new PDO('mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=oro_live_v2;charset=utf8mb4','root','',[
  PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,
  PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false,PDO::ATTR_TIMEOUT=>3]);
 $db->exec('SET SESSION max_statement_time=2');$db->exec('SET SESSION TRANSACTION READ ONLY');$db->beginTransaction();
 $schema=DocumentPdfMigrationPreflight::inspect($db);$db->rollBack();$db=null;
 $extensions=[];foreach(['curl','pdo_mysql','fileinfo','gd','intl','mbstring','openssl','sodium','dom','xml','zip']as $name)$extensions[$name]=extension_loaded($name);
 echo json_encode(['status'=>'NATIVE_READ_ONLY_SCHEMA_RUNTIME_INVENTORY','schema'=>$schema,'php_cli_version'=>PHP_VERSION,'cli_extensions'=>$extensions,
  'native_web_runtime_tested'=>false,'database_connections'=>1,'resident_or_transaction_rows_read'=>0,'database_writes'=>0,'ddl_executed'=>false,'configuration_changed'=>false],JSON_THROW_ON_ERROR);
}catch(Throwable $e){if($db instanceof PDO&&$db->inTransaction())$db->rollBack();echo json_encode(['status'=>'STOP_PRESERVE_READ_ONLY_INVENTORY','phase'=>$phase,'database_writes'=>0,'ddl_executed'=>false]);exit(1);}
'''
# Parse the exact inline PHP locally without executing it or connecting to any DB.
check=subprocess.run(['C:/xampp/php/php.exe','-n','-d','display_errors=0','-l'],input=php,capture_output=True,text=True,timeout=10)
assert check.returncode==0,'INLINE_READ_ONLY_PHP_SYNTAX_REQUIRED'
payload=base64.b64encode(php.encode()).decode()
literal='(\n'+''.join(repr(payload[i:i+80])+'\n'for i in range(0,len(payload),80))+')'
code='''"""Root read-only: existing R11 custody,public PHP/Tesseract inventory and
five table/two column schema metadata. No resident values or private config.
"""
from pathlib import Path
import base64,hashlib,json,os,shutil,stat,subprocess
assert os.geteuid()==0 and os.uname().nodename.split('.')[0]=='srv2145834','EXPECTED_ROOT_HOST_REQUIRED'
def services():
 out={}
 for name in ('apache2.service','mariadb.service'):
  p=subprocess.run(['/usr/bin/systemctl','show',name,'--property=ActiveState,InvocationID','--no-pager'],capture_output=True,text=True,timeout=3,check=True)
  v=dict(line.split('=',1)for line in p.stdout.splitlines()if '='in line);assert v.get('ActiveState')=='active'and len(v.get('InvocationID',''))==32,'ACTIVE_CORE_SERVICE_REQUIRED';out[name]=v['InvocationID']
 return out
before=services()
for name,pin in {'oroconnect.conf':'324d89fb1ec37194abaf9839332d1ef0d3de5d028874a518652a22ec84723663','oroconnect-ssl.conf':'d7d39208d74b235495af725ca019582e6b98f3a2e33ac7b1f359c3b713436d32'}.items():
 p=Path('/etc/apache2/sites-available')/name;s=p.lstat();assert p.resolve()==p and stat.S_ISREG(s.st_mode)and s.st_uid==0 and s.st_nlink==1 and not s.st_mode&0o022 and s.st_size<32768,'R11_VHOST_CUSTODY_REQUIRED';assert hashlib.sha256(p.read_bytes()).hexdigest()==pin,'PRESERVE_CHANGED_R11_VHOST'
native={'present':False,'version':None,'sha256':None,'ocr_executed':False}
binary=shutil.which('tesseract',path='/usr/bin:/bin')
if binary:
 p=Path(binary).resolve();s=p.stat();assert stat.S_ISREG(s.st_mode)and s.st_uid==0 and not s.st_mode&0o022 and s.st_size<33554432,'SYSTEM_TESSERACT_CUSTODY_REQUIRED'
 r=subprocess.run([str(p),'--version'],capture_output=True,text=True,timeout=3,check=True);first=r.stdout.splitlines()[0]if r.stdout else''
 assert first.startswith('tesseract ')and len(first)<120,'BOUNDED_TESSERACT_VERSION_REQUIRED'
 native.update(present=True,version=first,sha256=hashlib.sha256(p.read_bytes()).hexdigest())
script=base64.b64decode(__PHP__,validate=True)
assert hashlib.sha256(script).hexdigest()=='__PHP_SHA__','INLINE_READ_ONLY_SOURCE_PIN_REQUIRED'
r=subprocess.run(['/usr/bin/php8.3','-d','auto_prepend_file=','-d','auto_append_file=','-d','display_errors=0','-d','log_errors=0'],input=script,capture_output=True,timeout=15)
assert len(r.stdout)<=16384,'BOUNDED_SCHEMA_INVENTORY_REQUIRED'
result=json.loads(r.stdout);assert r.returncode==0 and result.get('status')=='NATIVE_READ_ONLY_SCHEMA_RUNTIME_INVENTORY','PRESERVE_SCHEMA_INVENTORY_FAILURE'
assert services()==before,'CORE_SERVICE_GENERATION_CHANGED_PRESERVE'
result.update(tesseract=native,r11_vhost_hashes_match=True,core_service_generations_unchanged=True,private_configuration_read=False,identity_images_processed=0,sms_sent=0,model_requests=0,files_changed=0,services_restarted=False,production_changed=False)
print(json.dumps(result))
'''.replace('__PHP__',literal).replace('__PHP_SHA__',hashlib.sha256(php.encode()).hexdigest())
ast.parse(code)
script=T/'read-native-schema-runtime-inventory.py';command=T/'READ-NATIVE-SCHEMA-RUNTIME.COMMAND.txt'
assert not script.exists()and not command.exists()
script.write_text(code,encoding='utf-8',newline='\n')
shell="(\nset +x\nset +v\nset -eu\nif /usr/bin/timeout --foreground 35s /usr/bin/python3 -I -S -B - <<'ORO_NATIVE_SCHEMA_READ_ONLY'\n"+code+"ORO_NATIVE_SCHEMA_READ_ONLY\nthen oro_native_exit=0; else oro_native_exit=$?; fi\nprintf 'NATIVE_SCHEMA_READONLY_EXIT_CODE=%s\\n' \"$oro_native_exit\"\nexit \"$oro_native_exit\"\n)\n"
command.write_text(shell,encoding='utf-8',newline='\n')
receipt={'status':'PRIVILEGED_READ_ONLY_SCHEMA_RUNTIME_INVENTORY_PREPARED_NOT_EXECUTED','command_sha256':hashlib.sha256(command.read_bytes()).hexdigest(),'inline_php_syntax':'PASS','embedded_preflight_source_sha256':hashlib.sha256(source.read_bytes()).hexdigest(),'database_connections':0,'schema_ddl_executed':False,'production_changed':False,'sms_sent':0,'native_approved_application_runtime_tested':False}
out=B/'docs/verification/final-native-schema-inventory-prepared-20261211.json';assert not out.exists();out.write_text(json.dumps(receipt,indent=2)+'\n');print(json.dumps(receipt))
