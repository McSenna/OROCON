"""Create a separate transaction fixture;never alter personal accounts or policies."""
from pathlib import Path
import hashlib,importlib.util,json,os,subprocess,sys
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210';O=D/'DOCUMENT-SCREEN-FIXTURE-CONTEXT.json'
assert sys.argv[1:]in [[],['--v14-readiness-r5']]
v14=bool(sys.argv[1:])
if v14:O=D/'DOCUMENT-V14-SCREEN-FIXTURE-CONTEXT.json'
assert not O.exists(),'PRESERVE_DOCUMENT_FIXTURE_SETUP'
spec=importlib.util.spec_from_file_location('private_local_access',Path(__file__).with_name('local-test-access.py'));helper=importlib.util.module_from_spec(spec);spec.loader.exec_module(helper)
root,accounts,state=helper.context();assert state['status']in (['LOCALHOST_ONLY_READY','LOCALHOST_ONLY_RUNNING_READINESS_PENDING']if v14 else['LOCALHOST_ONLY_READY'])
pins={n:hashlib.sha256((root/n).read_bytes()).hexdigest()for n in ['configuration.json','accounts.json']}
env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','EXPO_PUBLIC_','VITE_','AWS_','EAS_'))};env['OROCONNECT_UNIFIED_CONFIG']=str(root/'configuration.json')
p=subprocess.run(['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql','-d','extension=mbstring','-d','memory_limit=64M',str(Path(__file__).with_name('fixture-document-screen-account.php')),*sys.argv[1:]],env=env,capture_output=True,timeout=20,creationflags=subprocess.CREATE_NO_WINDOW)
assert p.returncode==0,'ISOLATED_DOCUMENT_FIXTURE_CREATION_STOP'
report=json.loads(p.stdout);assert report['status']=='FRESH_LOCAL_DOCUMENT_SCREEN_AUTOMATION_FIXTURE_CREATED'
assert all(hashlib.sha256((root/n).read_bytes()).hexdigest()==pin for n,pin in pins.items()),'PERSONAL_ACCOUNTS_OR_POLICY_CHANGED'
report['actual_kyc_or_registration_approval_tested']=False;report['no_existing_account_activation_or_permission_changes']=True
O.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8');print(json.dumps(report))
