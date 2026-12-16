"""Package source/evidence only. No services, deployment or biometric execution."""
import difflib
import hashlib
import json
from pathlib import Path

ROOT=Path(__file__).resolve().parents[1]
REPO=ROOT.parents[1]
REPORT=ROOT/'reports/module01b-genuine-integration'

def main():
    sources=set((ROOT/'backend/services/kyc').glob('*'))
    sources.update((ROOT/'mobile/modules/oroconnect-kyc').rglob('*'))
    sources.update(ROOT/p for p in ['.htaccess','mobile/app.config.js','mobile/src/features/kycFoundation/nativeProvider.ts',
        'mobile/tests/kycNativeFlow.test.cjs','backend/tests/KycPolicyProfileTest.php','backend/tests/KycPersistenceNativeTest.php',
        'backend/tests/RegistrationKycCapabilitiesTest.php','backend/migrations/20261130_registration_kyc_development.sql',
        'provider-sdk/composer.json','provider-sdk/composer.lock','tools/PrepareKycNativeHost.py','tools/TestKycPersistence.py',
        'tools/VerifyKycIntegration.py','tools/VerifyKycPreservation.py','tools/PackageKycIntegration.py'])
    prior=set()
    for manifest in [ROOT/'reports/module01b-foundation/SHA256SUMS.txt',ROOT/'reports/module01b-capabilities/SHA256SUMS.txt']:
        for line in manifest.read_text().splitlines():
            if line.strip():prior.add((REPO/line.split('  ',1)[1]).resolve())
    sources.update(p for p in prior if p.is_relative_to(ROOT) and p.relative_to(ROOT).parts[0] in ['backend','mobile','tools'])
    baseline=json.loads((ROOT/'BASELINE.json').read_text())['baseline_file_hashes']
    patch=[];changes=[]
    for p in sorted(x for x in sources if x.is_file()):
        relative=p.relative_to(ROOT).as_posix();before=REPORT/'before'/relative
        if before.exists():old=before.read_text(encoding='utf-8');oldname='a/'+relative
        elif p.resolve() in prior or relative in baseline:continue
        else:old='';oldname='/dev/null'
        new=p.read_text(encoding='utf-8')
        if old==new:continue
        changes.append({'path':p.relative_to(REPO).as_posix(),'kind':'modified' if oldname!='/dev/null' else 'added',
                        'sha256':hashlib.sha256(p.read_bytes()).hexdigest()})
        patch.extend(difflib.unified_diff(old.splitlines(keepends=True),new.splitlines(keepends=True),fromfile=oldname,tofile='b/'+relative))
    (REPORT/'IMPLEMENTATION.patch').write_text(''.join(patch),encoding='utf-8',newline='\n')
    (REPORT/'CHANGED-FILES.json').write_text(json.dumps(changes,indent=2)+'\n')
    paths={p for p in sources if p.is_file()}
    paths.add(ROOT/'BASELINE.json')
    paths.update(p for p in REPORT.rglob('*') if p.is_file() and p.name not in ['SHA256SUMS.txt','MANIFEST-SHA256.txt'])
    # No private DB config/keys, caches or partial third-party vendor directories.
    manifest=''.join(hashlib.sha256(p.read_bytes()).hexdigest()+'  '+p.relative_to(REPO).as_posix()+'\n' for p in sorted(paths))
    target=REPORT/'SHA256SUMS.txt';target.write_text(manifest,encoding='utf-8',newline='\n')
    pin=hashlib.sha256(target.read_bytes()).hexdigest()
    (REPORT/'MANIFEST-SHA256.txt').write_text(pin+'\n')
    # Verify every delivered entry after writing, not merely calculate a list.
    for line in target.read_text().splitlines():
        expected,name=line.split('  ',1)
        if hashlib.sha256((REPO/name).read_bytes()).hexdigest()!=expected:raise RuntimeError('PACKAGE_HASH_MISMATCH')
    print(json.dumps({'source_changes':len(changes),'manifest_entries':len(paths),'manifest_sha256':pin}))

if __name__=='__main__':main()
