"""Read/hash only outside workbench. Never launches a lab or reads private values."""
import hashlib
import json
from pathlib import Path

ROOT=Path(__file__).resolve().parents[1]
REPO=ROOT.parents[1]
REPORT=ROOT/'reports/module01b-genuine-integration'

def digest(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def entries(manifest):
    for line in manifest.read_text(encoding='utf-8-sig').splitlines():
        if line.strip():
            pin,name=line.split('  ',1)
            yield pin,REPO/name

def main():
    baseline=json.loads((ROOT/'BASELINE.json').read_text())
    result={'sealed_candidates':[],'retained_checkpoint_b':{},'unexpected_changes':[]}
    for source in baseline['verified_sources']:
        manifest=REPO/source['source']/'SHA256SUMS.txt'
        if digest(manifest)!=source['manifest_sha256']:raise RuntimeError('PROTECTED_MANIFEST_CHANGED')
        n=0
        for pin,p in entries(manifest):
            if digest(p)!=pin:raise RuntimeError('PROTECTED_SEALED_FILE_CHANGED')
            n+=1
        result['sealed_candidates'].append({'source':source['source'],'entries_verified':n,'unchanged':True})
    evidence=REPO/'docs/designs/defense2-module01a-20261129/evidence-retest-20261130-r1/checkpoint-b-correlation-review/EVIDENCE.json'
    pins=json.loads(evidence.read_text())['retained_sha256']
    for name,pin in pins.items():
        if digest(REPO/name)!=pin:raise RuntimeError('PROTECTED_CHECKPOINT_B_EVIDENCE_CHANGED')
    result['retained_checkpoint_b']={'files_verified':len(pins),'unchanged':True,'contents_disclosed':False}
    old=ROOT/'reports/module01b-capabilities/SHA256SUMS.txt'
    if digest(old)!='d5616563cb4301d2b35e038ba18970c7da837e53baf06a564d80ca265540890b':raise RuntimeError('PRIOR_MANIFEST_CHANGED')
    changed=[];oldn=0
    for pin,p in entries(old):
        oldn+=1
        if digest(p)==pin:continue
        relative=p.relative_to(ROOT)
        before=REPORT/'before'/relative
        if not before.exists() or digest(before)!=pin:raise RuntimeError('UNEXPECTED_PREVIOUS_STAGE_DRIFT')
        changed.append(relative.as_posix())
    result['previous_manifest']={'entries':oldn,'manifest_unchanged':True,'authorized_current_source_changes_with_before_snapshot':changed}
    # Prior authorized changes to the inherited workbench are explicitly listed;
    # all other inherited source/configuration remains byte-identical.
    allowed={'mobile/App.tsx','mobile/app.config.js','mobile/src/features/registrationIntake/captureFiles.ts',
             'mobile/tests/module01aFetchReceiver.test.cjs'}
    prior_test=ROOT/'mobile/tests/module01aFetchReceiver.test.cjs'
    if digest(prior_test)!='bc3ee5d7cb984dc8223556181798bfa7404bc2d02a42f24d0f9bc4455cb12a77':
        raise RuntimeError('PRIOR_TEST_RELOCATION_CHANGED')
    inherited=[]
    for name,pin in baseline['baseline_file_hashes'].items():
        if digest(ROOT/name)!=pin:
            inherited.append(name)
            if name not in allowed:result['unexpected_changes'].append(name)
    result['inherited_workbench']={'entries_checked':len(baseline['baseline_file_hashes']),'authorized_changes':inherited}
    result.update({'production_operations':False,'acceptance_lab_restarted':False,'apk_built_or_installed':False})
    (REPORT/'PRESERVATION.json').write_text(json.dumps(result,indent=2)+'\n')
    print(json.dumps(result,indent=2))
    if result['unexpected_changes']:raise RuntimeError('UNEXPECTED_INHERITED_DRIFT')

if __name__=='__main__':main()
