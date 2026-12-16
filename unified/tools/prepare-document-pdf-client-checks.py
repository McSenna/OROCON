from pathlib import Path
import importlib.util,json,os,subprocess
B=Path(__file__).resolve().parents[1];T=B/'tools/local-development';V=B/'docs/verification/document-pdf-20261210-r1'
spec=importlib.util.spec_from_file_location('private_local',T/'local-test-access.py');h=importlib.util.module_from_spec(spec);spec.loader.exec_module(h);root,_,_=h.context()
env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','AWS_','EXPO_PUBLIC_','EAS_','VITE_'))};env['OROCONNECT_UNIFIED_CONFIG']=str(root/'configuration.json')
r=subprocess.run(['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql','-d','extension=mbstring',str(T/'fixture-document-pdf-account.php')],env=env,capture_output=True,timeout=20,creationflags=subprocess.CREATE_NO_WINDOW)
(V/'FIXTURE-ACCOUNT.log').write_bytes(r.stdout+r.stderr);assert r.returncode==0,'PDF_FIXTURE_ACCOUNT_STOP';h.private_acl(root/'document-pdf-acceptance-r1/ACCOUNT.PRIVATE.json')
s=(T/'check-mobile-service-screens.cjs').read_text()
# Reuse actual mounted TypeScript form/Axios path, with a new isolated fixture and
# fresh evidence names. No frozen Android file is edited.
s=s.replace('MOBILE-DOCUMENT-SCREEN-HTTP-','PDF-MOBILE-SCREEN-HTTP-').replace("'DOCUMENT-V14-SCREEN-ACCOUNT.PRIVATE.json'","'document-pdf-acceptance-r1/ACCOUNT.PRIVATE.json'")
start=s.index("if(documentRevision==='r6'){");end=s.index("\nconst state=",start);s=s[:start]+s[end:]
s=s.replace("created.push(Number(result.data.request.id));", "created.push(Number(result.data.request.id));")
point=" phase='DUPLICATE_REQUEST_NEGATIVE_CASE';"
at=s.index(point);s=s[:at]+" fs.writeFileSync(path.join(root,'document-pdf-acceptance-r1/REQUESTS.PRIVATE.json'),JSON.stringify({request_ids:created,fictional_only:true}),{flag:'wx'});\n"+s[at:]
s=s.replace("const report={status:","const report={document_pdf_campaign:true,status:")
with(T/'check-document-pdf-mobile.cjs').open('x',encoding='utf-8')as f:f.write(s)
run=(T/'run-mobile-service-screens.py').read_text().replace('MOBILE-DOCUMENT-SCREEN-HTTP-','PDF-MOBILE-SCREEN-HTTP-').replace('check-mobile-service-screens.cjs','check-document-pdf-mobile.cjs')
with(T/'run-document-pdf-mobile.py').open('x',encoding='utf-8')as f:f.write(run)
# Compile a new local assets directory using the established isolated profile.
s=(B/'tools/build-basic-manual-local-website-r7.cjs').read_text().replace('localhost-inspection-20261210-','document-pdf-local-20261210-').replace('LOCALHOST-INSPECTION-R7-COMPILE','DOCUMENT-PDF-LOCAL-R1-COMPILE')
with(B/'tools/build-document-pdf-local.cjs').open('x',encoding='utf-8')as f:f.write(s)
run=(T/'run-basic-admin-compile-r7.py').read_text().replace('BASIC-REGISTRATION-COMPILE-RESOURCE-r7.json','DOCUMENT-PDF-COMPILE-RESOURCE-r1.json').replace('BASIC-REGISTRATION-COMPILE-r7.log','DOCUMENT-PDF-COMPILE-r1.log').replace('build-basic-manual-local-website-r7.cjs','build-document-pdf-local.cjs')
with(T/'run-document-pdf-compile.py').open('x',encoding='utf-8')as f:f.write(run)
print(json.dumps({'status':'PDF_MOBILE_FORM_AND_COMPILE_CHECKS_PREPARED','fictional_account_created':True,'production_changed':False}))
