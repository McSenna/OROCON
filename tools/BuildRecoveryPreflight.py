"""Read/hash protected sources; write new checkpoint evidence only inside workbench."""
import hashlib,json,os,shutil,subprocess
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]; REPO=ROOT.parents[1]
REPORT=ROOT/'reports/module01b-build-recovery'
PIN='2487f1aa8d1006da6d53628241f17cf43188e9fc356716ec17b15102d4bf06e9'
def sha(p):
    h=hashlib.sha256()
    with p.open('rb') as f:
        for b in iter(lambda:f.read(1024*1024),b''):h.update(b)
    return h.hexdigest()
def main():
    if REPORT.exists():raise RuntimeError('NEW_REPORT_ALREADY_EXISTS')
    manifest=ROOT/'reports/module01b-genuine-integration/SHA256SUMS.txt';assert sha(manifest)==PIN
    entries=[s.split('  ',1) for s in manifest.read_text().splitlines() if s.strip()];assert len(entries)==135
    for pin,name in entries:
        if sha(REPO/name)!=pin:raise RuntimeError('PREVIOUS_CHECKPOINT_MISMATCH')
    baseline=json.loads((ROOT/'BASELINE.json').read_text()); sealed=[]
    for source in baseline['verified_sources']:
        m=REPO/source['source']/'SHA256SUMS.txt';assert sha(m)==source['manifest_sha256'];n=0
        for line in m.read_text().splitlines():
            if not line.strip():continue
            pin,name=line.split('  ',1)
            if sha(REPO/name)!=pin:raise RuntimeError('SEALED_FILE_MISMATCH')
            n+=1
        sealed.append({'source':source['source'],'verified':n})
    e=REPO/'docs/designs/defense2-module01a-20261129/evidence-retest-20261130-r1/checkpoint-b-correlation-review/EVIDENCE.json'
    retained=json.loads(e.read_text())['retained_sha256'];assert len(retained)==24
    for name,pin in retained.items():
        if sha(REPO/name)!=pin:raise RuntimeError('PROTECTED_EVIDENCE_MISMATCH')
    a=json.loads((REPO/'release-candidates/oroconnect-defense-release-20261127-r1/APK-VERIFIED.json').read_text());apk=REPO/a['apk_path'];assert sha(apk)==a['apk_sha256']
    original={}
    for d,dirs,files in os.walk(REPO/'mobile',followlinks=False):
        dirs[:]=[x for x in dirs if x not in {'node_modules','.git','.expo','.gradle','build','dist'} and not (Path(d)/x).is_junction() and not (Path(d)/x).is_symlink()]
        for name in files:
            p=Path(d)/name
            if p.is_symlink() or name.startswith('.env') or p.suffix in {'.jks','.keystore','.apk'}:continue
            original[p.relative_to(REPO).as_posix()]=sha(p)
    state=subprocess.run(['git','-c','core.fsmonitor=false','status','--porcelain=v1','--untracked-files=no'],cwd=REPO,capture_output=True,text=True)
    REPORT.mkdir();(REPORT/'before').mkdir()
    snapshots={}
    for pin,name in entries:
        target=REPORT/'before'/pin
        if not target.exists():shutil.copyfile(REPO/name,target)
        snapshots[name]=pin
    (REPORT/'BEFORE-INDEX.json').write_text(json.dumps(snapshots,indent=2)+'\n')
    (REPORT/'ORIGINAL-MOBILE-HASHES.json').write_text(json.dumps(original,indent=2)+'\n')
    (REPORT/'GIT-STATUS-BEFORE.txt').write_text(state.stdout+state.stderr)
    result={'previous_manifest_sha256':PIN,'checkpoint_entries':135,'sealed':sealed,'retained_files':24,'local_signed_apk':{'path':a['apk_path'],'sha256':a['apk_sha256'],'package':a['package'],'version_code':a['versionCode'],'prior_verified_certificate_sha256':a['certificate_sha256'],'installed_phone_integrity':'NOT TESTED'},'original_mobile_source_files':len(original),'git_exit_code':state.returncode,'production_operations':False}
    (REPORT/'PREFLIGHT.json').write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result,indent=2))
if __name__=='__main__':main()
