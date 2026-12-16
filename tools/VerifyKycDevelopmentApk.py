"""Read/verify a freshly successful private debug APK; never install it."""
import json,re,subprocess,zipfile
from datetime import datetime
from pathlib import Path
from NativeAcceptanceBuild import ROOT,HOST,REPORT,environment,daemons
from NativeAcceptanceCheckpoint import sha
def main():
    assert not daemons(),'PRIVATE_BUILD_NOT_CLOSED'
    label='APP-DEBUG-R2' if (REPORT/'APP-DEBUG-R2.json').exists() else 'APP-DEBUG-R1'
    result=json.loads((REPORT/(label+'.json')).read_text());assert result['exit_code']==0 and not result['timed_out']
    p=HOST/'android/app/build/outputs/apk/debug/app-debug.apk';assert p.is_file() and not p.is_symlink()
    start=datetime.fromisoformat(json.loads((REPORT/(label+'-PROCESS.json')).read_text())['started_utc']).timestamp()
    assert p.stat().st_mtime>=start,'APK_NOT_FRESH_FOR_BUILD'
    e=environment();tools=Path(e['ANDROID_HOME'])/'build-tools/36.0.0'
    commands=[('APK-SIGNATURE',['cmd.exe','/d','/c',str(tools/'apksigner.bat'),'verify','--verbose','--print-certs',str(p)]),('APK-BADGING',[str(tools/'aapt2.exe'),'dump','badging',str(p)]),('APK-MANIFEST',[str(tools/'aapt2.exe'),'dump','xmltree',str(p),'--file','AndroidManifest.xml'])]
    outputs={}
    for label,cmd in commands:
        r=subprocess.run(cmd,env=e,cwd=HOST,capture_output=True,timeout=45);assert r.returncode==0,label
        with (REPORT/(label+'.txt')).open('xb') as f:f.write(r.stdout+r.stderr)
        outputs[label]=r.stdout.decode('utf-8','replace')
    badge=outputs['APK-BADGING'];assert "package: name='com.oroconnect.mobile.kycdev'" in badge and 'application-debuggable' in badge
    assert 'arm64-v8a' in badge and "sdkVersion:'24'" in badge
    manifest=outputs['APK-MANIFEST'];assert 'expo.modules.oroconnectkyc.KycCaptureActivity' in manifest
    assert 'oroconnect-kycdev' in manifest
    dex_classes={name:False for name in ['OroConnectKycModule','KycCaptureActivity']}
    with zipfile.ZipFile(p) as z:
        assert 'assets/app.config' in z.namelist(),'BUNDLED_PUBLIC_CONFIG_MISSING'
        assert z.getinfo('assets/app.config').file_size<262144
        config=json.loads(z.read('assets/app.config'))
        assert config['android']['package']=='com.oroconnect.mobile.kycdev' and config['scheme']=='oroconnect-kycdev'
        assert config['extra']['genuineBiometricCallsAuthorized'] is False
        for name in z.namelist():
            if re.fullmatch(r'classes[0-9]*\.dex',name):
                assert z.getinfo(name).file_size<100000000
                body=z.read(name)
                for key in dex_classes:dex_classes[key]|=key.encode() in body
    assert all(dex_classes.values())
    fingerprints=re.findall(r'certificate SHA-256 digest: ([a-f0-9]{64})',outputs['APK-SIGNATURE']);assert fingerprints
    original='f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b'
    r={'path':p.relative_to(ROOT).as_posix(),'sha256':sha(p),'bytes':p.stat().st_size,'package':'com.oroconnect.mobile.kycdev','abi':'arm64-v8a','debuggable':True,'sdk_min':24,'signer_sha256':fingerprints,'matches_original_release_signer':original in fingerprints,'dex_native_class_names_present':dex_classes,'build_label':label,'fresh_for_recorded_build':True,'apk_installed':False,'runtime_interoperability':'NOT TESTED','bundled_public_configuration_verified':True,'genuine_biometric_calls_authorized':False}
    with (REPORT/'APK-VERIFICATION.json').open('x') as f:json.dump(r,f,indent=2)
    print(json.dumps(r))
if __name__=='__main__':main()
