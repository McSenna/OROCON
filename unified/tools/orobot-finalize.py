"""Reconcile Feature10 evidence and seal the existing unified candidate only."""
from pathlib import Path
import csv,difflib,hashlib,json,re,zipfile
r=Path(__file__).resolve().parents[1];d=r/'docs';out=d/'verification/orobot-20261205-r1'
def sha(p):
 h=hashlib.sha256()
 with p.open('rb')as f:
  for b in iter(lambda:f.read(1048576),b''):h.update(b)
 return h.hexdigest()
pin='54fdf5f6969588f4b89d5ea2fb9e9e9fc41ce2b6c56ec63f7315edf2178a1e02'
assert sha(r/'SHA256SUMS.txt')==pin
assert not(d/'OROBOT-SOURCE.json').exists(),'PRESERVE_EXISTING_FINALIZATION'
for name in ['backend-r2.json','mobile-r2.json','focused-r1.json']:
 results=json.loads((out/name).read_text(encoding='utf-8'));assert results and all(x['exit_code']==0 for x in results),name
 for result in results:
  text=(out/result['output']).read_text(encoding='utf-8');assert not re.search(r'Fatal error:|Warning: Undefined|PHP Startup:|Uncaught',text),result['output']
for name in ['CUSTODY.json','UPLOAD-SCOPE.json']:assert json.loads((out/name).read_text(encoding='utf-8'))['status']=='PASS'
inventory=json.loads((d/'MOBILE-UPLOAD-SCOPE.json').read_text(encoding='utf-8'))
for f in inventory['inventory']:assert sha(r/'mobile'/f['path'])==f['sha256'],f['path']
def read(name):
 with(d/name).open(encoding='utf-8-sig',newline='')as f:
  reader=csv.DictReader(f);return reader.fieldnames,list(reader)
def write(name,fields,rows):
 with(d/name).open('w',encoding='utf-8',newline='')as f:
  w=csv.DictWriter(f,fieldnames=fields);w.writeheader();w.writerows(rows)
evidence='Feature10 current: verification/orobot-20261205-r1;94 pure focused PHP checks;6 related PHP suites (overlapping inherited checks, not summed);5 syntax;41 selected mounted/mobile tests;471 full mobile tests;TS/lint PASS;226 exact local upload leaves/installed SDK54 baseline verified. No genuine provider/native HTTP/Android acceptance.'
fields,rows=read('MASTER-COMPLETION.csv')
for row in rows:
 if row['module']!='08':continue
 row['completed_implementation']+=' CURRENT ORIGINAL FEATURE10: OroBot custom optimized art, authenticated Home-only floating entry/chat, reduced-motion native animations/blink; explicit guide versus genuine Converse generation; public semantic topic/intent/language only, fresh backend fee/policy/schedule facts, existing pinned approved corpus/quota, safe fixed navigation, no transaction tools; private ephemeral conversation.'
 row['actual_test_results']+=' '+evidence
 row['external_dependencies']+=' Feature10: approved public corpus/current office information, exact model/region/retention terms/IAM/current price/call budget/expiry; genuine usefulness/security acceptance. No provider or budget approved here.'
 row['deferred_acceptance']+=' Feature10 real authenticated HTTP/rate storage/CSRF, actual provider multilingual/grounding/error/quota tests and physical Android visual/keyboard/navigation/animation/lifecycle remain NOT TESTED.'
 row['engineering_verdict']='FEATURE10/11 LOCAL IMPLEMENTATION PASS; CONFIGURATION/GENUINE ACCEPTANCE OPEN; PRODUCTION NO-GO'
 row['exact_next_action']='Resolve existing operational inputs plus OROBOT-PROVIDER-AND-ACCEPTANCE.txt; include new scenarios in the separately authorized consolidated campaign. No native/build/provider/release now.'
