"""Fresh bounded serial compile after cache-only diagnosis; no APK install."""
import json
from PrivateKycBuild import HOST,REPORT,verify,run
result=verify()
(REPORT/'DEPENDENCY-POSTBUILD-ISOLATION.json').write_text(json.dumps(result,indent=2)+'\n')
raise SystemExit(run('NATIVE-COMPILE-SERIAL-R3',['cmd.exe','/c','gradlew.bat',':oroconnect-kyc-native:compileDebugKotlin','--no-daemon','--no-scan','--max-workers=1','--stacktrace'],HOST/'android'))
