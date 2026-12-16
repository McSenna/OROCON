"""Local checkpoint inventory only. No services, database, network or build.

Run once after the verification logs have closed. Refuses to replace a previous
checkpoint. A source checkpoint does not authorize an upload or deployment.
"""
from pathlib import Path
import csv
import difflib
import hashlib
import json
import os
import re

root = Path(__file__).resolve().parents[1]
docs = root / 'docs'
reports = docs / 'verification'
outputs = [reports/'FINAL-SUMMARY.json', docs/'SOURCE-CHANGES.json',
           docs/'IMPLEMENTATION.diff', docs/'MASTER-COMPLETION.csv', root/'SHA256SUMS.txt']
assert not any(p.exists() for p in outputs), 'Preserve existing checkpoint; do not overwrite.'
digest = lambda p: hashlib.sha256(p.read_bytes()).hexdigest()
dump = lambda p, v: p.write_text(json.dumps(v, indent=2, ensure_ascii=False)+'\n', encoding='utf-8', newline='\n')

# Bind the completed final JS export to exactly the source that preceded it.
capture = reports/'FINAL-EXPORT-SOURCE-INVENTORY.json'
scope = json.loads(capture.read_text(encoding='utf-8'))
assert digest(capture) == 'aff70bf732c5f9117348172a4917518059c6c1b70d7b14d05f592099c5e9cd56'
assert capture.read_bytes() == (docs/'MOBILE-UPLOAD-SCOPE.json').read_bytes()
for item in scope['inventory']:
    p = root/'mobile'/item['path']
    assert p.resolve().is_relative_to((root/'mobile').resolve())
    assert digest(p) == item['sha256'], item['path']
assert digest(root/'mobile/package-lock.json') == '3a3a5800492c12fd13926b99e6575c77e1b63ca321ce66299e030b04f4aad15c'

# Keep every old failure. Select current named runs; do not sum overlapping runs.
history = []
for p in [reports/'RESULTS.json', *sorted(reports.glob('RUN-*.json'))]:
    if p.exists():
        for item in json.loads(p.read_text(encoding='utf-8')):
            history.append({**item, 'journal':p.name})
latest = {}
for item in history:
    revision = re.search(r'-r(\d+)\.txt$', item['output'])
    rank = int(revision.group(1)) if revision else 0
    if item['name'] not in latest or rank >= latest[item['name']][0]:
        latest[item['name']] = (rank, item)
required = [
    'mobile-final-tests', 'mobile-final-additions',
    'mobile-post-integration-typescript', 'mobile-final-lint',
    'mobile-test-import-lint', 'frontend-targeted-tests', 'frontend-changed-lint',
    'android-metro-hermes-export', 'frontend-unified-build',
    'php-final-DocumentCreateLockingTest', 'php-final-finance-transaction-guards',
    'php-final-identity-encryption', 'php-final-analytics-assistant',
    'php-final-activation-guard', 'php-encrypted-image-storage',
    'php-RegistrationIntakeFieldPolicyTest', 'php-RegistrationIntakeJsonTest',
]
selected = []
for name in required:
    item = latest[name][1]
    assert item['status']=='PASS' and item['exit_code']==0, item
    p = reports/item['output']
    assert p.is_file()
    selected.append({**item, 'log_sha256':digest(p)})
syntax = json.loads((reports/'php-final-syntax.json').read_text())
assert syntax == {'files':48, 'failures':[]}
custody = json.loads((reports/'CUSTODY-current.json').read_text())
assert custody['status']=='PASS' and custody['tracked_git_status_unchanged'] is True
exports = list((root/'mobile/.build/unified-android/_expo/static/js/android').glob('*.hbc'))
assert len(exports)==1
bundle = exports[0]
full_mobile = (reports/latest['mobile-final-tests'][1]['output']).read_text(encoding='utf-8')
assert '# tests 420' in full_mobile and '# pass 420' in full_mobile and '# fail 0' in full_mobile

