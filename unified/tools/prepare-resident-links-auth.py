"""Normal fictional local authentication and read-only exact-reference handoff."""
from pathlib import Path
import ast,http.cookiejar,json,os,urllib.request
B=Path(__file__).resolve().parents[1];D=B/'docs/verification/local-development-20261210'
root=Path(json.loads((D/'LOCAL-SERVICES.json').read_bytes())['private_root'])
assert root.parent==Path(os.environ['TEMP'])and root.name=='oroconnect-unified-local-7e54f43fd73875f0'
c=json.loads((root/'configuration.json').read_bytes());assert c['environment']=='isolated-development'and c['db_port']==33975 and not c['production_enabled']and not c['provider_dispatch_enabled']and c['mail_transport']=='fake'
private=root/'resident-service-history-links-browser-r2';private.mkdir()
accounts=json.loads((root/'accounts.json').read_bytes());checks=[]
tree=ast.parse((B/'tools/local-development/readiness.py').read_text(encoding='utf-8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.ClassDef,ast.FunctionDef))and n.name in ['LocalOnly','Client','check']],type_ignores=[]),'<normal-fictional-auth>','exec'))
admin=Client();admin.login('admin')
status,rows=admin.request('residents');assert status==200 and rows['success'];rows=rows['data']['residents'];fixtures=[]
for id in [1,12]:
 status,v=admin.request('admin/services/resident-usage?resident_id='+str(id));assert status==200 and v['success'];v=v['data']
 assert v['snapshot_consistent']and v['contract']=='resident-service-history.v1'
 assert all(t['reference'].startswith('C-')for t in v['transactions']if t['service']=='complaints')
 row=next(r for r in rows if int(r['id'])==id);fixtures.append({'resident_id':id,'display_name':row['display_name'],'summary':v['summary'],'transactions':v['transactions']})
cookies=[]
for cookie in admin.cookie:
 assert cookie.domain.lstrip('.')=='127.0.0.1'
 cookies.append({'name':cookie.name,'value':cookie.value,'domain':'127.0.0.1','path':cookie.path,'secure':cookie.secure,'httpOnly':any(k.lower()=='httponly'for k in cookie._rest),'sameSite':'Lax'})
(private/'AUTH-HANDOFF.PRIVATE.json').write_text(json.dumps({'fictional_only':True,'cookies':cookies,'fixtures':fixtures}),encoding='utf-8')
jar=http.cookiejar.LWPCookieJar(str(private/'NORMAL-ADMIN-SESSION.PRIVATE.cookiejar'))
for cookie in admin.cookie:jar.set_cookie(cookie)
jar.save(ignore_discard=True,ignore_expires=True)
print(json.dumps({'status':'FICTIONAL_NORMAL_ADMIN_AUTH_AND_CANONICAL_REFERENCES_PASS','fixture_count':2,'captured_local_otp':True,'real_gmail_sent':0,'sms_sent':0,'service_records_created':0,'production_changed':False}))
