"""Focused offline implementation checks. No services, DB driver or provider."""
from pathlib import Path
import json,subprocess,os,time,sys
r=Path(__file__).resolve().parents[1];out=r/'docs/verification'/('definitive-'+time.strftime('%Y%m%d-%H%M%S')+'-'+os.urandom(3).hex());out.mkdir()
php='C:/xampp/php/php.exe';node='C:/Program Files/nodejs/node.exe';results=[]
def run(name,args,cwd=r,timeout=180):
    with(out/(name+'.txt')).open('xb')as f:
        try:code=subprocess.run(list(map(str,args)),cwd=cwd,stdout=f,stderr=subprocess.STDOUT,timeout=timeout).returncode
        except subprocess.TimeoutExpired:code='TIMEOUT'
    results.append({'name':name,'exit_code':code,'status':'PASS'if code==0 else'FAIL'});(out/'RESULTS.json').write_text(json.dumps(results,indent=2)+'\n');print(json.dumps(results[-1]),flush=True)
flags=[php,'-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=mbstring','-d','extension=openssl','-d','extension=fileinfo','-d','extension=gd']
run('definitive',flags+[r/'backend/tests/RegistrationDefinitiveTest.php'])
run('typescript',[node,r/'mobile/node_modules/typescript/bin/tsc','--noEmit'],r/'mobile',240)
checked=0;bad=[]
for base in ['backend/services','backend/config','backend/integration','tools']:
    for p in (r/base).rglob('*.php'):
        t=subprocess.run([php,'-n','-l',str(p)],capture_output=True,text=True,timeout=20);checked+=1
        if t.returncode:bad.append({'path':p.relative_to(r).as_posix(),'output':t.stdout+t.stderr})
(out/'SYNTAX.json').write_text(json.dumps({'checked':checked,'failures':bad},indent=2)+'\n')
print(json.dumps({'report':str(out.relative_to(r)),'syntax_files':checked,'syntax_failures':len(bad)}))
raise SystemExit(1 if bad or any(v['exit_code']!=0 for v in results)else 0)
