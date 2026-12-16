"""Final changed-source checks, database/provider-free; exclusive persistent logs."""
from pathlib import Path
import hashlib,json,os,subprocess,sys,time,ast
r=Path(__file__).resolve().parents[1];out=r/'docs/verification'/('definitive-final-'+time.strftime('%Y%m%d-%H%M%S')+'-'+os.urandom(3).hex());out.mkdir()
results=[];php='C:/xampp/php/php.exe';node='C:/Program Files/nodejs/node.exe'
args=[php,'-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=mbstring','-d','extension=openssl','-d','extension=fileinfo','-d','extension=gd']
def run(name,cmd,cwd=r):
 with(out/(name+'.txt')).open('xb')as f:
  try:code=subprocess.run(list(map(str,cmd)),cwd=cwd,stdout=f,stderr=subprocess.STDOUT,timeout=240).returncode
  except subprocess.TimeoutExpired:code='TIMEOUT'
 results.append({'name':name,'exit_code':code,'status':'PASS'if code==0 else'FAIL','output':name+'.txt'})
 (out/'RESULTS.json').write_text(json.dumps(results,indent=2)+'\n');print(json.dumps(results[-1]),flush=True)
for name in ['RegistrationDefinitiveTest','RegistrationIntakePersistenceDataTest','RegistrationIntakeEvidenceBoundaryTest','RegistrationIntakeETest','encrypted-image-storage']:
 run(name,args+[r/'backend/tests'/(name+'.php')])
run('native-harness-guards',[sys.executable,r/'tools/registration-harness-tests.py'])
run('retention-check-only',args+[r/'tools/registration-retention.php','--check-only'])
run('mobile-recovery-and-release',[node,'--test','--test-concurrency=1','tests/registrationCompletionRecovery.test.cjs','tests/releaseBuildConfig.test.cjs'],r/'mobile')
run('mobile-completion-lint',[node,r/'mobile/node_modules/eslint/bin/eslint.js','src/config/registrationRelease.ts','src/features/module01aIntegration','tests/registrationCompletionRecovery.test.cjs','tests/releaseBuildConfig.test.cjs'],r/'mobile')
baseline=json.loads((r/'docs/SOURCE-BASELINE.json').read_text());checked=[];bad=[]
for base in ['backend','tools']:
 for p in (r/base).rglob('*.php'):
  if any(part in {'vendor','node_modules','.codex-tmp'}for part in p.relative_to(r).parts):continue
  name=p.relative_to(r).as_posix()
  if baseline.get(name)==hashlib.sha256(p.read_bytes()).hexdigest():continue
  v=subprocess.run([php,'-n','-l',str(p)],capture_output=True,text=True,timeout=20);checked.append(name)
  if v.returncode:bad.append({'path':name,'output':v.stdout+v.stderr})
(out/'SYNTAX.json').write_text(json.dumps({'files':len(checked),'paths':checked,'failures':bad},indent=2)+'\n')
print(json.dumps({'report':str(out.relative_to(r)),'syntax_files':len(checked),'syntax_failures':len(bad),'services_started':False}))
raise SystemExit(1 if bad or any(v['exit_code']!=0 for v in results)else 0)
