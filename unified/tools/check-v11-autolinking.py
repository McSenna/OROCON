"""Isolate Windows autolinking startup from Gradle; no compilation or app requests."""
from pathlib import Path
import hashlib,json,os,subprocess,time
B=Path(__file__).resolve().parents[1];D=B.parents[2]/'.build-exact-v11-x86'
E=B/'docs/verification/android-runtime-crash-20261209'
assert json.loads((E/'EXACT-V11-X86-RUNTIME-COMPILE-RESULT.json').read_bytes())['exit_code']==1
assert "non-zero exit value -1073740791"in(E/'EXACT-V11-X86-RUNTIME-COMPILE.log').read_text(errors='replace')
assert not(E/'V11-STANDALONE-AUTOLINKING.json').exists(),'PRESERVE_PRIOR_AUTOLINK_CHECK'
env=dict(os.environ)
for key in list(env):
 if key.startswith(('EXPO_PUBLIC_','OROCONNECT_'))or key in {'EXPO_TOKEN','EAS_BUILD_PROFILE','EAS_BUILD','NODE_OPTIONS'}:env.pop(key,None)
env.update(OROCONNECT_KYC_DEVELOPMENT_BUILD='1',EAS_BUILD_PROFILE='module01b-development',EXPO_NO_DOTENV='1',EXPO_NO_TELEMETRY='1',
 EXPO_OFFLINE='1',NODE_OPTIONS='--max-old-space-size=256')
args=['C:/Program Files/nodejs/node.exe','--no-warnings','--eval',"require('expo/bin/autolinking')",'expo-modules-autolinking','react-native-config','--platform','android','--json']
results=[]
for label,command in [('direct_node',args),('windows_cmd_no_autorun',['cmd.exe','/d','/c',*args])]:
 began=time.monotonic();r=subprocess.run(command,cwd=D/'android',env=env,capture_output=True,timeout=60,creationflags=subprocess.CREATE_NO_WINDOW)
 output=D/(label+'-react-native-config.json');errors=E/(label+'-autolinking.stderr.txt')
 output.write_bytes(r.stdout);errors.write_bytes(r.stderr)
 parsed=None
 if r.returncode==0:
  try:parsed=json.loads(r.stdout)
  except ValueError:pass
 results.append({'mode':label,'exit_code':r.returncode,'seconds':round(time.monotonic()-began,2),'valid_json':isinstance(parsed,dict),
  'native_dependency_names':sorted(parsed.get('dependencies',{}))if isinstance(parsed,dict)else[],
  'output_sha256':hashlib.sha256(r.stdout).hexdigest(),'stderr_bytes':len(r.stderr)})
report={'status':'STANDALONE_AUTOLINKING_DIAGNOSTIC','results':results,'gradle_executed':False,'eas_builds':0,'signing_key_read':False,
 'production_requests':0,'application_started':False,'phone_crash_cause':'UNCONFIRMED'}
with(E/'V11-STANDALONE-AUTOLINKING.json').open('x')as f:json.dump(report,f,indent=2)
print(json.dumps(report))