write('MASTER-COMPLETION.csv',fields,rows)
fields,rows=read('ENGINEERING-REQUIREMENT-CLOSURE.csv');original=[(v['module'],v['requirement'],v['original_requirement'])for v in rows];assert len(rows)==93
for row in rows:
 if(row['module'],row['requirement'])!=('08','I05'):continue
 row['implementation_and_changes']+=' Feature10 OroBot mobile branded chat/Home floating button; local motion/blink/states; existing authenticated service route/strict JSON plus fail-closed actor rate gate; genuine bounded Converse generation and current authoritative public workflow/fee/policy/schedule facts; original approved-source validator/private quota reused; no raw questions/history/PII to AI and no model transaction tools.'
 row['test_evidence']=evidence
 row['remaining_coding']='No additional independent Feature10 change identified after current checks. Real provider behavior may reveal model-specific corrections; not accepted until tested. Other feature/source-dependent work is retained.'
 row['external_dependency']='Owner/institution-approved public current corpus/contact data and data-transfer/retention terms; exact Bedrock model/region/IAM/SDK/private quota/expiry/budget and current pricing. Actual configuration absent; no costs incurred.'
 row['deferred_acceptance']='Native MariaDB/admitted HTTP and real rate-limit storage/CSRF/session; genuine provider English/Filipino/mixed grounding/adversarial trials; physical Android UI, assets, motion, reduced-motion, keyboard, routing and lifecycle; consolidated official build/release.'
 row['verdict']='OROBOT LOCAL IMPLEMENTATION/OFFLINE PASS; GENUINE AI AND ANDROID ACCEPTANCE NOT COMPLETE'
 row['next_action']='Review OROBOT-PROVIDER-AND-ACCEPTANCE.txt and approve actual provider/public source inputs before separately authorized consolidated execution.'
 row['runtime_connection']='Existing /services/assistant -> UnifiedServicesController -> ServiceAssistantRuntime.chat/Converse -> current DocumentFinance/DocumentServicePolicy/today AppointmentWorkflow public settings; existing ServiceAssistant screen route now OroBot. Dashboard-only floating button; existing service card.'
 row['operational_state']='SOURCE WIRED AND MOCK/OFFLINE VERIFIED; NO OPERATIONAL GENUINE AI CLAIM'
 row['mock_dependency']='Model transport and React Native primitives mocked; pure/SQLite tests do not accept actual provider or device behavior. Legacy related suites overlap.'
 row['disabled_state']='Provider default denied; isolated-development cannot dispatch. No production admission, service launch, build, source upload or APK change.'
 row['exact_completion_status']='FEATURE10 IMPLEMENTED LOCALLY; PROVIDER CONFIGURATION / CONSOLIDATED ACCEPTANCE REQUIRED'
 row['configuration_requirements']='OROBOT-PROVIDER-AND-ACCEPTANCE.txt exact existing runtime policy/corpus/SDK/IAM/quota/switch fields; approved actual current model-region rate and trial budget.'
 row['institutional_dependencies']='Authorized official guidance/contact/policy publication and data-transfer/retention approval. No institutional decision invented.'
 row['remaining_classification']='External provider/content configuration and deferred genuine acceptance'
 row['owner_scope_clarification']='2026-12-05 explicit original Feature10: OroBot genuine grounded conversation, custom mascot, English/Filipino/mixed, current automatic document/appointment and physical-payment guidance; no new application or paid call authorized.'
