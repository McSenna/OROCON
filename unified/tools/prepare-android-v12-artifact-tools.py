"""Reuse proven read-only artifact tooling for the authorized version12 build.
No remote request, build, credential operation or production change.
"""
from pathlib import Path
import json
B=Path(__file__).resolve().parents[1]
monitor=B/'tools/read-android-v12-build.cjs';verify=B/'tools/verify-android-v12-apk.py'
assert not monitor.exists()and not verify.exists(),'PRESERVE_V12_ARTIFACT_TOOLS'
text=(B/'tools/read-final-apk-r6-build.cjs').read_text(encoding='utf-8')
text=text.replace("const ID = '71dc3096-8127-4a3e-bba1-c6ae71967c58';\n",'')
text=text.replace("../releases/android-20261209-r6","../releases/android-v12-20261210-r1")
anchor="const ROOT = path.resolve(__dirname, '../releases/android-v12-20261210-r1');"
text=text.replace(anchor,anchor+"\nconst ID = JSON.parse(fs.readFileSync(path.join(ROOT,'BUILD-SUBMISSION.json'))).builds?.[0]?.id;\nif(!/^[a-f0-9-]{36}$/.test(ID||''))throw Error('EXISTING_V12_BUILD_RECEIPT_REQUIRED');")
text=text.replace("b.appBuildVersion === '11'","b.appBuildVersion === '12'").replace('OroConnect-1.0.0-v11-arm64.apk','OroConnect-1.0.0-v12-arm64.apk')
monitor.write_text(text,encoding='utf-8',newline='\n')
text=(B/'tools/verify-final-apk-r6.py').read_text(encoding='utf-8')
text=text.replace('releases/android-20261209-r6','releases/android-v12-20261210-r1')
text=text.replace("BUILD='71dc3096-8127-4a3e-bba1-c6ae71967c58'","BUILD=json.loads((ROOT/'BUILD-SUBMISSION.json').read_bytes())['builds'][0]['id']")
text=text.replace("PUBLIC_SCOPE_PIN='588762da8235d1d9e4355da45b81d1cba231dc94c9ccd3d13c6c45026b4d7b4b'","PUBLIC_SCOPE_PIN='1f1582c9ada4e063be9956b7e6093c1270a703fe284aab959a8bebe2a023ebe9'")
text=text.replace('OroConnect-1.0.0-v11-arm64.apk','OroConnect-1.0.0-v12-arm64.apk').replace("package[2]=='11'","package[2]=='12'").replace("'version_code':11","'version_code':12")
text=text.replace("[JAVA,'-jar'","[JAVA,'-Xmx128m','-XX:ActiveProcessorCount=1','-jar'")
text=text.replace("require(official_host and full_api,'APK_OFFICIAL_API_NOT_CONFIRMED')", "require(official_host and full_api and PUBLIC_SCOPE_PIN.encode()in bundle,'APK_OFFICIAL_API_NOT_CONFIRMED')\n        require(bundle[:8]==bytes.fromhex('c61fbc03c103191f'),'APK_HERMES_BUNDLE_REQUIRED')")
verify.write_text(text,encoding='utf-8',newline='\n')
print(json.dumps({'status':'V12_READONLY_MONITOR_AND_ORIGINAL_SIGNER_VERIFIER_PREPARED','build_started':False,'production_changed':False}))
compile(text,str(verify),'exec')
