"""Actual local multipart/document round trips; fictional records only."""
from pathlib import Path
import ast,http.cookiejar,json,os,secrets,urllib.request,urllib.error
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210';O=D/'WORKFLOW-HTTP-ACCEPTANCE-r1.json'
assert not O.exists(),'PRESERVE_PREVIOUS_WORKFLOW_ACCEPTANCE'
state=json.loads((D/'LOCAL-SERVICES.json').read_text());root=Path(state['private_root']);assert root.parent==Path(os.environ['TEMP']) and root.name.startswith('oroconnect-unified-local-')
c=json.loads((root/'configuration.json').read_text());assert c['environment']=='isolated-development' and c['db_port']==33975 and c['document_service_policy']['synthetic_only']is True
accounts=json.loads((root/'accounts.json').read_text());checks=[]
tree=ast.parse(Path(__file__).with_name('readiness.py').read_text());nodes=[n for n in tree.body if isinstance(n,(ast.ClassDef,ast.FunctionDef))and n.name in ['LocalOnly','Client','check']]
assert len(nodes)==3;exec(compile(ast.Module(body=nodes,type_ignores=[]),'<existing-local-only-client>','exec'))
phase='LOGIN';status='LOCAL_WORKFLOW_HTTP_PARTIAL'
try:
 resident=Client();resident.login('resident');admin=Client();admin.login('admin')
 phase='DOCUMENT';code,types=resident.request('documents/types');catalog=types.get('data',{}).get('document_types',[])
 selected=next(v for v in catalog if v['name']=='Barangay Certification');assert selected['policy']['configured']is True
 payload={'user_id':accounts['resident']['id'],'document_type':selected['name'],'purpose_code':'other','custom_purpose':'FICTIONAL LOCAL ACCEPTANCE - NOT AN OFFICIAL DOCUMENT',
  'expected_policy_sha256':selected['policy']['sha256'],'expected_fee_version':selected['fee']['id'],'request_key':'local-doc-'+secrets.token_hex(16)}
 code,b=resident.request('document/create',payload);data=b.get('data');request=data.get('request')if isinstance(data,dict)else None
 check('document_fixture_automatic_approval',code==200 and request is not None and request.get('status')=='approved',http_status=code)
 if request:
  code,b=resident.request('document/create',payload);check('document_stable_key_replay',code==200 and b.get('data',{}).get('replayed')is True,http_status=code)
  code,b=admin.request('admin/documents/queue?page=1&per_page=20');check('submitted_document_visible_to_admin',code==200 and any(int(v['id'])==int(request['id'])for v in b.get('data',{}).get('requests',[])),http_status=code)
 phase='MULTIPART_COMPLAINT';boundary='oro-local-'+secrets.token_hex(8);fields={'user_id':str(accounts['resident']['id']),'category':'Noise','complaint_text':'FICTIONAL MULTIPART LOCAL ACCEPTANCE','request_key':'local-multipart-'+secrets.token_hex(16)}
 raw=(''.join('--'+boundary+'\r\nContent-Disposition: form-data; name="'+k+'"\r\n\r\n'+v+'\r\n'for k,v in fields.items())+'--'+boundary+'--\r\n').encode()
 req=urllib.request.Request('http://127.0.0.1:33939/api/index.php/complaint/create',data=raw,headers={'Accept':'application/json','Content-Type':'multipart/form-data; boundary='+boundary,'X-CSRF-Token':resident.csrf})
 try:r=resident.opener.open(req,timeout=15)
 except urllib.error.HTTPError as e:r=e
 with r:code=r.status;b=json.loads(r.read(1048576))
 data=b.get('data');complaint=data.get('complaint')if isinstance(data,dict)else None
 check('mobile_shape_multipart_complaint_acknowledged',code==200 and complaint is not None and complaint.get('status')=='received',http_status=code)
 if complaint:
  code,listed=admin.request('complaints');check('multipart_complaint_visible_to_admin',code==200 and any(int(v['id'])==int(complaint['id'])for v in listed.get('data',{}).get('complaints',[])),http_status=code)
 phase='NOTIFICATIONS';code,notices=resident.request('notifications/my');check('resident_notifications_read',code==200,http_status=code)
 status='LOCAL_WORKFLOW_HTTP_PASS'if all(v['pass']for v in checks)else'LOCAL_WORKFLOW_HTTP_CONFIRMED_FAILURES'
except Exception as e:check('execution_boundary',False,phase=phase,error_class=type(e).__name__)
report={'status':status,'checks':checks,'fixture_document_policy_only':True,'official_policy_or_fees_created':False,'physical_mobile_execution':False,
 'real_email_model_or_biometric_calls':0,'production_changed':False,'official_document_generated_or_issued':False,'credentials_printed':False,
 'scope':'Actual PHP session/CSRF/controller/service/MariaDB and admin-list contracts;Python HTTP client with mobile request shapes,not a phone claim.'}
O.write_text(json.dumps(report,indent=2)+'\n');print(json.dumps(report))
