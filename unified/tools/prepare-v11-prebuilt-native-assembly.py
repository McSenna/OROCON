"""Assemble only after both isolated native stages have actually passed."""
from pathlib import Path
import hashlib,json,zipfile
B=Path(__file__).resolve().parents[1];E=B/'docs/verification/android-runtime-crash-20261209'
for stage in ['STANDALONE-REANIMATED-ADMITTED','STANDALONE-APPMODULES']:
 result=json.loads((E/('EXACT-V11-X86-'+stage+'-COMPILE-RESULT.json')).read_bytes())
 assert result['exit_code']==0 and not result['application_started']
source=(B/'tools/run-v11-long-path-ninja.py').read_text()
source=source.replace('LONG-PATH-NINJA','PREBUILT-NATIVE-ASSEMBLY').replace('LONG_PATH_NINJA','PREBUILT_NATIVE_ASSEMBLY')
# Namespace is .kycdev; the maintained native application's package remains original.
source=source.replace("'package':'com.oroconnect.mobile.kycdev'","'package':'com.oroconnect.mobile'")
D=B.parents[2]/'.build-exact-v11-x86'
with zipfile.ZipFile(B/'releases/android-20261209-r6/OroConnect-1.0.0-v11-arm64.apk') as z:
 public=z.read('assets/app.config')
config=json.loads(public)
assert config['android']['package']=='com.oroconnect.mobile'
assert config['extra']['apiBase']=='https://oroconnect.tech/api/index.php'
assert config['extra']['releaseScope']=='core-services-kyc-disabled'
asset=D/'preserved-v11-public-app.config';assert not asset.exists();asset.write_bytes(public)
init=D/'prebuilt-native-exact-public-config.gradle';assert not init.exists()
text=(D/'long-path-ninja-diagnostic.gradle').read_text()
text+='''
// Preserve the exact already-public Expo metadata from the original signed APK.
// Native label/signer remain diagnostic; no server authorization is conferred.
gradle.projectsEvaluated {
  gradle.rootProject.project(':expo-constants').tasks.named('createExpoConfig').configure {
    doLast {
      def original = new File("'''+asset.as_posix()+'''")
      def output = project.layout.buildDirectory.file('generated/assets/expo-constants/app.config').get().asFile
      output.bytes = original.bytes
    }
  }
}
'''
init.write_text(text,encoding='utf-8')
source=source.replace('../long-path-ninja-diagnostic.gradle','../prebuilt-native-exact-public-config.gradle')
source=source.replace("'physical_crash_cause':'UNCONFIRMED'", "'physical_crash_cause':'UNCONFIRMED','public_expo_config_sha256':'"+hashlib.sha256(public).hexdigest()+"'")
target=B/'tools/run-v11-prebuilt-native-assembly.py';assert not target.exists();target.write_text(source,encoding='utf-8')
print('DIAGNOSTIC_ASSEMBLY_PREPARED_AFTER_TWO_PASSED_NATIVE_STAGES_NO_EAS')
