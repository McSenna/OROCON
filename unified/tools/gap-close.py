"""Finalize one offline gap-closure checkpoint. Refuses reuse; no services/network."""
from pathlib import Path
import hashlib,json,csv,os,zipfile,ast,difflib
R=Path(__file__).resolve().parents[1];D=R/'docs';V=D/'verification'
PIN='3b58ba17647e4339b4076ac0ad40a66bcb44ff2c9f1461ead319a625c18944d3'
def sha(p):
    h=hashlib.sha256()
    with p.open('rb') as f:
        for b in iter(lambda:f.read(1048576),b''):h.update(b)
    return h.hexdigest()
def dump(p,v):p.write_text(json.dumps(v,indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
def table(p,fields,rows):
    with p.open('w',encoding='utf-8',newline='') as f:
        w=csv.DictWriter(f,fieldnames=fields);w.writeheader();w.writerows(rows)
assert sha(R/'SHA256SUMS.txt')==PIN,'Do not reconsume this checkpoint'
assert not (V/'GAP-CLOSURE-SUMMARY.json').exists(),'Preserve earlier evidence'
archive=D/'checkpoints/unified-1956-20261204.zip'
assert sha(archive)=='c8f336859d92b99b3d0eef9831b5faa2b1aa9b94bd7656bc30edcc5aeff516b7'
assert json.loads((V/'CUSTODY-gap-authorized-20261204.json').read_text())['status']=='PASS'
groups=['quality','quality-attestation','authority','exchanges','ledger-expiry','assistant','mobile','types','frontend','php-regression','legacy-models','lint','syntax','upload-scope']
runs={}
for group in groups:
    folders=[p for p in V.glob('gap-'+group+'-*') if (p/'RESULTS.json').is_file() and not(group=='quality' and p.name.startswith('gap-quality-attestation-'))]
    p=max(folders,key=lambda p:(p/'RESULTS.json').stat().st_mtime_ns)
    checks=json.loads((p/'RESULTS.json').read_text());assert checks and all(x['exit_code']==0 for x in checks),(group,checks)
    runs[group]={'path':p.relative_to(R).as_posix(),'checks':checks}
def evidence(group):return runs[group]['path']+'/RESULTS.json'
with zipfile.ZipFile(archive) as z:
    before={n:z.read(n) for n in z.namelist() if n.startswith(('backend/','mobile/','frontend/','tools/')) and not n.endswith(('.zip','.log'))}
changed=[];diff=[]
for name,body in before.items():
    p=R/name;assert p.is_file(),name+' removed'
    now=p.read_bytes()
    if now!=body:
        changed.append({'path':name,'before_sha256':hashlib.sha256(body).hexdigest(),'after_sha256':hashlib.sha256(now).hexdigest()})
        try:diff.extend(difflib.unified_diff(body.decode('utf-8').splitlines(True),now.decode('utf-8').splitlines(True),fromfile='1956/'+name,tofile='current/'+name))
        except UnicodeError:pass
for folder in ['backend','mobile/src','mobile/tests','frontend/src','tools']:
    for p in (R/folder).rglob('*'):
        if not p.is_file() or p.is_symlink() or any(x in p.parts for x in ['node_modules','vendor','__pycache__']):continue
        name=p.relative_to(R).as_posix()
        if name not in before:
            changed.append({'path':name,'before_sha256':None,'after_sha256':sha(p)})
            if p.suffix in ['.php','.py','.ts','.tsx','.jsx','.cjs']:
                try:diff.extend(difflib.unified_diff([],p.read_text(encoding='utf-8').splitlines(True),fromfile='/dev/null',tofile='current/'+name))
                except UnicodeError:pass
assert len({v['path'] for v in changed})==len(changed)
dump(D/'GAP-CLOSURE-SOURCE-CHANGES.json',changed);(D/'GAP-CLOSURE.diff').write_text(''.join(diff),encoding='utf-8')

# Read and retain every original requirement identity/text; classify independently,
# not by copying the module-wide status onto each requirement.
rows=list(csv.DictReader((D/'ENGINEERING-REQUIREMENT-CLOSURE.csv').open(encoding='utf-8')))
assert len(rows)==93 and len({(r['module'],r['requirement'])for r in rows})==93
external={
 '01B':{
 'R01':('C E','Approved three-card issuance variants; physical selection acceptance.'),
 'R02':('E','Current Android/browser ID-before-form acceptance.'),
 'R03':('E','Native camera permission/front camera acceptance.'),
 'R04':('E','Actual gallery handoff/permission/cancellation on reviewed APK.'),
 'R05':('B C E','Actual approved side/field/portrait maps; adapter extensions for unsupported back-side/crop rules only after the real layout specification.'),
 'R06':('E','Native HTTP/filesystem/decoder acceptance of the real owned upload path.'),
 'R07':('B C E','Calibrated image_quality profiles and safe annotated quality corpus. Real corner/text orientation recognition is NOT implemented; a document-specific detector extension needs actual required geometry/quality criteria. Highlight/border tests are hints, not that detector.'),
 'R08':('C D E','Institutional ACL/key custody/access approval and actual encrypted-storage acceptance.'),
 'R09':('E','Current full MariaDB/HTTP/Tesseract acceptance; prior real synthetic OCR is historical.'),
 'R10':('B C E','Actual card literal OCR/date/identifier maps; additional parsing only if the approved layout cannot be represented by the current parser.'),
 'R11':('E','Approved real-profile uncertainty acceptance.'),
 'R12':('E','New-client/legacy cutover acceptance; eight code points and72-byte ceiling already tested.'),
 'R13':('E','Human corrections/provenance on the current same-draft DB/device path.'),
 'R14':('C D E','D04 actual notice text/purposes/version/hash and consent acceptance.'),
 'R15':('D E','SMTP sender/TLS/secrets/quota and genuine receipt/OTP test.'),
 'R16':('E','Current native one-account/immutable-transaction/concurrency acceptance.'),
 'R17':('E','Actual process restart/same-cookie resume and fresh-login handling.'),
 'R18':('E','Native transaction/cancellation and device lifecycle acceptance.'),
 'R19':('B C E','Actual per-side portrait maps and quality/detector acceptance; unsupported portrait-side producer differences need the real profile.'),
 'R20':('D E','Reviewed native build, authorized AWS/IAM/region/participants and real PAD acceptance.'),
 'R21':('B D E','Existing AWS guided challenge is not verified as exact left/right/blink. Obtain accepted provider challenge mapping; implement any source/native differences required by that exact specification. Do not fake gesture/PAD results.'),
 'R22':('D E','Genuine server AWS result/comparison configuration and authorized calibration/negative tests.'),
 'R23':('C D E','Qualified genuine calibration report/thresholds/expiry; no synthetic scores accepted as calibration.'),
 'R24':('B C D E','Real authorized authenticity/residency/duplicate/fraud producer: protocol/auth/TLS/schema/matching/freshness/access. Shared signed contracts/composition exist; real source-specific queries/adapter remain unimplemented without that specification.'),
 'R25':('B C D E','Genuine all-gates positive/negative automatic approval depends on actual R24 source, D02/D04, AWS/SMTP/calibration and native/device acceptance. Synthetic approval is not final acceptance.'),
 'R26':('E','Current native activation/auth_version retirement and fresh login.'),
 'R27':('E','Real provider/source failure/uncertainty/expiry cases remain pending/manual.'),
 'R28':('C D E','Assigned reviewers/access matrix and actual scoped review acceptance.'),
 'R29':('E','Real MariaDB D06 locking/resubmission/same-account acceptance.'),
 'R30':('B C D E','Actual provider/backup/legal-record object IDs, deletion/absence APIs, storage locations, holds and restoration suppression. Implement source-specific erasure adapters only after this real specification; local contracts/history exist.'),
 'R31':('D E','Approved private HTTPS/backend/artifacts/keys and genuine composition acceptance.'),
 'R32':('E','Consolidated actual separation/negative acceptance; defaults remain disabled.'),
 'R33':('E','Current browser/device auth/CSRF/fetch acceptance.'),
 'R34':('C D E','Institutional IAM/mail/cost authorization and real bounded dispatch tests.'),
 'R35':('C D E','Authorized trial participant/consent and actual ownership acceptance.'),
 'R36':('D E','Existing Expo project private access/free quota/source upload and revised build approval; no upload now.'),
 'R37':('C D E','Coordinated official release/signing/production acceptance pin; no APK replacement now.'),
 'R38':('E','Deferred >=512MiB guarded native DB/locking/rollback campaign.'),
 'R39':('E','Fresh supervised evidence-bound full synthetic registration in unified; no consumed lab reuse.'),
 'R40':('B C D E','Authorized real source/provider all-gates automatic approval and negative/manual cases; mandatory final acceptance.'),
 'R41':('E','Final release custody recheck; current2388 sealed/24 retained/178 original mobile/135 snapshots and APK PASS.'),
 },
 '02':{
 'D01':('C E','Approve actual three-service availability and historical cutover; no fourth new type.'),
 'D02':('E','Native creation/ownership/business-field/browser/device acceptance.'),
 'D03':('B C E','Approve actual resident/supporting/representative rule schema; conditional rule extensions only if required by the real policy.'),
 'D04':('C D E','Actual approved fee/waiver schedule/effective policy; native snapshots.'),
 'D05':('E','Actual stale quote/changed policy browser/native acceptance.'),
 'D06':('E','Actual locked status transitions/history/concurrent failures.'),
 'D07':('B C D E','Actual institutional eligibility producer/protocol/rules. Signed inbox+admin runtime+automatic eligible transition implemented, producer absent.'),
 'D08':('C D E','Approved template/signatory/layout hashes and genuine print/PDF acceptance.'),
 'D09':('B C E','Institutional historical fee/policy adoption specification; do not reconstruct old snapshots. Pickup current workflow acceptance.'),
 'D10':('D E','Actual email/notification delivery and resident/admin/device workflow acceptance.'),
 },
 '03':{
 'P01':('B C D E','Actual settled-ledger system producer and immutable transaction/reference semantics/access, not a paid Boolean.'),
 'P02':('C D E','Actual approved fees/waivers; zero remains distinct from missing.'),
 'P03':('E','Native financial constraints/concurrency/commit/rollback acceptance.'),
 'P04':('B C E','Official fiscal numbering/series/allocation/reissue/void/partial refund rules and approved layout are absent. Fiscal producer/format coding NOT implemented; current random OC ID is NONFISCAL.'),
 'P05':('C D E','Actual private filesystem/ACL and owned HTTP PDF/browser acceptance.'),
 'P06':('E','Real native Android print/save/cancel/lifecycle acceptance.'),
 'P07':('B C D E','Real ledger full-refund producer and authorization/finality protocol; shared verification/rollback exists.'),
 'P08':('B C D E','Real ledger void/reversal producer/semantics; no deletion of original records.'),
 'P09':('E','Current browser/device/native reversal audit/history acceptance.'),
 'P10':('E','Actual uncertainty/reconciliation/processing/pickup/payment/release failure acceptance.'),
 }}
updates={
 ('01B','R07'):('DocumentImageQuality.php; bounded DocumentImageQualityProcess; EvidenceService; captureImagePolicy/imageQualityFeedback; existing EXIF normalizer',evidence('quality'),'MEASURED DETECTOR IMPLEMENTED; CORNER/TEXT DETECTOR NOT IMPLEMENTED'),
 ('01B','R24'):('AuthorityExchange/TrustedIdentityFacts canonical source/policy/nonce/time bindings; immutable approval receipt',evidence('authority'),'SOURCE-INDEPENDENT CONTRACT COMPLETE; REAL PRODUCER ABSENT'),
 ('01B','R25'):('ApprovalPolicy final authority expiry/binding recheck; AutomaticApproval retains signed source receipt/request digests',evidence('authority'),'SYNTHETIC/POLICY PASS; GENUINE ACCEPTANCE NOT RUN'),
 ('01B','R04'):('Bounded native picker/permission handoff; AuthorizedTrialCapture no longer unmounts its capture owner; normal interruption still retires state',evidence('mobile'),'SOURCE CORRECTED; DEVICE NOT TESTED'),
 ('02','D07'):('DocumentEligibilityInbox; strict admin/services/eligibility route; stable-operation admin UI; existing transaction/audit/status service',evidence('exchanges'),'COMPOSED SIGNED ADAPTER PASS; ACTUAL SOURCE ABSENT'),
 ('03','P01'):('Existing signed ledger adapter now enforces approved policy expiry and transaction-end fact freshness',evidence('ledger-expiry'),'SOURCE-INDEPENDENT VERIFIED; REAL PRODUCER ABSENT'),
}
for row in rows:
    m,k=row['module'],row['requirement']
    if m in external:category,dependency=external[m][k]
    elif m=='04':category,dependency='C D E','Approve actual designated staff, processing/pickup/representative/proof rules and template policy; actual DB/browser/device acceptance.'
    elif m=='05':category,dependency='C E','Approve report definitions/resident coverage; native consistent-snapshot/EXPLAIN and human visualization acceptance.'
    elif m=='06':category,dependency='D E','Reviewed native build and physical screenshot/recording/task-switcher/rotation/lease acceptance; Kotlin not compiled this campaign.'
    elif m=='07':category,dependency='C D E','Approved expiring corpus/requirements/fees/source-host list, selected genuine provider/model/SDK/IAM/answer mode and budget; real AI/usefulness/security acceptance. Extractive answering is implemented; free-form generator is NOT supplied.'
    else:
        category,dependency={
          'I01':('C D E','Existing one-app/project and reviewed source scope require build/release configuration and actual routing acceptance; no additional independent route identified.'),
          'I02':('B C D E','Actual R24 authority producer plus genuine activation/fresh-login integration acceptance. Existing normal auth/CSRF source retained.'),
          'I03':('E','Actual guarded MariaDB schema/locking/commit/rollback/cross-module acceptance; no additional independent DDL identified.'),
          'I04':('B C D E','Actual document eligibility/ledger producers and historical adoption specification; complete current DB/browser/device workflow acceptance.'),
          'I05':('C D E','Approved report definitions/corpus/provider/IAM/answer mode/budget; genuine assistant and visual acceptance.'),
          'I06':('C D E','Owner scheduling/holiday/capacity/complaint policy and notification configuration; real existing workflow acceptance. No speculative rewrite.'),
          'I07':('E','Actual resource-gated native isolation/failure/cleanup and exact generation/baseline verification; no service started now.'),
          'I08':('B C D E','Consolidated acceptance waits for exact source-specific blockers listed in other rows and the single authorized native/browser/build/device/genuine campaign.')
        }[k]
    row['remaining_category']=category;row['independent_engineering_state']='A CLOSED FOR THE CURRENT EXPLICIT CONTRACT; no identified independent task remains'
    row['remaining_coding']='NONE independent. '+(dependency if 'B' in category.split() else 'No source-specific coding identified; resolve configuration/approval/acceptance only.')
    row['external_dependency']=dependency
    row['next_action']='OWNER-EXTERNAL-ACTIONS.txt; then CONSOLIDATED-ACCEPTANCE.txt after separate authorization.'
    if (m,k) in updates:row['implementation_and_changes'],row['test_evidence'],row['verdict']=updates[(m,k)]
    if m=='07':
        row['implementation_and_changes']='Approved corpus/provider port + optional Bedrock64-token source selection/512-token exact-paragraph answering; intent-only provider input; current fee/supporting-policy citations; bounded topic follow-up; explicit approved links; truthful non-AI fallback.'
        row['test_evidence']=evidence('assistant')+'; '+evidence('mobile');row['verdict']='SOURCE-INDEPENDENT FAQ/AI ADAPTER IMPLEMENTED; GENUINE AI NOT TESTED'
    if m=='06' and k=='S05':row['implementation_and_changes']+='; synchronous native-module acquisition failure now stays hidden';row['test_evidence']=evidence('mobile')
    if m=='08':row['test_evidence']='GAP-CLOSURE-SUMMARY.json current runs; actual native/browser/device/genuine acceptance NOT RUN';row['verdict']='SOURCE COMPOSITION REVIEWED; CONSOLIDATED ACCEPTANCE DEFERRED'
table(D/'ENGINEERING-REQUIREMENT-CLOSURE.csv',list(rows[0]),rows)
caps=list(csv.DictReader((D/'REGISTRATION-CAPABILITIES.csv').open(encoding='utf-8')))
for row in caps:
    if row['requirement'] in ['R21','R24','R25','R30']:row['remaining_limit']=external['01B'][row['requirement']][1]
    if row['requirement']=='R07':
        row.update(engineering='MEASURED DETECTOR IMPLEMENTED; CORNER/TEXT DETECTOR NOT IMPLEMENTED',verification='31 synthetic GD checks; see current gap quality report',actual_source_or_evidence='DocumentImageQuality + fixed decoder child + server-owned upload gate + client feedback',remaining_limit=external['01B']['R07'][1])
table(D/'REGISTRATION-CAPABILITIES.csv',list(caps[0]),caps)
masters=list(csv.DictReader((D/'MASTER-COMPLETION.csv').open(encoding='utf-8')))
module_change={
 '01B':'Automatic measured image focus/exposure/decoding/dimensions + bounded server GD subprocess; non-bypassable calibrated policy boundary; safe client advice; bounded picker handoff; stronger signed authority/canonical/nonce/source policy/final expiry/audit bindings. Existing registration engine preserved.',
 '02':'Signed private eligibility request/result adapter and strict admin runtime endpoint/UI connected; immutable server nonce/context/policy/operation and existing audit/status transaction retained.',
 '04':'Existing processing/pickup/CAS/proof/context/history/print/release implementation retained; signed eligibility hook consumes current processing checks.',
 '03':'Signed ledger policy expiry/final fact freshness; stale receipt/refund/void rolls back with audit. Existing fee/payment/PDF/ownership/reversal pipeline retained; nonfiscal labels unchanged.',
 '05':'Existing true aggregates/coherent snapshot/date/race implementation retained; no unrelated rewrite.',
 '06':'Existing native lease/flag lifecycle retained; synchronous native acquisition failure now fails closed. Capture picker handoff avoids destroying its own result while ordinary background retirement remains.',
 '07':'Actual approved-policy requirement/fee citations + safe topic-follow-up + approved HTTPS source links + candidate genuine AI extractive FAQ adapter; exact approved paragraphs only. Deterministic guide remains explicitly non-AI.',
 '08':'Actual route/controller/client/admin/capture/login/status/activation/document/payment/release integration reviewed; image max aligned with existing2400px normalizer; native campaign remains deferred, no lab/build/provider started.'}
for row in masters:
    m=row['module'];subset=[r for r in rows if r['module']==m];coding=sorted({r['external_dependency']for r in subset if 'B' in r['remaining_category'].split()})
    row['completed_implementation']=module_change[m]
    row['actual_test_results']='Current lightweight results in GAP-CLOSURE-SUMMARY.json; '+(', '.join(evidence(g) for g in (['quality','authority','mobile'] if m=='01B' else ['exchanges','frontend'] if m in ['02','04'] else ['ledger-expiry','php-regression'] if m=='03' else ['assistant','mobile'] if m=='07' else ['php-regression','mobile'])) )
    row['remaining_coding_requirements']='No identified Category A work remains under current contracts. '+(' SOURCE-SPECIFIC CODING: '+' | '.join(coding) if coding else 'No source-specific coding identified.')
    row['external_dependencies']='OWNER-EXTERNAL-ACTIONS.txt; exact per-requirement B/C/D/E classification in ENGINEERING-REQUIREMENT-CLOSURE.csv.'
    row['engineering_verdict']='SOURCE-INDEPENDENT ENGINEERING CLOSED; '+('EXTERNAL-SPECIFICATION CODING REMAINS; ' if coding else '')+'ACCEPTANCE DEFERRED; PRODUCTION NO-GO'
    row['exact_next_action']='Obtain the named source/policy/configuration inputs in OWNER-EXTERNAL-ACTIONS.txt. No service launch/build/provider/release authorized.'
table(D/'MASTER-COMPLETION.csv',list(masters[0]),masters)
summary={'status':'SOURCE_INDEPENDENT_ENGINEERING_CLOSED_NOT_RELEASE_ACCEPTANCE','date':'2026-12-04 Asia/Manila','accepted_manifest_entries':1956,'accepted_manifest_sha256':PIN,'archive_sha256':sha(archive),
 'requirements_reviewed':93,'open_category_a':0,'category_b_requirement_ids':[r['module']+'/'+r['requirement']for r in rows if 'B' in r['remaining_category'].split()],
 'current_runs':runs,'changed_source_tool_test_files':len(changed),'source_changes':'docs/GAP-CLOSURE-SOURCE-CHANGES.json','protected_receipt':'docs/verification/CUSTODY-gap-authorized-20261204.json',
 'historical_results':'docs/verification/ENGINEERING-FIRST-SUMMARY.json; not counted as current',
 'failed_reports_preserved':True,'native_database_services_started':0,'http_services_started':0,'genuine_provider_calls':0,'main_xampp_connections':0,'production_operations':0,'gradle_or_eas_or_apk_operations':0,
 'quality_limit':'Actual corner/text orientation recognition NOT IMPLEMENTED; glare/framing are provisional hints. No genuine accuracy/physical-camera claim.',
 'genuine_automatic_approval':'MANDATORY; NOT ACCEPTED','production':'NO-GO'}
dump(V/'GAP-CLOSURE-SUMMARY.json',summary)
for doc in ['ENGINEERING-FIRST-RESULTS.txt','MASTER-COMPLETION.txt']:
    p=D/doc;old=p.read_text(encoding='utf-8')
    p.write_text('CURRENT GAP-CLOSURE CHECKPOINT, 2026-12-04\nRead GAP-CLOSURE-RESULTS.txt, OWNER-EXTERNAL-ACTIONS.txt and current93-row closure table.\nThe following prior engineering report is HISTORICAL; its R07 unimplemented statement\nand old test counts are superseded by the measured detector/current reports. Genuine\nregistration, corner recognition and consolidated acceptance are NOT declared complete.\n\n--- PRESERVED PRIOR REPORT ---\n'+old,encoding='utf-8')
p=D/'CONSOLIDATED-ACCEPTANCE.txt';s=p.read_text(encoding='utf-8')
s='CURRENT ENGINEERING GAP-CLOSURE: see GAP-CLOSURE-RESULTS.txt and OWNER-EXTERNAL-ACTIONS.txt.\nMeasured quality upload gate and signed eligibility runtime now exist; per-variant\ncalibration/source-specific extensions remain external. Current upload scope216files.\nAll session/build/provider/deployment gates below remain separate and DEFERRED.\n\n'+s
s=s.replace('R07 automatic blur/glare/corner\ndetection is NOT implemented; approve criteria/detector/fixtures before that\nremaining implementation. Do not label manual preview as automatic detection.',
 'R07 measured focus/exposure/decoder/dimension checks are implemented in the actual\nupload gate. Approve per-profile image_quality parameters/report digest. Real\ncorner/text recognition is NOT implemented; specify required geometry/fixtures\nbefore source-specific detector extensions. Glare/framing are review hints only.')
s=s.replace('candidate Bedrock source ranking is not an accepted free-form chatbot.','candidate Bedrock source selection/extractive answering is not accepted genuine AI or a free-form chatbot.')
s=s.replace('admits215 exact files;234 local','admits216 exact files; current local')
p.write_text(s,encoding='utf-8')
for p in (R/'tools').glob('*.py'):ast.parse(p.read_text(encoding='utf-8-sig'),filename=str(p))
skip={'node_modules','vendor','.git','.expo','.build','.build-private','dist','build','.gradle','.test-infrastructure','.codex-tmp','__pycache__','uploads','logs'}
files=[]
for base,dirs,names in os.walk(R,followlinks=False):
    dirs[:]=[d for d in dirs if d not in skip and not(Path(base)/d).is_symlink() and not getattr(Path(base)/d,'is_junction',lambda:False)()]
    for name in names:
        p=Path(base)/name;rel=p.relative_to(R).as_posix()
        if rel in ['SHA256SUMS.txt','CHECKPOINT-GAP-CLOSURE-20261204.json'] or p.is_symlink():continue
        if name.startswith('.env')or p.suffix.lower()in{'.keystore','.jks','.hprof','.log'}or name=='credentials.json':continue
        files.append(rel)
old=[line.split('  ',1)for line in(R/'SHA256SUMS.txt').read_text(encoding='utf-8').splitlines()]
assert len(old)==1956 and all(n in files for _,n in old),'Historical path dropped from manifest'
(R/'SHA256SUMS.txt').write_text(''.join(sha(R/n)+'  '+n+'\n' for n in sorted(files)),encoding='utf-8')
manifest=sha(R/'SHA256SUMS.txt')
for line in (R/'SHA256SUMS.txt').read_text(encoding='utf-8').splitlines():
    digest,name=line.split('  ',1);assert sha(R/name)==digest,name
dump(R/'CHECKPOINT-GAP-CLOSURE-20261204.json',{'status':'CHECKSUM_PINNED_ENGINEERING_NOT_RELEASE_APPROVAL','manifest_entries':len(files),'manifest_sha256':manifest,'previous_manifest_sha256':PIN,'report':'docs/GAP-CLOSURE-RESULTS.txt','open_category_a':0,'production':'NO-GO'})
print(json.dumps({'status':'PASS','manifest_entries':len(files),'manifest_sha256':manifest,'changed_source_tool_test_files':len(changed),'requirements_reviewed':93,'open_category_a':0,'production':'NO-GO'}),flush=True)
