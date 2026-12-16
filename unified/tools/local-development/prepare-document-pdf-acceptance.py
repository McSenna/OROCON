"""Apply only additive PDF tables to the isolated fictional localhost database."""
from pathlib import Path
import hashlib,importlib.util,json,os,subprocess,time
B=Path(__file__).resolve().parents[2];V=B/'docs/verification/document-pdf-20261210-r1';assert json.loads((V/'sqlite-r1/RESULT.json').read_bytes())['status']=='PASS'
spec=importlib.util.spec_from_file_location('local_private',Path(__file__).with_name('local-test-access.py'));h=importlib.util.module_from_spec(spec);spec.loader.exec_module(h);root,accounts,state=h.context();file=root/'configuration.json';raw=file.read_bytes();c=json.loads(raw);assert 'document_pdf_review'not in c
assert c['document_service_policy']['synthetic_only']is True
private=root/'document-pdf-acceptance-r1';private.mkdir();h.private_acl(private);(private/'BEFORE-CONFIGURATION.PRIVATE.json').write_bytes(raw);h.private_acl(private/'BEFORE-CONFIGURATION.PRIVATE.json')
p={'contract':'document-pdf-review.v1','approved':True,'synthetic_only':True,'generation_actor_id':accounts['admin']['id'],'approval_reference':'FICTIONAL-PDF-TEST-NOT-INSTITUTIONAL','approval_sha256':hashlib.sha256(b'OWNER AUTHORIZED ISOLATED FICTIONAL DOCUMENT PDF TESTS').hexdigest(),'expires_at':int(time.time())+12*3600,'templates':{}}
for name,template in {'Barangay Business Clearance':'barangay-business-clearance.pdf','Barangay Certification':'certification.pdf','Certificate of Indigency':'certificate-of-indigency.pdf'}.items():
 pin=hashlib.sha256((B/'backend/templates'/template).read_bytes()).hexdigest();p['templates'][name]={'sha256':pin,'paper':'A4','calendar_year':2026,'content_approval_reference':'FICTIONAL-TEST-NOT-OFFICIAL-APPROVAL','static_control_number_semantics':'approved-form-code'};c['document_service_policy']['services'][name]['template_sha256']=pin
c['document_service_policy']['expires_at']=max(c['document_service_policy']['expires_at'],int(time.time())+12*3600)
c['document_pdf_review']=p;grants=c['staff_capabilities'][str(accounts['admin']['id'])]
for grant in ['documents.review','documents.print','documents.correct_snapshot']:
 if grant not in grants:grants.append(grant)
env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','AWS_','EXPO_PUBLIC_','EAS_','VITE_'))};env['OROCONNECT_UNIFIED_CONFIG']=str(file)
r=subprocess.run(['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql',str(Path(__file__).with_name('prepare-document-pdf-schema.php'))],env=env,capture_output=True,timeout=25,creationflags=subprocess.CREATE_NO_WINDOW)
(V/'LOCAL-SCHEMA.log').write_bytes(r.stdout+r.stderr);assert r.returncode==0 and json.loads(r.stdout)['status']=='ISOLATED_PDF_SCHEMA_ADDED','PRESERVE_PDF_SCHEMA_FAILURE'
temp=root/'configuration.pdf-review.PRIVATE.tmp';assert not temp.exists();temp.write_text(json.dumps(c),encoding='utf-8');h.private_acl(temp);assert file.read_bytes()==raw;os.replace(temp,file)
receipt={'status':'ISOLATED_FICTIONAL_PDF_ACCEPTANCE_PREPARED','new_tables':3,'fictional_policy_only':True,'fees_changed':False,'production_changed':False,'existing_records_deleted':0,'smtp_requests':0,'eas_builds':0};(V/'LOCAL-ADMISSION.json').write_text(json.dumps(receipt,indent=2)+'\n');print(json.dumps(receipt))
