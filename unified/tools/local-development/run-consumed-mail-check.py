from pathlib import Path
import importlib.util,json,os,subprocess
raise SystemExit('RETIRED_AFTER_AUTOMATIC_REVIEW_REJECTION_DO_NOT_RUN_DELIVERY_GUARD')
B=Path(__file__).resolve().parents[2];T=Path(__file__).parent
spec=importlib.util.spec_from_file_location('private_local',T/'local-test-access.py');h=importlib.util.module_from_spec(spec);spec.loader.exec_module(h);root,_,_=h.context()
env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','AWS_','EAS_','VITE_'))};env['OROCONNECT_UNIFIED_CONFIG']=str(root/'configuration.json')
r=subprocess.run(['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=openssl','-d','disable_functions=mail,fsockopen,pfsockopen,stream_socket_client,proc_open',str(T/'check-consumed-registration-mail.php')],env=env,capture_output=True,timeout=15,creationflags=subprocess.CREATE_NO_WINDOW)
assert r.returncode==0,'CONSUMED_GMAIL_GUARD_FAILED';v=json.loads(r.stdout);assert v['status']=='CONSUMED_REGISTRATION_GMAIL_GUARD_PASS'
out=B/'docs/verification/v15-integration-20261210-r1/GMAIL-CONSUMED-GUARD.json';assert not out.exists();out.write_text(json.dumps(v,indent=2)+'\n');print(json.dumps(v))
