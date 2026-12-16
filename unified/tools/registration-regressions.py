"""Focused database-free prior contracts and complete changed-PHP syntax."""
from pathlib import Path
import hashlib,json,os,subprocess,time
root=Path(__file__).resolve().parents[1]
out=root/'docs/verification'/('registration-regressions-'+time.strftime('%Y%m%d-%H%M%S')+'-'+os.urandom(3).hex());out.mkdir()
php='C:/xampp/php/php.exe';results=[]
args=[php,'-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=mbstring','-d','extension=fileinfo','-d','extension=openssl']
for case in ['RegistrationIntakePersistenceDataTest','RegistrationIntakeEvidenceBoundaryTest','RegistrationIntakeCParserTest','RegistrationIntakeCEngineContractTest','approval/PolicyTest','approval/registration-adapters']:
    extra=['-d','disable_functions=proc_open']if case=='RegistrationIntakeCEngineContractTest'else[]
    log=out/(case.replace('/','-')+'.txt')
    with log.open('xb')as f:
        try:code=subprocess.run(args+extra+[str(root/'backend/tests'/(case+'.php'))],cwd=root,stdout=f,stderr=subprocess.STDOUT,timeout=180).returncode
        except subprocess.TimeoutExpired:code='TIMEOUT'
    results.append({'name':case,'exit_code':code,'status':'PASS'if code==0 else'FAIL','log':log.name});print(json.dumps(results[-1]),flush=True)
baseline=json.loads((root/'docs/SOURCE-BASELINE.json').read_text());checked=[];failures=[]
for p in [*root.joinpath('backend').rglob('*.php'),*root.joinpath('tools').glob('*.php')]:
    if any(s in {'vendor','node_modules','.codex-tmp'}for s in p.relative_to(root).parts):continue
    name=p.relative_to(root).as_posix()
    if baseline.get(name)==hashlib.sha256(p.read_bytes()).hexdigest():continue
    r=subprocess.run([php,'-n','-l',str(p)],capture_output=True,text=True,timeout=20);checked.append(name)
    if r.returncode:failures.append({'path':name,'output':r.stdout+r.stderr})
report={'results':results,'syntax_files':len(checked),'syntax_paths':checked,'syntax_failures':failures,'services_started':False,'database_connections':0,'network_calls':0}
(out/'RESULTS.json').write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8')
print(json.dumps({'output':str(out.relative_to(root)),'syntax_files':len(checked),'failures':len(failures)+sum(r['status']!='PASS'for r in results)}))
raise SystemExit(1 if failures or any(r['status']!='PASS'for r in results)else 0)
