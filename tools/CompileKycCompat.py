from PrivateKycBuild import ROOT,HOST,REPORT,verify,run
import json
profile=json.loads((REPORT/'NATIVE-COMPAT-PROFILE.json').read_text());assert profile['npm_lock_unchanged'] and not profile['metadata_checks_bypassed']
(REPORT/'DEPENDENCY-COMPAT-ISOLATION.json').write_text(json.dumps(verify(),indent=2)+'\n')
raise SystemExit(run('NATIVE-COMPILE-KOTLIN-COMPAT-R5',['cmd.exe','/c','gradlew.bat',':oroconnect-kyc-native:compileDebugKotlin','--no-daemon','--no-scan','--max-workers=1','--stacktrace'],HOST/'android'))
