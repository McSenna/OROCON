"""Seal current local registration work after final logs close; no services/network.
Preserves old source+manifest in the previously verified exclusive zip archive.
Does not confer independent approval, deployment authority or genuine acceptance.
"""
from pathlib import Path
import csv,difflib,hashlib,json,os,re,zipfile
root=Path(__file__).resolve().parents[1];docs=root/'docs';v=docs/'verification'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
dump=lambda p,value:p.write_text(json.dumps(value,indent=2,ensure_ascii=False)+'\n',encoding='utf-8',newline='\n')
for p in [v/'REGISTRATION-SUMMARY.json',docs/'REGISTRATION-SOURCE-CHANGES.json',docs/'REGISTRATION.diff']:
    assert not p.exists(),'Exclusive final report already exists; preserve it.'
archive=docs/'checkpoints/unified-1170-20261202.zip'
assert sha(archive)=='f6f73bf82290e4ae00f7a2893280bcd93238821e2f676fbde5dfe5723b527842'
assert sha(root/'SHA256SUMS.txt')=='1cfe9f014c76468dd28cc312d5b16e0072548da6a965ca58b56651d5f402ea17','Preserve existing active manifest.'
capture=v/'REGISTRATION-EXPORT-SOURCE-INVENTORY.json';scope=json.loads(capture.read_text())
assert capture.read_bytes()==(docs/'MOBILE-UPLOAD-SCOPE.json').read_bytes()
for item in scope['inventory']:assert sha(root/'mobile'/item['path'])==item['sha256'],item['path']
assert sha(root/'mobile/package-lock.json')=='3a3a5800492c12fd13926b99e6575c77e1b63ca321ce66299e030b04f4aad15c'
history=[]
for p in sorted(v.glob('RUN-*.json')):
    history.extend([{**r,'journal':p.name}for r in json.loads(p.read_text())])
latest={}
for r in history:
    rank=int(re.search(r'-r(\d+)\.txt$',r['output'])[1])
    if r['name']not in latest or rank>latest[r['name']][0]:latest[r['name']]=(rank,r)
names=['registration-mobile-full-tests','registration-mobile-typescript','registration-mobile-lint','registration-admin-tests','registration-admin-lint','android-metro-hermes-export','frontend-unified-build']
selected=[]
for name in names:
    r=latest[name][1];assert r['status']=='PASS'and r['exit_code']==0,r
    selected.append({**r,'sha256':sha(v/r['output'])})
mobile=(v/latest[names[0]][1]['output']).read_text()
assert '# tests 434' in mobile and '# pass 434' in mobile and '# fail 0'in mobile
assert 'Tests  9 passed'in(v/latest['registration-admin-tests'][1]['output']).read_text()
runs=sorted((v/'registration-completion').glob('run-*'));focused=runs[-1];fresults=json.loads((focused/'RESULTS.json').read_text())
assert all(r['exit_code']==0 and r['status']=='PASS'for r in fresults)
regdir=sorted(v.glob('registration-regressions-*'))[-1];reg=json.loads((regdir/'RESULTS.json').read_text())
assert not reg['syntax_failures']and all(r['exit_code']==0 for r in reg['results'])
custody=json.loads((v/'CUSTODY-current.json').read_text());assert custody['status']=='PASS'and custody['tracked_git_status_unchanged']
bundles=list((root/'mobile/.build/unified-android/_expo/static/js/android').glob('*.hbc'));assert len(bundles)==1
counts={}
for r in fresults:
    if r['name'].startswith('syntax-'):continue
    t=(focused/r['output']).read_text(encoding='utf-8')
    if t.lstrip().startswith('{'):
        data=json.loads(t);counts[r['name']]=data.get('checks',data.get('passed'))
    else:
        m=re.search(r'(\d+) A1 .* checks; 0 failures',t);assert m,t[:120];counts[r['name']]=int(m[1])
prior_failures=[]
for folder in runs[:-1]:
    p=folder/'RESULTS.json'
    if p.exists():
        prior_failures.extend([{**r,'run':folder.relative_to(root).as_posix()}for r in json.loads(p.read_text())if r['status']!='PASS'])
