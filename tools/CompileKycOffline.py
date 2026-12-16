"""One serial cached-classpath diagnosis; no downloads, APK or provider calls."""
import hashlib,json
from PrivateKycBuild import ROOT,HOST,REPORT,run
for p in [HOST,HOST/'node_modules',ROOT/'.build/kyc-recovery-gradle']:
    assert p.is_dir() and not p.is_junction() and not p.is_symlink() and p.resolve().is_relative_to(ROOT)
record=json.loads((REPORT/'DEPENDENCY-ISOLATION.json').read_text())
assert hashlib.sha256((HOST/'package-lock.json').read_bytes()).hexdigest()==record['package_lock_sha256']
assert (HOST/'package-lock.json').read_bytes()==(ROOT/'mobile/package-lock.json').read_bytes()
assert (HOST/'node_modules/expo/package.json').stat().st_ino!=(ROOT/'mobile/node_modules/expo/package.json').stat().st_ino
assert (HOST/'modules/oroconnect-kyc/android/build.gradle').read_bytes()==(ROOT/'mobile/modules/oroconnect-kyc/android/build.gradle').read_bytes()
raise SystemExit(run('NATIVE-COMPILE-OFFLINE',['cmd.exe','/c','gradlew.bat',':oroconnect-kyc-native:compileDebugKotlin','--offline','--no-daemon','--no-scan','--max-workers=1','--stacktrace'],HOST/'android'))