summary = {
    'status':'PARTIAL_ENGINEERING_NOT_RELEASE_ACCEPTANCE',
    'active_source':'development/defense2/unified',
    'production_release':'NO-GO',
    'test_counts':{
        'full_mobile':{'passed':420,'failed':0,'skipped':0},
        'later_targeted_mobile':{'passed':8,'failed':0,'not_additive_to_full_suite':True},
        'admin_mounted_and_endpoint':{'passed':5,'failed':0},
        'a1_field_and_json_regressions':{'checks':712,'passed':True},
        'finance_sqlite_in_memory':{'checks':99,'passed':True,'native_mariadb':False},
        'document_create_locking_inert_pdo':{'checks':79,'passed':True,'native_concurrency':False},
        'transaction_guards':6,'encryption_codec':17,'real_synthetic_png_encrypted_storage':6,
        'activation_guard':5,'changed_php_syntax':48,
    },
    'current_selected_runs':selected,
    'latest_named_run_index':[v[1] for k,v in sorted(latest.items())],
    'history_note':'All failed/timeout logs remain. Old named mobile runs are superseded by the full 420-test run and later targeted corrections. Upload scope was reverified after stale-inventory failure; no cloud archive was uploaded.',
    'lint':'PASS; full mobile lint retains one pre-existing no-empty-object-type warning. Later changed files and test-import correction pass.',
    'builds':{
        'admin_vite_unified':'PASS; bundle-size warning retained',
        'android_metro_hermes':'PASS; final export r3, no native assembly',
        'source_inventory_sha256':digest(capture),
        'source_files_verified':len(scope['inventory']),
        'hbc_path':bundle.relative_to(root).as_posix(),
        'hbc_bytes':bundle.stat().st_size,'hbc_sha256':digest(bundle),
        'lockfile_sha256':digest(root/'mobile/package-lock.json'),
        'installed_sdk':'Expo54.0.37 / React19.1.0 / RN0.81.5 / expo-file-system19.0.24',
        'native_apk_assembly':'NOT TESTED',
        'eas_upload_scope_observation':{'checks':232,'files':213,'status':'PASS','tool_exit_code':0,'cloud_archive_created':False,'upload_performed':False},
    },
    'protected_evidence':{'report':'CUSTODY-current.json','sha256':digest(reports/'CUSTODY-current.json'),'status':'PASS'},
    'native_database':{'status':'BLOCKED_NOT_STARTED','preflight_receipt':'NATIVE-PREFLIGHT-STOP.json',
                       'available_memory_later_observed_mib':430,'required_available_mib':512,
                       'migration_and_concurrency':'NOT TESTED','database_initialized_or_started':False},
    'not_tested':['New human browser UI acceptance','Physical Android capture/lifecycle/FLAG_SECURE/print',
                  'Native Kotlin/Gradle compilation','MariaDB migration/constraints/concurrency',
                  'Live trusted ledger/official receipts','Live generative AI provider',
                  'Genuine AWS liveness/face comparison/calibration','Genuine automatic registration approval',
                  'Consolidated HTTP/session/database end-to-end acceptance','Production migration or deployment'],
    'remaining_engineering':['Trusted genuine-development KYC composition using approved provider/policy inputs',
                             'Trusted financial ledger adapter and approved official-receipt format',
                             'Approved assistant corpus/provider composition',
                             'Official release-mode/native admission and signing-compatible handoff',
                             'Resolve defects found by native database, browser and device acceptance'],
    'external_gates':['Nine D02/D04 items remain unapproved','Fees/waivers/staff/signatory/historical cutover/receipt policies',
                      'Institution-authorized genuine backend, AWS/OTP, participant consent and budget',
                      'Threshold calibration with authorized genuine positive/negative cases',
                      'Existing Expo private distribution decision and refreshed free quota/auth',
                      'Separate exact upload/build and final release approvals'],
    'independent_review':'NOT PERFORMED; implementation author tests are not independent approval',
    'services_started':False,'production_operations':False,'genuine_data_processed':False,
    'prior_module01a_browser_database_mismatch':'PRESERVED_UNRESOLVED; these unit tests do not replace evidence-bound human acceptance',
}
dump(reports/'FINAL-SUMMARY.json', summary)

