"""Pin actual final logs/source. No release approval, DB startup, upload or provider."""
from pathlib import Path
import ast,csv,difflib,hashlib,json,os,re,subprocess,sys,zipfile
r=Path(__file__).resolve().parents[1];d=r/'docs';v=d/'verification'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
def dump(p,value):p.write_text(json.dumps(value,indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
archive=d/'checkpoints/unified-1526-20261203.zip'
assert sha(archive)=='f89ef093bd653d2e0764fc779e9641d24467664b0228f06019d2d59a4bef013e'
assert sha(r/'SHA256SUMS.txt')=='48dc87aeb63c8a3437f5995cdc3c9ad958ad9ff1a726696c2244664693481c3f','Do not reconsume a checkpoint seal.'
for p in (r/'tools').glob('*.py'):ast.parse(p.read_text(encoding='utf-8'))
history=[]
for p in sorted(v.glob('RUN-*.json')):history.extend([{**x,'journal':p.name}for x in json.loads(p.read_text())])
latest={}
for item in history:
 rank=int(re.search(r'-r(\d+)\.txt$',item['output'])[1])
 if item['name']not in latest or latest[item['name']][0]<rank:latest[item['name']]=(rank,item)
names=['registration-mobile-full-tests','registration-mobile-typescript','registration-mobile-lint','registration-admin-tests','registration-admin-lint','android-metro-hermes-export','frontend-unified-build',
 'php-final-DocumentCreateLockingTest','php-final-finance-transaction-guards','php-final-identity-encryption','php-final-analytics-assistant','php-final-activation-guard','php-encrypted-image-storage']
selected=[]
for name in names:
 item=latest[name][1];assert item['exit_code']==0,item;selected.append({**item,'sha256':sha(v/item['output'])})
mobile=(v/latest[names[0]][1]['output']).read_text(encoding='utf-8');assert '# tests 437'in mobile and '# pass 437'in mobile and '# fail 0'in mobile
assert 'Tests  10 passed'in(v/latest['registration-admin-tests'][1]['output']).read_text(encoding='utf-8')
focused=sorted((v/'registration-completion').glob('run-*'))[-1];f=json.loads((focused/'RESULTS.json').read_text());assert all(x['exit_code']==0 for x in f)
reg=sorted(v.glob('registration-regressions-*'))[-1];regdata=json.loads((reg/'RESULTS.json').read_text());assert not regdata['syntax_failures']and all(x['exit_code']==0 for x in regdata['results'])
final=sorted(v.glob('definitive-final-*'))[-1];finaldata=json.loads((final/'RESULTS.json').read_text());syntax=json.loads((final/'SYNTAX.json').read_text());assert not syntax['failures']and all(x['exit_code']==0 for x in finaldata)
custody=json.loads((v/'CUSTODY-current.json').read_text());assert custody['status']=='PASS'and custody['tracked_git_status_unchanged']
assert sha(r/'mobile/package-lock.json')=='3a3a5800492c12fd13926b99e6575c77e1b63ca321ce66299e030b04f4aad15c'
scope_log=v/'DEFINITIVE-UPLOAD-SCOPE-CHECK.txt';assert not scope_log.exists()
with scope_log.open('xb')as log:
 for command in [[sys.executable,r/'tools/prepare-build-scope.py'],['C:/Program Files/nodejs/node.exe',r/'tools/check-upload.cjs']]:
  subprocess.run(list(map(str,command)),cwd=r,stdout=log,stderr=subprocess.STDOUT,timeout=180,check=True)
scope=json.loads((d/'MOBILE-UPLOAD-SCOPE.json').read_text());capture=v/'REGISTRATION-DEFINITIVE-EXPORT-SOURCE.json'
with capture.open('x',encoding='utf-8')as stream:json.dump(scope,stream,indent=2)
def counts(folder,items):
 result={}
 for x in items:
  name=x['name'];p=folder/x.get('output',x.get('log',''))
  if name.startswith('syntax-')or not p.is_file():continue
  text=p.read_text(encoding='utf-8')
  if text.lstrip().startswith('{'):
   try:body=json.loads(text);result[name]={'checks':body.get('checks',body.get('passed')),'status':body.get('status','PASS'if not body.get('failures')else'FAIL')}
   except json.JSONDecodeError:result[name]={'exit_code':x['exit_code']}
  else:
   match=re.search(r'(\d+) (?:A1|A2).*checks; 0 failures',text);result[name]={'checks':int(match[1])if match else None,'exit_code':x['exit_code']}
 return result
summary={'engineering':'ENGINEERING PARTIAL','acceptance':'PARTIAL -- ENGINEERING REMAINING','production':'NO-GO','independent_review':'NOT PERFORMED',
 'full_mobile':{'tests':437,'passed':437,'failed':0},'admin':{'tests':10,'passed':10,'failed':0},'selected_runs':selected,
 'focused_php':{'report':focused.relative_to(r).as_posix(),'all_exit_zero':True,'suites':counts(focused,f)},
 'prior_contract_regressions':{'report':reg.relative_to(r).as_posix(),'suites':counts(reg,regdata['results'])},
 'definitive_changed_source':{'report':final.relative_to(r).as_posix(),'all_exit_zero':True,'suites':counts(final,finaldata),'changed_php_syntax_files':syntax['files'],'syntax_failures':[]},
 'native_database_and_http':'NOT TESTED; guarded campaign prepared; check-only result below is NOT native acceptance',
 'genuine_automatic_approval':'NOT TESTED','synthetic_automatic_approval':'Historical native intermediate PASS preserved; current policy PASS; current unified native campaign NOT TESTED',
 'production_automatic_approval':'DISABLED; no populated official configuration or process/release acceptance gate',
 'retention':'Actual synthetic encrypted file absence/idempotence and pure schedule tests PASS; native worker/trigger NOT TESTED; provider/backup/legal-record scope requires D04 and adapters',
 'official_signing_and_native_apk':'NOT TESTED; no Gradle/cloud build, credential export or key generation',
 'native_assembly_resource_minimum_mib':3072,'native_db_resource_minimum_mib':512,
 'scope':{'files':scope['files'],'bytes':scope['bytes'],'inventory_sha256':sha(capture),'scope_check':scope_log.name,'uploaded':False,'archive_generated':False},
 'custody':custody,'custody_sha256':sha(v/'CUSTODY-current.json'),
 'retained_failures':[x for x in history if x['status']!='PASS'],
 'failure_explanations':['Inert PDO fixtures lacked the new mutex protocol; default-disabled boundary was moved before lock acquisition.',
 'Uncertain rollback cleanup initially masked safe reconciliation; connection poison and primary safe error preservation corrected.',
 'Release configuration failed with missing process in bare test VM; absent runtime now denies safely.',
 'Old one-profile build assertion updated to check separate fail-closed consolidated release; positive fixture now supplies EAS_BUILD_PROFILE.',
 'Date-sensitive analytics fixture asserted receipts from current DB clock in a fixed December2 cohort; test-only cohort selection corrected, no analytics business code change.',
 'Initial pure release test fixture used a different DB-binding key order; fixed canonical fixture ordering.',
 'Protected read initially blocked; read-only escalated verification subsequently PASS.'],
 'external_blockers':['Actual authority-source producer specification/authorization/rules and implementation','Approved D02 variant/profile references and acceptance',
 'D04 notices/purposes/retention/legal hold/provider/backup/restore scope and corresponding concrete adapters','Current native SQL/HTTP campaign on sufficient resources',
 'Approved AWS/IAM/SMTP/HTTPS participant configuration and measured calibration','Authenticated existing-project build distribution/auth/free allowance/signing/native compile/device tests',
 'Genuine end-to-end automatic approval/fresh login and independent security/release approval'],
 'services_started':False,'database_connections':0,'production_operations':False,'provider_external_calls':0,'smtp_external_calls':0,'real_identities_processed':False,'modules_02_08_development':False}
dump(v/'REGISTRATION-SUMMARY.json',summary)
skip={'node_modules','vendor','.git','.expo','.build','.build-private','dist','build','.gradle','.test-infrastructure','.codex-tmp','__pycache__','uploads','logs'}
def files():
 for directory,dirs,names in os.walk(r,followlinks=False):
  dirs[:]=sorted(n for n in dirs if n not in skip and not os.path.islink(Path(directory)/n)and not os.path.isjunction(Path(directory)/n))
  for name in sorted(names):
   p=Path(directory)/name
   if name=='SHA256SUMS.txt'or name.startswith('.env')or name.lower()in{'credentials.json','local.properties','debug.keystore'}:continue
   if p.suffix.lower()in{'.jks','.keystore','.pem','.key','.p12','.pyc','.log'}or p.is_symlink():continue
   yield p
changes=[];patch=[]
with zipfile.ZipFile(archive)as z:
 old={name:pin for pin,name in(line.split('  ',1)for line in z.read('SHA256SUMS.txt').decode().splitlines())};current={p.relative_to(r).as_posix():p for p in files()}
 for name in sorted(set(old)|set(current)):
  if name.startswith('docs/'):continue
  p=current.get(name);new=sha(p)if p else None
  if new==old.get(name):continue
  changes.append({'path':name,'change':'deleted'if p is None else'modified'if name in old else'added','before_sha256':old.get(name),'sha256':new})
  before=z.read(name)if name in old else b'';after=p.read_bytes()if p else b''
  if max(len(before),len(after))<1048576:
   try:patch.extend(difflib.unified_diff(before.decode('utf-8').splitlines(True),after.decode('utf-8').splitlines(True),fromfile='a/'+name,tofile='b/'+name))
   except UnicodeError:pass
 missing=set(old)-set(current);assert not missing,missing
dump(d/'REGISTRATION-SOURCE-CHANGES.json',{'baseline':'archived1526checkpoint','changes':changes,'missing_previous_paths':[]})
(d/'REGISTRATION.diff').write_text(''.join(patch),encoding='utf-8')
def seal():
 body=''.join(sha(p)+'  '+p.relative_to(r).as_posix()+'\n'for p in sorted(files()));(r/'SHA256SUMS.txt').write_text(body,encoding='utf-8',newline='\n')
 for line in body.splitlines():pin,name=line.split('  ',1);assert sha(r/name)==pin,name
 return len(body.splitlines())
seal()
# Read-only resource/static observation only. Starts no service and consumes no
# native test launch. Persist output, then include it in the final manifest.
p=subprocess.run([sys.executable,str(r/'tools/registration-native-lab.py'),'--check-only'],cwd=r,capture_output=True,text=True,timeout=180)
observation={'actual_exit_code':p.returncode,'stdout':p.stdout,'stderr':p.stderr,'execution_mode':'--check-only','services_started':False}
try:observation['result']=json.loads(p.stdout)
except json.JSONDecodeError:observation['status']='STOP_STATIC_CHECK_UNCONFIRMED'
dump(v/'REGISTRATION-NATIVE-PREFLIGHT.json',observation);summary['native_check_only']=observation;dump(v/'REGISTRATION-SUMMARY.json',summary)
entries=seal()
print(json.dumps({'status':'CHECKSUM_PINNED_NOT_RELEASE_APPROVAL','manifest_entries':entries,'manifest_sha256':sha(r/'SHA256SUMS.txt'),'source_changes':len(changes),'mobile_passed':437,'admin_passed':10,'changed_php_syntax_files':syntax['files'],'native_check_only':observation,'production_operations':False}))
