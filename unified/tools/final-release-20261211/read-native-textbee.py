"""One owner-only PHP/cURL usage GET, with secret passed over private stdin."""
from pathlib import Path
import ctypes,hashlib,importlib.util,json,os,subprocess
B=Path(__file__).resolve().parents[2]
O=B/'docs/verification/native-textbee-transport-20261211-r1.json'
ATTEMPT=B/'docs/verification/native-textbee-transport-20261211-r1.ATTEMPT.json'
assert not O.exists() and not ATTEMPT.exists(),'PRESERVE_EXISTING_NATIVE_READ'
assert os.name=='nt' and not ctypes.windll.shell32.IsUserAnAdmin(),'NORMAL_OWNER_REQUIRED'
identity=subprocess.run(['C:/Windows/System32/whoami.exe','/user','/fo','csv','/nh'],capture_output=True,check=True).stdout
assert b'S-1-5-21-525161491-3375695521-667585846-1001'in identity,'EXPECTED_OWNER_REQUIRED'
p=B/'tools/local-development/local-test-access.py';spec=importlib.util.spec_from_file_location('private_access_helpers',p);helper=importlib.util.module_from_spec(spec);spec.loader.exec_module(helper)
root=Path(os.environ['LOCALAPPDATA'])/'oroconnect-textbee-current-redmi'
assert root.resolve()==root and not root.is_junction()
helper.private_acl(root)
binding=root/'binding.PRIVATE.json';keyfile=root/'api-key.PRIVATE.txt'
helper.private_acl(binding);helper.private_acl(keyfile)
raw=helper.file_bytes(binding,16384)
assert hashlib.sha256(raw).hexdigest()=='4a8f3ec9e2bfe146c2906bdfaf497ae8c79476a57436c0b7a50d0766c8c9d2b3','BINDING_CHANGED'
key=helper.file_bytes(keyfile,512).decode('ascii')
assert len(key)==36 and key.startswith('txb_VZ4z') and key[4:].isalnum(),'EXACT_PRIVATE_KEY_REQUIRED'
certs=[Path('C:/xampp/apache/bin/curl-ca-bundle.crt'),Path('C:/xampp/php/extras/ssl/cacert.pem')]
ca=next((p for p in certs if p.is_file() and not p.is_symlink()),None)
assert ca is not None,'EXISTING_CA_BUNDLE_REQUIRED'
env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','AWS_','EXPO_','EAS_'))}
ATTEMPT.write_text(json.dumps({'status':'ONE_NATIVE_USAGE_GET_RESERVED_NO_SMS','max_gets':1,'max_posts':0,'production_changed':False})+'\n')
run=subprocess.run(['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=curl',
                    '-d','curl.cainfo='+str(ca),'-d','display_errors=0','-d','log_errors=0','-d','zend.exception_ignore_args=1',
                    str(B/'tools/final-release-20261211/native-textbee-usage-read.php')],
                   input=json.dumps({'api_key':key}).encode(),capture_output=True,env=env,timeout=25,creationflags=subprocess.CREATE_NO_WINDOW)
del key
try:result=json.loads(run.stdout)
except ValueError:result={'status':'NATIVE_READ_RESPONSE_UNCONFIRMED_PRESERVE','raw_output_printed':False,'production_changed':False}
result['exit_code']=run.returncode
O.write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result))
raise SystemExit(0 if result.get('status')=='NATIVE_PHP_CURL_TEXTBEE_USAGE_PASS' and run.returncode==0 else 1)
