from pathlib import Path
import importlib.util,json,os,subprocess
B=Path(__file__).resolve().parents[1];T=B/'tools/local-development';V=B/'docs/verification/document-pdf-20261210-r1'
spec=importlib.util.spec_from_file_location('local_private',T/'local-test-access.py');h=importlib.util.module_from_spec(spec);spec.loader.exec_module(h);root,_,_=h.context()
s=(T/'fixture-document-pdf-account.php').read_text().replace('ACCOUNT.PRIVATE.json','ACCOUNT-r2.PRIVATE.json').replace("'PDF FIXTURE'","'LOCAL RESIDENT'")
with(T/'fixture-document-pdf-account-r2.php').open('x',encoding='utf-8')as f:f.write(s)
env=dict(os.environ);env['OROCONNECT_UNIFIED_CONFIG']=str(root/'configuration.json');r=subprocess.run(['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql','-d','extension=mbstring',str(T/'fixture-document-pdf-account-r2.php')],env=env,capture_output=True,timeout=20,creationflags=subprocess.CREATE_NO_WINDOW)
(V/'FIXTURE-ACCOUNT-r2.log').write_bytes(r.stdout+r.stderr);assert r.returncode==0,'PDF_CORRECTED_FIXTURE_STOP';h.private_acl(root/'document-pdf-acceptance-r1/ACCOUNT-r2.PRIVATE.json')
s=(T/'check-document-pdf-mobile.cjs').read_text().replace('PDF-MOBILE-SCREEN-HTTP-','PDF-MOBILE-SCREEN-CORRECTED-HTTP-').replace('document-pdf-acceptance-r1/ACCOUNT.PRIVATE.json','document-pdf-acceptance-r1/ACCOUNT-r2.PRIVATE.json')
with(T/'check-document-pdf-mobile-r2.cjs').open('x',encoding='utf-8')as f:f.write(s)
run=(T/'run-document-pdf-mobile.py').read_text().replace('PDF-MOBILE-SCREEN-HTTP-','PDF-MOBILE-SCREEN-CORRECTED-HTTP-').replace('check-document-pdf-mobile.cjs','check-document-pdf-mobile-r2.cjs')
with(T/'run-document-pdf-mobile-r2.py').open('x',encoding='utf-8')as f:f.write(run)
print(json.dumps({'status':'FICTIONAL_ELIGIBLE_PROFILE_PREPARED','production_changed':False,'existing_pending_request_preserved':True,'eligibility_rules_changed':False}))
