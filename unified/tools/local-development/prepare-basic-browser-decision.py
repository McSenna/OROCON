"""One fictional case for the actual compiled staff decision UI;no production or providers."""
from pathlib import Path
import importlib.util,json,os,subprocess
B=Path(__file__).resolve().parents[2];T=Path(__file__).parent
spec=importlib.util.spec_from_file_location('private_local',T/'local-test-access.py');h=importlib.util.module_from_spec(spec);spec.loader.exec_module(h);root,_,_=h.context()
s=(T/'fixture-basic-masterlist.php').read_text().replace('BASIC-MASTERLIST-FIXTURES.PRIVATE.json','BASIC-BROWSER-MASTERLIST.PRIVATE.json').replace("['approve','reject']as $scenario","['approve']as $scenario")
with(T/'fixture-basic-browser-masterlist.php').open('x',encoding='utf-8')as f:f.write(s)
env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','AWS_','EXPO_PUBLIC_','EAS_','VITE_'))};env['OROCONNECT_UNIFIED_CONFIG']=str(root/'configuration.json')
p=subprocess.run(['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql','-d','extension=mbstring',str(T/'fixture-basic-browser-masterlist.php')],env=env,capture_output=True,timeout=20,creationflags=subprocess.CREATE_NO_WINDOW)
assert p.returncode==0,'FICTIONAL_BROWSER_MASTERLIST_STOP';h.private_acl(root/'BASIC-BROWSER-MASTERLIST.PRIVATE.json')
s=(T/'check-basic-registration-r4.cjs').read_text().replace('BASIC-REGISTRATION-ACTUAL-HTTP-r4.json','BASIC-BROWSER-PENDING-FIXTURE-r1.json').replace('BASIC-MASTERLIST-FIXTURES-r2.PRIVATE.json','BASIC-BROWSER-MASTERLIST.PRIVATE.json').replace('basic-registration-http-r4','basic-browser-pending-r1').replace("['approve','reject']","['approve']")
start=s.index('  const request={intake_id:result.intake_id');end=s.index('\n }\n}',start)
s=s[:start]+"  fs.writeFileSync(path.join(attempt,'PENDING-CASE.PRIVATE.json'),JSON.stringify({intake:result.intake_id,email,revision:1,fictional_only:true}),{flag:'wx'});\n"+s[end:]
s=s.replace('ACTUAL_BASIC_MANUAL_REGISTRATION_HTTP_PASS','BASIC_PENDING_FIXTURE_FOR_BROWSER_PASS')
with(T/'check-basic-browser-pending.cjs').open('x',encoding='utf-8')as f:f.write(s)
s=(T/'run-basic-registration.py').read_text().replace('BASIC-REGISTRATION-HTTP-RESOURCE-r1.json','BASIC-BROWSER-PENDING-RESOURCE-r1.json').replace('BASIC-REGISTRATION-HTTP-r1.log','BASIC-BROWSER-PENDING-r1.log').replace('check-basic-registration.cjs','check-basic-browser-pending.cjs')
with(T/'run-basic-browser-pending.py').open('x',encoding='utf-8')as f:f.write(s)
print(json.dumps({'status':'ONE_FICTIONAL_BROWSER_CASE_PREPARED','fictional_masterlist_rows_created':1,'accounts_activated':0,'production_changed':False}))
