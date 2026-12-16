from pathlib import Path
import importlib.util,json,os,subprocess
B=Path(__file__).resolve().parents[2];O=B/'docs/verification/local-development-20261210/BASIC-MASTERLIST-FIXTURE-CONTEXT.json';assert not O.exists()
spec=importlib.util.spec_from_file_location('private_local',Path(__file__).with_name('local-test-access.py'));helper=importlib.util.module_from_spec(spec);spec.loader.exec_module(helper);root,accounts,state=helper.context()
env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','AWS_','EXPO_PUBLIC_','EAS_','VITE_'))};env['OROCONNECT_UNIFIED_CONFIG']=str(root/'configuration.json')
p=subprocess.run(['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql','-d','extension=mbstring',str(Path(__file__).with_name('fixture-basic-masterlist.php'))],env=env,capture_output=True,timeout=20,creationflags=subprocess.CREATE_NO_WINDOW)
assert p.returncode==0,'BASIC_FICTIONAL_FIXTURE_SETUP_STOP';result=json.loads(p.stdout);helper.private_acl(root/'BASIC-MASTERLIST-FIXTURES.PRIVATE.json');O.write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result))
