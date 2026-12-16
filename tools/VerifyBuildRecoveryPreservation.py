"""Read protected artifacts, write only this new recovery report."""
import hashlib,json,socket,subprocess
from pathlib import Path
from WindowsOwnedProcess import identity
ROOT=Path(__file__).resolve().parents[1];REPO=ROOT.parents[1];REPORT=ROOT/'reports/module01b-build-recovery'
def sha(p):
    h=hashlib.sha256()
    with p.open('rb') as f:
        for b in iter(lambda:f.read(1048576),b''):h.update(b)
    return h.hexdigest()
def main():
    before=json.loads((REPORT/'BEFORE-INDEX.json').read_text());changed=[];unchanged=0
    for name,pin in before.items():
        assert sha(REPORT/'before'/pin)==pin
        if sha(REPO/name)==pin:unchanged+=1
        else:
            if '/reports/' in name or '/tools/' in name:raise RuntimeError('HISTORICAL_ARTIFACT_CHANGED')
            changed.append(name)
    old=ROOT/'reports/module01b-genuine-integration/SHA256SUMS.txt'
    assert sha(old)=='2487f1aa8d1006da6d53628241f17cf43188e9fc356716ec17b15102d4bf06e9'
    baseline=json.loads((ROOT/'BASELINE.json').read_text());sealed=0
    for source in baseline['verified_sources']:
        manifest=REPO/source['source']/'SHA256SUMS.txt';assert sha(manifest)==source['manifest_sha256']
        for line in manifest.read_text().splitlines():
            if line.strip():pin,name=line.split('  ',1);assert sha(REPO/name)==pin;sealed+=1
    ev=REPO/'docs/designs/defense2-module01a-20261129/evidence-retest-20261130-r1/checkpoint-b-correlation-review/EVIDENCE.json'
    retained=json.loads(ev.read_text())['retained_sha256']
    for name,pin in retained.items():assert sha(REPO/name)==pin
    originals=json.loads((REPORT/'ORIGINAL-MOBILE-HASHES.json').read_text())
    for name,pin in originals.items():assert sha(REPO/name)==pin
    preflight=json.loads((REPORT/'PREFLIGHT.json').read_text());apk=preflight['local_signed_apk'];assert sha(REPO/apk['path'])==apk['sha256']
    main=identity(9292)
    # Historical CIM CreationDate is microsecond precision. GetProcessTimes is
    # 100-ns precision; compare at the recorded precision, retaining both values.
    assert main and main['CreationTicks']//10==639314189897635170//10 and Path(main['ExecutablePath']).resolve()==Path('C:/xampp/mysql/bin/mysqld.exe').resolve()
    ports={}
    for port in [33957,33961,33938,33939]:
        with socket.socket() as s:s.settimeout(.3);ports[str(port)]=s.connect_ex(('127.0.0.1',port))==0
    assert not any(ports.values())
    state=subprocess.run(['git','-c','core.fsmonitor=false','status','--porcelain=v1','--untracked-files=no'],cwd=REPO,capture_output=True,text=True,timeout=90)
    (REPORT/'GIT-STATUS-AFTER.txt').write_text(state.stdout+state.stderr)
    result={'historical_checkpoint_entries_before_snapshots_verified':len(before),'historical_entries_live_unchanged':unchanged,'authorized_changed_live_sources':changed,'historical_manifest_unchanged':True,'sealed_files_verified':sealed,'retained_checkpoint_b_files_verified':len(retained),'original_mobile_source_files_unchanged':len(originals),'local_signed_apk_unchanged':True,'installed_phone_integrity':'NOT TESTED','main_xampp_process_same_generation':True,'main_xampp_creation_ticks_native':main['CreationTicks'],'main_xampp_creation_ticks_historical_cim':639314189897635170,'generation_comparison_precision':'one microsecond (historical CIM precision)','main_database_connection_made':False,'unit_or_old_acceptance_listener_present':ports,'tracked_git_status_unchanged':state.stdout+state.stderr==(REPORT/'GIT-STATUS-BEFORE.txt').read_text(),'production_operations':False}
    result['shared_temporary_metro_cache_preservation']='NOT VERIFIED: initial default-store reset invoked; see CACHE-ISOLATION-FINDING.txt'
    (REPORT/'PRESERVATION.json').write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result,indent=2))
if __name__=='__main__':main()
