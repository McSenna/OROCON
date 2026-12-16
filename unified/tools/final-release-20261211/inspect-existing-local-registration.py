"""Inspect the existing isolated local context; no credentials or record values printed."""
from pathlib import Path
import importlib.util,json,time,urllib.request
B=Path(__file__).resolve().parents[2]
spec=importlib.util.spec_from_file_location('local_access',B/'tools/local-development/local-test-access.py')
helper=importlib.util.module_from_spec(spec);spec.loader.exec_module(helper)
phase='ISOLATED_CONFIGURATION_CUSTODY'
try:
 root,accounts,state=helper.context()
 config=json.loads(helper.file_bytes(root/'configuration.json',16384));policy=config.get('basic_registration',{})
 out={'status':'EXISTING_LOCAL_REGISTRATION_READ_ONLY_PREFLIGHT','isolated_configuration_verified':True,'database_port':config['db_port'],
      'synthetic_only':policy.get('synthetic_only')is True,'policy_window_current':isinstance(policy.get('expires_at'),int)and policy['expires_at']>time.time(),
      'providers_disabled':config['provider_dispatch_enabled']is False,'captured_local_mail':config['mail_transport']=='fake',
      'fictional_masterlist_fixture_available':(root/'BASIC-MASTERLIST-FIXTURES-r2.PRIVATE.json').is_file(),
      'credentials_printed':False,'database_writes':0,'emails_sent':0,'sms_sent':0,'production_changed':False}
 phase='EXISTING_LOOPBACK_API_GET'
 with urllib.request.urlopen('http://127.0.0.1:33939/api/index.php/register/basic-capabilities',timeout=5)as r:
  value=json.loads(r.read(16385));out['api_http_status']=r.status
  out['api_basic_admitted']=value.get('success')is True and value.get('data',{}).get('synthetic_only')is True
except Exception as error:
 out={'status':'EXISTING_LOCAL_REGISTRATION_PREFLIGHT_STOP_PRESERVE','phase':phase,'error_class':type(error).__name__,'credentials_printed':False,'database_writes':0,'emails_sent':0,'sms_sent':0,'production_changed':False}
file=B/'docs/verification/existing-local-registration-preflight-20261211.json'
assert not file.exists(),'PRESERVE_PREFLIGHT'
file.write_text(json.dumps(out,indent=2)+'\n',encoding='utf-8');print(json.dumps(out))
raise SystemExit(0 if out['status']=='EXISTING_LOCAL_REGISTRATION_READ_ONLY_PREFLIGHT'else 1)
