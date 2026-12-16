"""Actual local read models + normal auth. No service writes or real mail."""
from pathlib import Path
import ast,http.cookiejar,json,os,subprocess,sys,urllib.error,urllib.request
B=Path(__file__).resolve().parents[1];O=B/'docs/verification/resident-service-history-links-20261211';D=B/'docs/verification/local-development-20261210'
O.mkdir(exist_ok=False);assert not(O/'HTTP-RESULT.json').exists();state=json.loads((D/'LOCAL-SERVICES.json').read_bytes());root=Path(state['private_root'])
assert root.parent==Path(os.environ['TEMP']) and root.name=='oroconnect-unified-local-7e54f43fd73875f0'
c=json.loads((root/'configuration.json').read_bytes());assert c['environment']=='isolated-development' and c['db_port']==33975 and not c['production_enabled'] and not c['provider_dispatch_enabled'] and c['mail_transport']=='fake'
env={k:v for k,v in os.environ.items() if not k.startswith(('OROCONNECT_','AWS_','EXPO_','EAS_'))};env['OROCONNECT_UNIFIED_CONFIG']=str(root/'configuration.json')
r=subprocess.run(['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql','-d','extension=mbstring','-d','display_errors=0','-d','log_errors=0',str(B/'tools/local-development/resident-history-storage-readonly.php')],env=env,capture_output=True,timeout=25)
if r.returncode!=0:print('LOCAL_USAGE_STORAGE_FAILED_PRESERVE_NO_AUTH_ATTEMPT');raise SystemExit(1)
storage=json.loads(r.stdout);assert storage['status']=='ISOLATED_MARIADB_RESIDENT_USAGE_COUNTS_PASS';(O/'STORAGE-RESULT.json').write_text(json.dumps(storage,indent=2)+'\n')
accounts=json.loads((root/'accounts.json').read_bytes());checks=[]
tree=ast.parse((B/'tools/local-development/readiness.py').read_text(encoding='utf-8'));exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.ClassDef,ast.FunctionDef)) and n.name in ['LocalOnly','Client','check']],type_ignores=[]),'<normal-local-auth>','exec'))
admin=Client();jar_path=root/'document-pdf-acceptance-r1/NORMAL-ADMIN-SESSION.PRIVATE.cookiejar';reused=False
if jar_path.exists():
 jar=http.cookiejar.LWPCookieJar(str(jar_path));jar.load(ignore_discard=True,ignore_expires=True);admin.cookie=jar;admin.opener=urllib.request.build_opener(urllib.request.ProxyHandler({}),LocalOnly(),urllib.request.HTTPCookieProcessor(jar))
 status,body=admin.request('me');reused=status==200 and body.get('data',{}).get('user',{}).get('role')=='admin'
if not reused:admin=Client();admin.login('admin')
else:admin.bootstrap()
resident=Client();resident.login('resident')
status,rows=admin.request('residents');assert status==200 and rows['success'];rows=rows['data']['residents'];fixtures=[]
for case in storage['cases']:
 id=case['resident_id'];status,v=admin.request('admin/services/resident-usage?resident_id='+str(id));assert status==200 and v['success'];v=v['data']
 assert v['snapshot_consistent'] and v['contract']=='resident-service-history.v1' and v['summary']['total_transactions']==sum(case['service_totals'].values())
 check('actual_http_database_service_totals_'+str(id),all(v['summary']['services'][kind]['total']==n for kind,n in case['service_totals'].items()))
 status,_=resident.request('admin/services/resident-usage?resident_id='+str(id));check('resident_role_denied_'+str(id),status==403)
 row=next(row for row in rows if int(row['id'])==id);assert isinstance(row.get('display_name'),str)
 fixtures.append({'resident_id':id,'display_name':row['display_name'],'summary':v['summary'],'transactions':v['transactions']})
status,_=admin.request('admin/services/resident-usage?resident_id=1&sort=invalid');check('invalid_filter_rejected',status==422)
status,_=admin.request('admin/services/resident-usage?resident_id=2147483647');check('missing_record_not_empty_success',status==404)
assert all(check['pass'] for check in checks)
private=root/'resident-service-history-links-browser-r1';private.mkdir();cookies=[]
for cookie in admin.cookie:
 assert cookie.domain.lstrip('.')=='127.0.0.1';cookies.append({'name':cookie.name,'value':cookie.value,'domain':'127.0.0.1','path':cookie.path,'secure':cookie.secure,'httpOnly':any(k.lower()=='httponly' for k in cookie._rest),'sameSite':'Lax'})
(private/'AUTH-HANDOFF.PRIVATE.json').write_text(json.dumps({'fictional_only':True,'cookies':cookies,'fixtures':fixtures}),encoding='utf-8')
report={'status':'ACTUAL_LOCAL_RESIDENT_USAGE_HTTP_DB_PASS','checks':checks,'database_count_checks':storage['checks'],'admin_session_reused':reused,'real_gmail_sent':0,'service_records_created':0,'production_changed':False,'native_android_tested':False}
(O/'HTTP-RESULT.json').write_text(json.dumps(report,indent=2)+'\n');print(json.dumps(report))
