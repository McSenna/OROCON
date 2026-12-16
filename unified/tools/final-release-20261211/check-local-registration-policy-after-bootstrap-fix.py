"""Two anonymous, fixed loopback GETs; no writes, inbox/credential reads or mail."""
from pathlib import Path
import json,urllib.request
B=Path(__file__).resolve().parents[2]
out=B/'docs/verification/local-registration-policy-after-bootstrap-fix-20261211.json'
assert not out.exists(),'PRESERVE_LOCAL_HTTP_CHECK'
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*args,**kwargs):raise RuntimeError('LOOPBACK_REDIRECT_REFUSED')
opener=urllib.request.build_opener(urllib.request.ProxyHandler({}),NoRedirect())
checks=[];requests=0;phase='FIXED_LOOPBACK_CAPABILITIES'
try:
    for route in ['register/basic-capabilities','register/intake-policy']:
        requests+=1
        with opener.open('http://127.0.0.1:33939/api/index.php/'+route,timeout=8)as response:
            raw=response.read(32769)
            assert len(raw)<=32768 and response.status==200
            value=json.loads(raw)
        data=value.get('data',{})
        assert value.get('success')is True and data.get('synthetic_only')is True,'LOCAL_SYNTHETIC_POLICY_REQUIRED'
        if route.endswith('basic-capabilities'):
            assert data.get('selfie_required')is False and data.get('facial_comparison_required')is False
            assert data.get('automatic_identity_approval')is False
        else:
            assert data.get('automatic_activation')is False
            assert all('SYNTHETIC DEVELOPMENT FIXTURE ONLY'in n.get('body','')for n in data['notices'].values())
            assert data.get('owned_case')is None,'NO_EXISTING_INTAKE_ACCESSED'
        checks.append({'route':route,'pass':True})
        phase='FIXED_LOOPBACK_INTAKE_POLICY'
    status='PASS'
except Exception as error:
    status='STOP_PRESERVE';checks.append({'phase':phase,'error_class':type(error).__name__})
result={'status':status,'checks':checks,'local_get_requests':requests,'write_requests':0,
        'credentials_or_inbox_read':False,'identity_images_processed':0,'new_accounts':0,
        'emails_sent':0,'sms_sent':0,'production_changed':False,'native_web_runtime_tested':False}
out.write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8')
print(json.dumps(result));raise SystemExit(0 if status=='PASS'else 1)
