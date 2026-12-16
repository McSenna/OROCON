from pathlib import Path
import ast,datetime,http.cookiejar,json,os,urllib.request,urllib.error
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210';E=B/'docs/verification/mobile-v14-20261210'
O=E/'CALENDAR-STATUS-ACTUAL-LOCAL-HTTP.json';assert not O.exists()
state=json.loads((D/'LOCAL-SERVICES.json').read_bytes());root=Path(state['private_root'])
assert root.parent==Path(os.environ['TEMP'])and root.name=='oroconnect-unified-local-7e54f43fd73875f0'
c=json.loads((root/'configuration.json').read_bytes());assert c['environment']=='isolated-development'and c['db_port']==33975 and c['production_enabled']is False and c['provider_dispatch_enabled']is False
accounts=json.loads((root/'accounts.json').read_bytes());assert accounts['resident']['email']=='resident@fixture.invalid'
checks=[];tree=ast.parse(Path(__file__).with_name('readiness.py').read_text(encoding='utf-8'));exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.ClassDef,ast.FunctionDef))and n.name in ['LocalOnly','Client','check']],type_ignores=[]),'<localhost-normal-auth>','exec'))
try:
 client=Client();client.login('resident')
 today=datetime.datetime.now(datetime.timezone(datetime.timedelta(hours=8))).date();month=(today.replace(day=28)+datetime.timedelta(days=4)).strftime('%Y-%m')
 code,b=client.request('appointment/availability?month='+month+'&timezone=Asia%2FManila');v=b.get('data',{});rows=v.get('days',[])
 check('actual_monthly_status_contract',code==200 and v.get('month')==month and v.get('timezone')=='Asia/Manila'and len(rows)>=28,http_status=code)
 allowed={'available','past','unconfigured','blocked','holiday','closed','no_slots'}
 check('only_known_truthful_statuses_and_matching_availability',bool(rows)and all(r.get('status')in allowed and r.get('available')==(r['status']=='available')for r in rows))
 check('canonical_order_no_record_details',all(r.get('date')==month+'-'+str(i+1).zfill(2)and set(r)=={'date','available','status'}for i,r in enumerate(rows)))
 code,_=Client().request('appointment/availability?month='+month);check('anonymous_schedule_request_denied',code==401,http_status=code)
except Exception as e:check('execution_boundary',False,error_class=type(e).__name__)
report={'status':'ACTUAL_LOCAL_CALENDAR_STATUS_PASS'if checks and all(v['pass']for v in checks)else'CALENDAR_STATUS_STOP_PRESERVE','checks':checks,'new_bookings':0,'scheduling_configuration_changed':False,'production_connections':0,'credentials_or_record_details_printed':False}
O.write_text(json.dumps(report,indent=2)+'\n');print(json.dumps(report));raise SystemExit(0 if all(v['pass']for v in checks)else 1)