rows = [
 ['01B','Genuine facial KYC and automatic registration approval','Accepted intake/OTP/KYC/approval reused; shared navigation/origin; encrypted originals; activation fences','PARTIAL','Genuine factory/providers/policies/calibration/device and genuine auto-approval acceptance','01A; D02/D04; trusted provider'],
 ['02','Three canonical document workflows, fees, PDF/pickup/notifications/audit','Versioned server fee snapshots; stale quote rejection; existing workflow/PDF reused','PARTIAL','Approved schedules/signatory/eligibility and historical cutover; native DB and UI acceptance','04; 03 for payment-gated release'],
 ['03','Owned payment/receipt lifecycle and print/download/refund/void/reconciliation','Prepared SQL; append-only money records; trusted ledger boundary; owned PDF and Android print dialog','PARTIAL','Trusted ledger adapter; official receipt authority/format; native compile/device and concurrency','02; 04'],
 ['04','Requester-to-request verification by designated staff','Owner/resident binding; immutable reasoned outcomes; current review gates release','PARTIAL','Approved staff/policy designation; operational acceptance','02/03 shared transaction'],
 ['05','Real database analytics with explicit dates and metric definitions','Admin-only aggregate endpoint/view; Manila date edges; unknown fee separation','PARTIAL','Approve definitions; MariaDB execution/performance; human UI validation','02; 03; 04'],
 ['06','Scoped Android screenshot and recording protection','Reference-counted FLAG_SECURE; lifecycle/focus races guarded; fail closed without native module','PARTIAL','APK compile; physical screenshot/recording/task-switcher/rotation acceptance','Independent; shared native module'],
 ['07','Grounded system assistant from approved sources and current fees','Version/hash-approved retrieval; safe labelled guide fallback; no arbitrary provider policy text','PARTIAL','Approved corpus and provider; genuine provider acceptance if generative AI required','02 fees; otherwise independent'],
 ['08','Integrated registration/document/appointment/complaint/admin workflows','One app/router/auth/CSRF/config; existing appointments and complaints preserved','PARTIAL','Consolidated HTTP/DB/browser/device/old-account compatibility and genuine workflow acceptance','All modules'],
]
with (docs/'MASTER-COMPLETION.csv').open('x',encoding='utf-8',newline='') as f:
    w=csv.writer(f);w.writerow(['module','original_scope','implemented_or_reused','status','remaining_gates','dependency']);w.writerows(rows)

skip={'node_modules','vendor','.git','.expo','.build','.build-private','dist','build','.gradle',
      '.test-infrastructure','.codex-tmp','__pycache__','uploads','logs'}
def files():
    for base, dirs, names in os.walk(root, followlinks=False):
        dirs[:] = sorted(d for d in dirs if d not in skip and not os.path.islink(Path(base)/d)
                         and not os.path.isjunction(Path(base)/d))
        for name in sorted(names):
            p=Path(base)/name
            if name=='SHA256SUMS.txt' or name.startswith('.env') or name.lower() in {'credentials.json','local.properties','debug.keystore'}:continue
            if p.suffix.lower() in {'.jks','.keystore','.pem','.key','.p12','.pyc','.log'}:continue
            if p.is_symlink():continue
            yield p

baseline=json.loads((docs/'SOURCE-BASELINE.json').read_text(encoding='utf-8'))
current={p.relative_to(root).as_posix():digest(p) for p in files()}
changes=[];patch=[]
text_ext={'.php','.py','.cjs','.js','.jsx','.ts','.tsx','.kt','.java','.json','.sql','.xml','.gradle','.properties','.txt','.csv'}
for name, pin in sorted(current.items()):
    # Generated reports document changes, but do not become their own source diff.
    if name.startswith('docs/') or name=='tools/finalize-checkpoint.py':continue
    if baseline.get(name)==pin:continue
    status='modified' if name in baseline else 'added'
    changes.append({'path':name,'change':status,'before_sha256':baseline.get(name),'sha256':pin})
    new=root/name
    old=root.parent/name
    before=None
    if status=='modified' and old.is_file() and digest(old)==baseline[name]:
        try:before=old.read_text(encoding='utf-8').splitlines(keepends=True)
        except UnicodeError:pass
    elif status=='added':before=[]
    if new.suffix in text_ext and new.stat().st_size<1048576 and before is not None:
        try:after=new.read_text(encoding='utf-8').splitlines(keepends=True)
        except UnicodeError:continue
        patch.extend(difflib.unified_diff(before,after,fromfile='a/'+name,tofile='b/'+name))
missing=[name for name in baseline if name not in current and not any(part in skip for part in Path(name).parts)]
dump(docs/'SOURCE-CHANGES.json',{'baseline_files':len(baseline),'changes':changes,
     'baseline_paths_not_in_final_inventory':missing,'note':'Preserved original workbench is used for before-text only when its hash exactly matches the captured baseline. Protected overlays and added native host files are additions. Source pins include files whose textual diff is unavailable.'})
(docs/'IMPLEMENTATION.diff').write_text(''.join(patch),encoding='utf-8',newline='\n')
manifest=''.join(digest(p)+'  '+p.relative_to(root).as_posix()+'\n' for p in sorted(files()))
(root/'SHA256SUMS.txt').write_text(manifest,encoding='utf-8',newline='\n')
# Verify every generated manifest member before reporting the checkpoint pin.
for line in manifest.splitlines():
    pin,name=line.split('  ',1);assert digest(root/name)==pin,name
print(json.dumps({'status':'CHECKPOINT_PINNED_NOT_RELEASE_APPROVED','manifest_sha256':digest(root/'SHA256SUMS.txt'),
                  'manifest_entries':len(manifest.splitlines()),'source_changes':len(changes),
                  'missing_baseline_paths':missing,'hbc_sha256':digest(bundle),
                  'production_operations':False}))