summary={'engineering':'ENGINEERING PARTIAL','acceptance':'PARTIAL -- ENGINEERING REMAINING','production':'NO-GO',
    'current_selected_runs':selected,'full_mobile':{'tests':434,'passed':434,'failed':0},'admin_tests':{'tests':9,'passed':9,'failed':0},
    'focused_php':{'run':focused.relative_to(root).as_posix(),'checks_by_suite':counts,'syntax_files':sum(r['name'].startswith('syntax-')for r in fresults),'all_exit_zero':True},
    'prior_contract_regressions':{'report':(regdir/'RESULTS.json').relative_to(root).as_posix(),'suites':reg['results'],'changed_php_syntax_files':reg['syntax_files'],'syntax_failures':[]},
    'lint':'Exit0; mobile two duplicate-import warnings; admin one effect-cleanup-ref warning. Logs retained. Not zero-warning claim.',
    'bundles':{'android':'Metro/Hermes only; NOT APK','hbc_sha256':sha(bundles[0]),'frontend':'local Vite unified build; NOT browser acceptance','source_inventory_sha256':sha(capture),'source_files':scope['files'],'source_bytes':scope['bytes'],'upload_scope_checks':233,'native_apk_assembly':'NOT TESTED'},
    'retained_failed_php_runs':prior_failures,'retained_mobile_failure':{'run':'registration-mobile-full-tests-r1.txt','passed':432,'failed':2,'resolution':'Stale heading and back-side structural assertions updated; final434/434PASS'},
    'intermittent_storage_failure':'Retained INTAKE_OCR_EVIDENCE_CHANGED in prior run; immediate standalone passed; exact transient not captured. Snapshot now ignores read-induced atime only, retaining identity/custody/size/mtime/ctime plus AEAD and plaintext digest. Final13checksPASS; native concurrency still NOT TESTED.',
    'custody_report_sha256':sha(v/'CUSTODY-current.json'),'custody':custody,
    'memory_observation':{'total_mib':3901,'available_mib':468,'required_minimum_mib':512,'timing':'Earlier read-only observation during this follow-up; not a current guarantee','database_started':False},
    'eas_identity_attempt':{'exit_code':1,'safe_error':'uv_os_get_passwd ENOMEM before identity','authenticated_account':'UNVERIFIED','current_free_allowance':'UNVERIFIED','upload_or_build':False},
    'synthetic_full_unified_http_mariadb_acceptance':'NOT TESTED; historical isolated synthetic approval preserved, not replaced by unit results',
    'not_tested':['Native MariaDB migrations/locking/concurrency/current HTTP registration','Actual approved document layouts/authenticity','SMTP delivery','Genuine AWS liveness/comparison/calibration','Physical Android/native APK assembly','Current human browser/admin/manual-review acceptance','Genuine automatic account approval and fresh login','Production deployment'],
    'engineering_blockers':['D06 incompatible lock order and revision-specific resubmission/KYC','Actual automated authoritative document/eligibility/fraud producer','Policy-compatible evidence purge/holds/retention composition','Official release-mode admission/handoff','Unified evidence-bound HTTP/MariaDB campaign'],
    'independent_review':'NOT PERFORMED; author tests are not independent approval','services_started':False,'database_connections':0,'production_operations':False,'genuine_data_processed':False,'provider_network_calls':0,'smtp_network_calls':0}
dump(v/'REGISTRATION-SUMMARY.json',summary)
skip={'node_modules','vendor','.git','.expo','.build','.build-private','dist','build','.gradle','.test-infrastructure','.codex-tmp','__pycache__','uploads','logs'}
def files():
    for directory,dirs,names in os.walk(root,followlinks=False):
        dirs[:]=sorted(d for d in dirs if d not in skip and not os.path.islink(Path(directory)/d)and not os.path.isjunction(Path(directory)/d))
        for name in sorted(names):
            p=Path(directory)/name
            if name=='SHA256SUMS.txt'or name.startswith('.env')or name.lower()in{'credentials.json','local.properties','debug.keystore'}:continue
            if p.suffix.lower()in{'.jks','.keystore','.pem','.key','.p12','.pyc','.log'}or p.is_symlink():continue
            yield p
changes=[];patch=[]
with zipfile.ZipFile(archive)as z:
    old={name:pin for pin,name in(line.split('  ',1)for line in z.read('SHA256SUMS.txt').decode().splitlines())}
    current={p.relative_to(root).as_posix():p for p in files()}
    for name in sorted(set(old)|set(current)):
        if name.startswith('docs/'):continue
        p=current.get(name);newpin=sha(p)if p else None
        if newpin==old.get(name):continue
        changes.append({'path':name,'change':'deleted'if p is None else'modified'if name in old else'added','before_sha256':old.get(name),'sha256':newpin})
        before=z.read(name)if name in old else b'';after=p.read_bytes()if p else b''
        if max(len(before),len(after))<1048576:
            try:patch.extend(difflib.unified_diff(before.decode('utf-8').splitlines(keepends=True),after.decode('utf-8').splitlines(keepends=True),fromfile='a/'+name,tofile='b/'+name))
            except UnicodeError:pass
    missing=[name for name in old if name not in current]
    assert not missing,missing
dump(docs/'REGISTRATION-SOURCE-CHANGES.json',{'baseline':'archived1170-entrycheckpoint','changes':changes,'missing_previous_paths':missing})
(docs/'REGISTRATION.diff').write_text(''.join(patch),encoding='utf-8',newline='\n')
manifest=''.join(sha(p)+'  '+p.relative_to(root).as_posix()+'\n'for p in sorted(files()))
(root/'SHA256SUMS.txt').write_text(manifest,encoding='utf-8',newline='\n')
for line in manifest.splitlines():
    pin,name=line.split('  ',1);assert sha(root/name)==pin,name
print(json.dumps({'status':'CHECKPOINT_PINNED_NOT_RELEASE_APPROVAL','manifest_sha256':sha(root/'SHA256SUMS.txt'),'entries':len(manifest.splitlines()),'source_changes':len(changes),'focused_php_counts':counts,'changed_php_syntax_files':reg['syntax_files'],'production_operations':False}))
