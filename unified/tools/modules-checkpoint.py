"""Pin this local unified continuation. Does NOT launch a lab or build/upload.

--prepare verifies the accepted archive, records offline evidence and one fresh
read-only native preflight after sealing. --finish incorporates any real native
campaign receipt already collected; it never executes one or changes its receipt.
"""
from pathlib import Path
import ast,csv,difflib,hashlib,json,os,subprocess,sys,zipfile

R=Path(__file__).resolve().parents[1];D=R/'docs';V=D/'verification'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
dump=lambda p,v:p.write_text(json.dumps(v,indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
mode=sys.argv[1:]
if mode not in [['--prepare'],['--finish']]:raise SystemExit('Explicit checkpoint mode required')
archive=D/'checkpoints/unified-1813-20261203.zip'
assert sha(archive)=='2e53293be1eb418a294011dcc5ff04666683bae60a6bc5b243d13dc3bb4be27f'
if mode==['--prepare']:
    assert sha(R/'SHA256SUMS.txt')=='d35f26c0cca501f4e3fb0494235c98fec57ba6f3e7b8b385471aa77852b399ae','Do not reconsume accepted checkpoint'
    assert not (V/'MODULES-COMPLETION-SUMMARY.json').exists(),'Preserve prior continuation'
for p in (R/'tools').glob('*.py'):ast.parse(p.read_text(encoding='utf-8'),filename=p.name)
first=V/'modules-completion-20261203-184429-6ef344'
focused=V/'modules-completion-20261203-220433-3d8bac'
first_results=json.loads((first/'RESULTS.json').read_text())
final_results=json.loads((focused/'RESULTS.json').read_text())
assert all(x['exit_code']==0 for x in first_results[:5])
assert all(x['exit_code']==0 for x in final_results)
assert '"total_checks":149' in (first/'services-sqlite.txt').read_text()
assert 'Tests  11 passed' in (focused/'admin-mounted.txt').read_text(encoding='utf-8')
assert json.loads((V/'CUSTODY-current.json').read_text())['status']=='PASS'
assert sha(R/'mobile/package-lock.json')=='3a3a5800492c12fd13926b99e6575c77e1b63ca321ce66299e030b04f4aad15c'

if mode==['--prepare']:
    tracker=D/'MASTER-COMPLETION.csv'
    with tracker.open(encoding='utf-8',newline='')as f:reader=csv.DictReader(f);fields=reader.fieldnames;rows=list(reader)
    for row in rows:
        if row['module']=='01B':
            row['status']='PARTIAL -- EXTERNAL SOURCE/POLICY AND GENUINE ACCEPTANCE REQUIRED'
            row['remaining_gates']='Exact institutional source specification/producer; D02/D04 and external retention adapters; current native SQL/HTTP; provider/SMTP/calibration; APK/device/genuine automatic approval'
        elif row['module']=='03':
            row['implemented_or_reused']='Signed private ledger adapter/runtime composition; exact owner/resident receipt reads; original-binding reversal; uncertain-response UI guard; existing payment/PDF/print lifecycle'
            row['remaining_gates']='Actual institution-approved ledger source/producer; official receipt policy; native SQL/HTTP/concurrency and device acceptance'
        elif row['module']=='04':
            row['implemented_or_reused']='Verified designated actor; immutable requester outcomes; exact current owner/resident binding; stale verified outcome hidden; existing release gate'
        elif row['module']=='05':
            row['implemented_or_reused']='Verified-admin-only real aggregates; Manila cohorts; exact financial totals and unknown-fee separation'
        elif row['module']=='07':
            row['implemented_or_reused']='Bounded version/hash-approved guide; strict source shapes; approved-fact provider interface and honest fallback'
        elif row['module']=='08':
            row['implemented_or_reused']='One app/router/auth/CSRF/config; native campaign extended with exclusive finance migration, three service lifecycles and owned HTTP finance reads; existing appointments/complaints retained'
            row['remaining_gates']='Actual guarded native run; uncompleted broad admin suite; consolidated browser/device/genuine/old-account acceptance'
    with tracker.open('w',encoding='utf-8',newline='')as f:writer=csv.DictWriter(f,fieldnames=fields);writer.writeheader();writer.writerows(rows)
    master=D/'MASTER-COMPLETION.txt'
    prefix=('CURRENT UNIFIED CONTINUATION -- 2026-12-03\n'
        'The latest owner instruction resumes independent Modules02-08 engineering.\n'
        'MODULES-02-08-ENGINEERING.txt and verification/MODULES-COMPLETION-SUMMARY.json\n'
        'supersede older statements that all module work is deferred or that no\n'
        'ledger adapter exists. Registration is NOT complete; genuine automatic\n'
        'approval remains mandatory. Production NO-GO. One unified candidate/app/Expo.\n'
        'Exact institutional source request: REGISTRATION-AUTHORITY-SOURCE-REQUEST.txt.\n'
        'Current source changes: MODULES-SOURCE-CHANGES.json and MODULES.diff.\n\n'
        'HISTORICAL CHECKPOINT NARRATIVE BELOW (preserved, not current gate status):\n')
    master.write_text(prefix+master.read_text(encoding='utf-8'),encoding='utf-8')

skip={'node_modules','vendor','.git','.expo','.build','.build-private','dist','build','.gradle','.test-infrastructure','.codex-tmp','__pycache__','uploads','logs'}
def files():
    for directory,dirs,names in os.walk(R,followlinks=False):
        dirs[:]=sorted(n for n in dirs if n not in skip and not os.path.islink(Path(directory)/n)and not os.path.isjunction(Path(directory)/n))
        for name in sorted(names):
            p=Path(directory)/name
            if name=='SHA256SUMS.txt' or name.startswith('.env') or name.lower()in{'credentials.json','local.properties','debug.keystore'}:continue
            if p.suffix.lower()in{'.jks','.keystore','.pem','.key','.p12','.pyc','.log'}or p.is_symlink():continue
            yield p
changes=[];patch=[]
with zipfile.ZipFile(archive)as z:
    old={name:pin for pin,name in(line.split('  ',1)for line in z.read('SHA256SUMS.txt').decode().splitlines())}
    current={p.relative_to(R).as_posix():p for p in files()}
    assert not set(old)-set(current),'An accepted path was removed'
    assert all(sha(current[name])==pin for name,pin in old.items()if name.startswith('mobile/')),'Mobile source changed unexpectedly'
    for name in sorted(set(old)|set(current)):
        if name.startswith('docs/'):continue
        p=current.get(name);pin=sha(p)if p else None
        if pin==old.get(name):continue
        changes.append({'path':name,'change':'modified' if name in old else 'added','before_sha256':old.get(name),'sha256':pin})
        before=z.read(name)if name in old else b'';after=p.read_bytes()if p else b''
        if max(len(before),len(after))<1048576:
            try:patch.extend(difflib.unified_diff(before.decode('utf-8').splitlines(True),after.decode('utf-8').splitlines(True),fromfile='a/'+name,tofile='b/'+name))
            except UnicodeError:pass
dump(D/'MODULES-SOURCE-CHANGES.json',{'baseline_manifest_sha256':'d35f26c0cca501f4e3fb0494235c98fec57ba6f3e7b8b385471aa77852b399ae',
    'baseline_archive_sha256':sha(archive),'changes':changes,'all_previous_paths_retained':True,'mobile_source_unchanged':True})
(D/'MODULES.diff').write_text(''.join(patch),encoding='utf-8')

summary={'engineering':'PARTIAL -- UNIFIED REGISTRATION AND MODULES02-08','production':'NO-GO',
    'genuine_automatic_approval':'MANDATORY; NOT TESTED','independent_review':'NOT PERFORMED',
    'accepted_checkpoint_preserved':{'manifest_entries':1813,'archive_sha256':sha(archive)},
    'php_synthetic_sqlite':{'checks':149,'new_checks':50,'passed':149,'failed':0,'genuine_ledger':False,'network_calls':0},
    'additional_guard_checks':{'finance_transactions':6,'document_transactions':4,'document_create_inert_pdo':79,'document_history':33,'native_resource_console':6},
    'admin_focused':{'tests':11,'passed':11,'failed':0,'lint':'PASS','unified_build':'PASS','reports':str(focused.relative_to(R))},
    'prior_run':{'report':str(first.relative_to(R)),'preserved_failures':['incomplete broad admin run timed out; AdminSelection case failed','default production build correctly refused missing HTTPS API configuration']},
    'full_admin_suite':'NOT COMPLETED; focused rerun does not establish unrelated selection acceptance',
    'mobile':{'source_unchanged_from_1813':True,'historical_full_suite_passed':437,'rerun':False,'physical_acceptance':'NOT TESTED'},
    'native_db_http':'NOT TESTED','native_preflight_initial_observation':{'available_memory_mib':427,'required_memory_mib':512,'services_started':False,'status':'BLOCKED_NOT_STARTED'},
    'new_native_services':'SOURCE PREPARED; actual migration/HTTP/status/receipt checks NOT TESTED',
    'custody':json.loads((V/'CUSTODY-current.json').read_text()),'source_changes':len(changes),
    'production_operations':False,'genuine_identity_data':False,'provider_calls':0,'cloud_uploads':0,'apk_changed':False,'main_xampp_database_connections':0}
preflight=V/'MODULES-NATIVE-PREFLIGHT.json'
if mode==['--finish'] and preflight.exists():summary['native_preflight_latest']=json.loads(preflight.read_text())
selection=[]
for folder in sorted(V.glob('modules-completion-*')):
    results_path=folder/'RESULTS.json';log=folder/'admin-selection.txt'
    if not results_path.exists() or not log.exists():continue
    results=json.loads(results_path.read_text())
    if any(x['name']=='admin-selection' and x['exit_code']==0 for x in results) and 'Tests  8 passed' in log.read_text(encoding='utf-8'):
        selection.append({'report':str(folder.relative_to(R)),'tests':8,'passed':8,'log_sha256':sha(log)})
if selection:
    summary['admin_selection']=selection[-1]
    summary['full_admin_suite']='PASS across two serial runs: 11 focused + 8 selection; not human browser acceptance'
    summary['admin_configured_test_total']=19
# Prefer actual later successful coverage reports without relabelling them native.
for folder in sorted(V.glob('modules-completion-*')):
    rp=folder/'RESULTS.json';log=folder/'services-sqlite.txt'
    if not rp.exists() or not log.exists():continue
    results=json.loads(rp.read_text())
    if not any(x['name']=='services-sqlite' and x['exit_code']==0 for x in results):continue
    lines=[json.loads(line)for line in log.read_text(encoding='utf-8').splitlines()if line.strip()]
    body=lines[-1]
    if body.get('status')=='PASS' and body.get('total_checks',0)>=149:
        summary['php_synthetic_sqlite']={'checks':body['total_checks'],'new_checks':body['additional_checks'],
            'passed':body['total_checks'],'failed':0,'genuine_ledger':False,'network_calls':0,
            'report':str(folder.relative_to(R)),'log_sha256':sha(log)}
resource_session=V/'NATIVE-RESOURCE-SESSION-20261203-2305.json'
if resource_session.exists():
    session=json.loads(resource_session.read_text());last=session['memory_observations'][-1]
    summary['native_resource_session']={'path':str(resource_session.relative_to(R)),'sha256':sha(resource_session),
        'observations':session['memory_observations'],'main_xampp_process':session['main_xampp_database']}
    summary['native_preflight_latest']={'exit_code':last['exit_code'],'execution_mode':'--check-only',
        'result':{'status':'BLOCKED_NOT_STARTED','available_memory_mib':last['available_memory_mib'],
                  'required_memory_mib':512,'services_started':False,'blocker':'INSUFFICIENT_AVAILABLE_RAM'}}
native=[]
for path in sorted(V.glob('REGISTRATION-NATIVE-*.json')):
    if path.name=='REGISTRATION-NATIVE-PREFLIGHT.json':continue
    v=json.loads(path.read_text());native.append({'path':str(path.relative_to(R)),'sha256':sha(path),'result':v})
if native:
    summary['native_campaigns']=native
    summary['native_db_http']='PASS'if all(v['result']['status']=='PASS'for v in native)else'FAIL/PARTIAL; preserve receipts and review'
dump(V/'MODULES-COMPLETION-SUMMARY.json',summary)
def seal():
    body=''.join(sha(p)+'  '+p.relative_to(R).as_posix()+'\n'for p in sorted(files()))
    (R/'SHA256SUMS.txt').write_text(body,encoding='utf-8',newline='\n')
    for line in body.splitlines():pin,name=line.split('  ',1);assert sha(R/name)==pin,name
    return len(body.splitlines())
entries=seal()
if mode==['--prepare']:
    p=subprocess.run([sys.executable,'-B',R/'tools/registration-native-lab.py','--check-only'],cwd=R,capture_output=True,text=True,timeout=40)
    try:result=json.loads(p.stdout)
    except json.JSONDecodeError:result={'status':'STOP_PREFLIGHT_UNCONFIRMED','output':p.stdout,'error':p.stderr}
    observation={'exit_code':p.returncode,'execution_mode':'--check-only','result':result}
    dump(preflight,observation);summary['native_preflight_latest']=observation;dump(V/'MODULES-COMPLETION-SUMMARY.json',summary);entries=seal()
print(json.dumps({'status':'CHECKSUM_PINNED_NOT_RELEASE_APPROVAL','entries':entries,'manifest_sha256':sha(R/'SHA256SUMS.txt'),
    'source_changes':len(changes),'native_preflight':summary.get('native_preflight_latest'),'production':'NO-GO'}),flush=True)
