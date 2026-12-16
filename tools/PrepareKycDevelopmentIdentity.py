"""Minimal development-only URI scheme correction, after native task closure."""
import hashlib,json,shutil
from pathlib import Path
from NativeAcceptanceBuild import ROOT,HOST,REPORT,daemons
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def main():
    assert not daemons(),'NATIVE_BUILD_STILL_ACTIVE'
    assert not (REPORT/'IDENTITY-CORRECTION.json').exists(),'IDENTITY_CHANGE_ALREADY_RECORDED'
    files=[ROOT/'mobile/app.config.js',HOST/'app.config.js',HOST/'android/app/src/main/AndroidManifest.xml'];before={}
    for p in files:
        pin=sha(p);target=REPORT/'before'/pin
        if not target.exists():shutil.copyfile(p,target)
        before[p.relative_to(ROOT.parents[1]).as_posix()]=pin
    with (REPORT/'IDENTITY-BEFORE.json').open('x') as f:json.dump(before,f,indent=2)
    for p in files[:2]:
        body=p.read_bytes();needle=b"return { ...config, name: 'OroConnect KYC Development', slug: 'oroconnect-kyc-development',"
        assert body.count(needle)==1 and b'genuineBiometricCallsAuthorized: false' in body
        p.write_bytes(body.replace(needle,needle+b" scheme: 'oroconnect-kycdev',",1))
    p=files[2];body=p.read_bytes();needle=b'<data android:scheme="oroconnect"/>';assert body.count(needle)==1
    p.write_bytes(body.replace(needle,b'<data android:scheme="oroconnect-kycdev"/>',1))
    rows=[{'path':p.relative_to(ROOT.parents[1]).as_posix(),'before_sha256':before[p.relative_to(ROOT.parents[1]).as_posix()],'sha256':sha(p)} for p in files]
    with (REPORT/'IDENTITY-CORRECTION.json').open('x') as f:json.dump({'changes':rows,'scope':'development URI scheme only','application_id':'com.oroconnect.mobile.kycdev','production_source_or_apk_modified':False,'genuine_capture_enabled':False,'prebuild_rerun':False},f,indent=2)
    print(json.dumps({'changed_files':len(rows),'development_scheme':'oroconnect-kycdev','production_operations':False}))
if __name__=='__main__':main()