assert original==[(v['module'],v['requirement'],v['original_requirement'])for v in rows];write('ENGINEERING-REQUIREMENT-CLOSURE.csv',fields,rows)
prefix='''CURRENT ORIGINAL FEATURE10 OROBOT -- 2026-12-05
Read OROBOT-RESULTS.txt, OROBOT-ACCEPTANCE.csv and OROBOT-PROVIDER-AND-ACCEPTANCE.txt.
Custom mascot/mobile chat and real Converse-generation adapter are implemented;
offline tests pass. Current runtime defaults to a clearly labeled non-AI guide.
Genuine provider configuration/approval, native HTTP/rate storage and physical
Android acceptance are NOT TESTED. No genuine AI or production acceptance claimed.
Other original13 features/93 requirements and external dependencies are retained.
One candidate, existing Expo project and coordinated official application remain.

'''
p=d/'MASTER-COMPLETION.txt';body=p.read_text(encoding='utf-8');assert not body.startswith('CURRENT ORIGINAL FEATURE10');p.write_text(prefix+body,encoding='utf-8')
p=d/'CONSOLIDATED-ACCEPTANCE.txt';body=p.read_text(encoding='utf-8');p.write_text('''CURRENT FEATURE10 OROBOT ADDENDUM -- 2026-12-05
Use OROBOT-ACCEPTANCE.csv and OROBOT-PROVIDER-AND-ACCEPTANCE.txt with the EXISTING
consolidated gates. This addendum does not authorize a lab, provider, upload,
build or deployment. Verify genuine provider-used positive answers separately
from honest guide fallback. Test native rate storage/auth/CSRF, multilingual
grounding and actual Android assets/keyboard/reduced motion/routes/lifecycle.
Keep source contact/policies current; no model can mutate resident/service records.
No chat text, resident profiles, ID evidence or biometric data may reach the model.

'''+body,encoding='utf-8')
allowed=set('''backend/services/ServiceAssistant.php
backend/services/ServiceAssistantRuntime.php
backend/controllers/UnifiedServicesController.php
mobile/.easignore
mobile/src/navigation/AppNavigator.tsx
mobile/src/screens/ServicesScreen.tsx
mobile/src/screens/UnifiedServiceScreens.tsx
mobile/tests/assistantConversation.test.cjs
mobile/tests/paymentScreen.test.cjs
mobile/tests/registrationIntakeCaptureScreens.test.cjs
mobile/tests/residentNotifications.test.cjs
docs/MOBILE-UPLOAD-SCOPE.json
docs/MASTER-COMPLETION.csv
docs/ENGINEERING-REQUIREMENT-CLOSURE.csv
docs/MASTER-COMPLETION.txt
docs/CONSOLIDATED-ACCEPTANCE.txt'''.splitlines())
new={'backend/services/OroBotConversation.php','backend/tests/OroBotConversationTest.php','mobile/tests/orobot.test.cjs','mobile/tests/helpers/orobotHarness.cjs','docs/OROBOT-RESULTS.txt','docs/OROBOT-ACCEPTANCE.csv','docs/OROBOT-PROVIDER-AND-ACCEPTANCE.txt','docs/checkpoints/orobot-before-20261205.zip'}
for base in ['mobile/src/features/orobot','mobile/assets/orobot']:
 new.update(p.relative_to(r).as_posix()for p in(r/base).rglob('*')if p.is_file())
new.update(p.relative_to(r).as_posix()for p in(r/'tools').glob('orobot-*')if p.is_file())
with zipfile.ZipFile(d/'checkpoints/orobot-before-20261205.zip')as z:
 manifest=z.read('SHA256SUMS.txt');assert hashlib.sha256(manifest).hexdigest()==pin
 entries={p:digest for digest,p in(line.split('  ',1)for line in manifest.decode('utf-8').splitlines())};assert len(entries)==2936
 changed=[p for p,digest in entries.items()if sha(r/p)!=digest];assert set(changed)<=allowed,repr(set(changed)-allowed)
 changes=[];diff=[]
 for p in sorted(set(changed)|new):
  changes.append({'path':p,'kind':'modified'if p in entries else'created','before_sha256':entries.get(p),'after_sha256':sha(r/p)})
  if p.endswith(('.php','.py','.tsx','.ts','.cjs','.json','.txt','.csv')):
   old=z.read(p).decode('utf-8-sig')if p in entries and p in z.namelist()else''
   diff.extend(difflib.unified_diff(old.splitlines(True),(r/p).read_text(encoding='utf-8-sig').splitlines(True),fromfile='before/'+p,tofile='after/'+p))
 (d/'OROBOT-SOURCE.json').open('x',encoding='utf-8').write(json.dumps(changes,indent=2)+'\n')
 (d/'OROBOT-SOURCE.diff').open('x',encoding='utf-8').write(''.join(diff))
 names=set(entries)|new|{'docs/OROBOT-SOURCE.json','docs/OROBOT-SOURCE.diff'}
 names.update(p.relative_to(r).as_posix()for p in out.rglob('*')if p.is_file())
 (r/'SHA256SUMS.txt').write_text(''.join(sha(r/p)+'  '+p+'\n'for p in sorted(names)),encoding='utf-8')
 for line in(r/'SHA256SUMS.txt').read_text(encoding='utf-8').splitlines():
  digest,p=line.split('  ',1);assert sha(r/p)==digest,p
 print(json.dumps({'status':'PASS','baseline_entries':2936,'existing_modified':len(changed),'existing_unchanged':2936-len(changed),'unexpected_changes':0,'original_requirement_rows_preserved':93,'manifest_entries':len(names),'manifest_sha256':sha(r/'SHA256SUMS.txt'),'production':'NO-GO'}))
