"""Continue only the three existing fictional requests; normal private sessions."""
from pathlib import Path
import ast,http.cookiejar,json,os,urllib.request,urllib.error
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210';V=B/'docs/verification/document-pdf-20261210-r1';O=V/'STATUS-NOTIFICATION-HTTP.json';assert not O.exists()
state=json.loads((D/'LOCAL-SERVICES.json').read_bytes());assert state['status']=='LOCALHOST_ONLY_RUNNING_READINESS_PENDING'
root=Path(state['private_root']);c=json.loads((root/'configuration.json').read_bytes());assert c['environment']=='isolated-development' and c['db_port']==33975 and not c['production_enabled'] and not c['provider_dispatch_enabled'] and c['mail_transport']=='fake'
accounts=json.loads((root/'accounts.json').read_bytes());checks=[]
tree=ast.parse((Path(__file__).with_name('readiness.py')).read_text(encoding='utf-8'));exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.ClassDef,ast.FunctionDef))and n.name in ['LocalOnly','Client','check']],type_ignores=[]),'<normal-local-http>','exec'))
admin=Client();jar=http.cookiejar.LWPCookieJar(str(root/'document-pdf-acceptance-r1/NORMAL-ADMIN-SESSION.PRIVATE.cookiejar'));jar.load(ignore_discard=True);admin.cookie=jar;admin.opener=urllib.request.build_opener(urllib.request.ProxyHandler({}),LocalOnly(),urllib.request.HTTPCookieProcessor(jar));admin.bootstrap()
code,response=admin.request('me');assert code==200 and response['data']['user']['role']=='admin'
resident=Client();resident.bootstrap();a=json.loads((root/'document-pdf-acceptance-r1/ACCOUNT-r2.PRIVATE.json').read_bytes());assert a['email'].endswith('@fixture.invalid');code,response=resident.request('login',{'email':a['email'],'password':a['password']});assert code==200;owner=int(response['data']['user']['id']);resident.bootstrap()
ids=json.loads((root/'document-pdf-acceptance-r1/REQUESTS.PRIVATE.json').read_bytes())['request_ids'];assert len(ids)==3
report={'status':'PARTIAL_PRESERVE','checks':checks,'fictional_only':True,'new_requests':0,'physical_printed':False,'real_email_sms_model_calls':0,'production_changed':False}
try:
 for id,route in zip(ids,['business-clearance','certification','indigency']):
  code,_=admin.request(f'admin/document-request/{id}/{route}-pdf');check('mutable_legacy_pdf_denied_'+str(id),code==409)
  code,_=admin.request('admin/documents/pdf-review?request_id='+str(id)+'&extra=1');check('unexpected_query_field_denied_'+str(id),code==422)
  code,b=admin.request('admin/documents/pdf-review?request_id='+str(id));assert code==200 and b['data']['artifact']['state']=='approved';artifact=b['data']['artifact']
  code,_=resident.request('admin/documents/pdf-file?request_id='+str(id)+'&artifact_id='+artifact['artifact_id']);check('resident_cannot_access_admin_pdf_'+str(id),code==403)
  code,b=admin.request(f'admin/documents/{id}/update-status',{'expected_status':'approved','status':'ready_for_pickup','admin_notes':'FICTIONAL LOCAL PDF PREPARATION ACCEPTANCE; NO OFFICIAL ISSUANCE'})
  check('prepared_status_committed_'+str(id),code==200 and b.get('data',{}).get('status')=='ready_for_pickup',http_status=code)
  if code!=200:raise RuntimeError('PREPARATION_TRANSITION_NOT_ACCEPTED_PRESERVE')
 code,b=resident.request('documents/my-requests/'+str(owner));check('same_prepared_status_in_resident_history',code==200 and all(any(int(r['id'])==id and r['status']=='ready_for_pickup' for r in b['data']['requests'])for id in ids))
 code,b=resident.request('notifications/my');check('owned_pickup_notifications_for_each_request',code==200 and all(any(n['title']=='Document ready for pickup' and 'request #'+str(id)+' ' in n['message'] for n in b['data']['notifications'])for id in ids))
 code,b=admin.request('admin/documents/queue?status=ready_for_pickup&page=1&per_page=100');check('same_prepared_status_in_admin_queue',code==200 and all(any(int(r['id'])==id for r in b['data']['requests'])for id in ids))
 assert all(v['pass']for v in checks);report['status']='ACTUAL_DOCUMENT_PREPARATION_STATUS_AND_OWNED_NOTIFICATIONS_PASS'
finally:O.write_text(json.dumps(report,indent=2)+'\n');print(json.dumps(report))
