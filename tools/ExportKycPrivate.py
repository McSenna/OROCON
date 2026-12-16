"""Final source-bound JS/Hermes export with explicitly private caches/temp."""
import json,os,subprocess,time
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1];HOST=ROOT/'.build/kyc-recovery-host';REPORT=ROOT/'reports/module01b-build-recovery';CACHE=ROOT/'.build/kyc-recovery-metro-private'
closure=json.loads((REPORT/'NATIVE-FINAL-CLOSURE.json').read_text());assert closure['owned_registered_daemons_active']==0 and closure['latest_launcher_exit_confirmed']
assert not CACHE.is_junction() and CACHE.resolve().is_relative_to(ROOT)
env={k:v for k,v in os.environ.items() if not k.startswith('AWS_') and not k.startswith('EXPO_PUBLIC_') and k!='COMPOSER_AUTH'}
env.update({'CI':'1','EXPO_OFFLINE':'1','EXPO_NO_DOTENV':'1','EXPO_NO_TELEMETRY':'1','EXPO_HOME':str(CACHE/'expo'),'TEMP':str(CACHE/'tmp'),'TMP':str(CACHE/'tmp'),'OROCONNECT_KYC_DEVELOPMENT_BUILD':'1','EAS_BUILD_PROFILE':'kyc-development','EXPO_PUBLIC_MODULE01A_INTEGRATION':'1','EXPO_PUBLIC_MODULE01B_KYC_TRANSPORT':'1','EXPO_PUBLIC_MODULE01B_SYNTHETIC_CAPTURE':'0'})
command=['node','node_modules/expo/bin/cli','export','--platform','android','--output-dir','dist-kyc-recovery-private','--max-workers','1','--source-maps']
start=time.monotonic();code=None;timed=False
with (REPORT/'PRIVATE-METRO-EXPORT.txt').open('xb') as log:
    try:code=subprocess.run(command,cwd=HOST,env=env,stdout=log,stderr=log,timeout=900,creationflags=subprocess.CREATE_NO_WINDOW).returncode
    except subprocess.TimeoutExpired:timed=True
marker='KYC_PRIVATE_METRO_CACHE_CONFIG_LOADED' in (REPORT/'PRIVATE-METRO-EXPORT.txt').read_text(errors='replace')
r={'command':command,'exit_code':code,'timed_out':timed,'seconds':round(time.monotonic()-start,2),'private_cache_marker':marker,'dedicated_temp_and_expo_home':True,'clear_shared_cache_requested':False,'apk_installed':False,'provider_calls':0}
(REPORT/'PRIVATE-METRO-EXPORT.json').write_text(json.dumps(r,indent=2)+'\n');print(json.dumps(r));raise SystemExit(0 if code==0 and marker else 1)
