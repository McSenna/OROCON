"""Read-only baseline verifier. Writes only this new acceptance report."""
import hashlib,json,os,shutil,subprocess,sys,time
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1];REPO=ROOT.parents[1]
OLD=ROOT/'reports/module01b-build-recovery';REPORT=ROOT/'reports/module01b-native-acceptance'
PIN='e5db6b000f485a76dc45b1f23622638ece2cc875973c86d370a84cc55de3a053'
def sha(p):
    h=hashlib.sha256()
    with p.open('rb') as f:
        for b in iter(lambda:f.read(1048576),b''):h.update(b)
    return h.hexdigest()
def write(name,value):
    (REPORT/name).write_text(json.dumps(value,indent=2)+'\n',encoding='utf-8')
def protected():
    baseline=json.loads((ROOT/'BASELINE.json').read_text());sealed=0
    for source in baseline['verified_sources']:
        manifest=REPO/source['source']/'SHA256SUMS.txt';assert sha(manifest)==source['manifest_sha256']
        for line in manifest.read_text().splitlines():
            pin,name=line.split('  ',1);assert sha(REPO/name)==pin, name;sealed+=1
    e=REPO/'docs/designs/defense2-module01a-20261129/evidence-retest-20261130-r1/checkpoint-b-correlation-review/EVIDENCE.json'
    retained=json.loads(e.read_text())['retained_sha256']
    for name,pin in retained.items():assert sha(REPO/name)==pin,name
    original=json.loads((OLD/'ORIGINAL-MOBILE-HASHES.json').read_text())
    for name,pin in original.items():assert sha(REPO/name)==pin,name
    apk=json.loads((OLD/'PREFLIGHT.json').read_text())['local_signed_apk'];assert sha(REPO/apk['path'])==apk['sha256']
    assert sha(ROOT/'reports/module01b-genuine-integration/SHA256SUMS.txt')=='2487f1aa8d1006da6d53628241f17cf43188e9fc356716ec17b15102d4bf06e9'
    prior=json.loads((OLD/'BEFORE-INDEX.json').read_text())
    for name,pin in prior.items():assert sha(OLD/'before'/pin)==pin
    return {'sealed_files':sealed,'retained_checkpoint_b_files':len(retained),'original_mobile_files':len(original),'original_apk_sha256':apk['sha256'],'prior_135_before_snapshots_verified':len(prior),'production_operations':False}
def main():
    assert sha(OLD/'SHA256SUMS.txt')==PIN,'MANIFEST_PIN_MISMATCH'
    if REPORT.exists():raise RuntimeError('NEW_ACCEPTANCE_REPORT_ALREADY_EXISTS')
    REPORT.mkdir();(REPORT/'before').mkdir()
    index={};start=time.monotonic()
    try:
        lines=(OLD/'SHA256SUMS.txt').read_text().splitlines();assert len(lines)==4333
        for line in lines:
            pin,name=line.split('  ',1);p=REPO/name
            assert p.resolve().is_relative_to(ROOT.resolve()),'CHECKPOINT_PATH_ESCAPE'
            assert sha(p)==pin,name;index[name]=pin
        safety=protected()
        files=list((ROOT/'mobile/modules/oroconnect-kyc').rglob('*'))
        files+=[ROOT/'.build/kyc-recovery-host/android'/n for n in ['gradle.properties','build.gradle','settings.gradle','app/build.gradle','app/src/main/AndroidManifest.xml']]
        snapshots={}
        for p in files:
            if not p.is_file():continue
            if p.is_relative_to(ROOT/'mobile/modules/oroconnect-kyc') and 'build' in p.relative_to(ROOT/'mobile/modules/oroconnect-kyc').parts:continue
            pin=sha(p);target=REPORT/'before'/pin
            if not target.exists():shutil.copyfile(p,target)
            snapshots[p.relative_to(REPO).as_posix()]=pin
        write('CHECKPOINT-INDEX.json',index);write('BEFORE-INDEX.json',snapshots)
        state=subprocess.run(['git','-c','core.fsmonitor=false','status','--porcelain=v1','--untracked-files=no'],cwd=REPO,capture_output=True,text=True,timeout=90);assert state.returncode==0
        (REPORT/'GIT-STATUS-BEFORE.txt').write_text(state.stdout+state.stderr)
        write('CHECKPOINT.json',{'manifest_sha256':PIN,'manifest_entries_verified':len(index),'protected':safety,'git_status_matches_previous':state.stdout+state.stderr==(OLD/'GIT-STATUS-AFTER.txt').read_text(),'seconds':round(time.monotonic()-start,2),'status':'PASS'})
        print(json.dumps({'manifest_entries_verified':len(index),'protected':safety,'status':'PASS'}))
    except Exception as e:
        write('CHECKPOINT-STOP.json',{'status':'STOP','error_type':type(e).__name__,'safe_condition':str(e) if isinstance(e,AssertionError) else 'READ_OR_VERIFICATION_FAILED'});raise
if __name__=='__main__':main()
