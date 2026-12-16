"""Bounded diagnosis of this helper's owned fictional draft; no secrets printed."""
from pathlib import Path
import hashlib,importlib.util,json,re,time
from http.cookiejar import Cookie
B=Path(__file__).resolve().parents[2]
s=importlib.util.spec_from_file_location('scenario',B/'tools/registration_http_scenario.py');h=importlib.util.module_from_spec(s);s.loader.exec_module(h)
r=Path('C:/Users/USER/AppData/Local/Temp/oroconnect-unified-local-7e54f43fd73875f0')
id=json.loads((r/'manual-photo-local/HTTP-RESULT.json').read_bytes())['trace']['intake_id']
matches=[f for f in(r/'sessions').glob('sess_*')if id.encode()in f.read_bytes()];assert len(matches)==1
c=h.Client();config=json.loads((r/'configuration.json').read_bytes());name='oroconnect_unified_development_'+hashlib.sha256(config['db_name'].encode()).hexdigest()[:16]
c.cookies.set_cookie(Cookie(0,name,matches[0].name[5:],None,False,'127.0.0.1',False,False,'/',True,False,None,True,None,None,{}));h.DEADLINE=time.monotonic()+20
c.bootstrap();status,v,_=c.call('register/intake-policy');print(json.dumps(dict(policy_http=status,owned_case_present=bool(v.get('data',{}).get('owned_case')))))
status,v,_=c.call('register/intake/review?intake_id='+id);print(json.dumps(dict(review_http=status,safe_code=v.get('data',{}).get('code'),success=v.get('success'))))
