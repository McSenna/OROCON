"""Database-free regressions and official SDK serialization, no live network."""
import json,subprocess,time
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1];REPO=ROOT.parents[1];REPORT=ROOT/'reports/module01b-build-recovery';PHP='C:/xampp/php/php.exe'
def main():
    previous=json.loads((ROOT/'reports/module01b-capabilities/PHP-REGRESSIONS.json').read_text());results=[]
    commands=[(x['test'],x['command']) for x in previous]
    commands += [('KycPolicyProfileTest.php',[PHP,'-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=gd','-d','extension=fileinfo','-d','extension=openssl',str(ROOT/'backend/tests/KycPolicyProfileTest.php')]),('KycAwsSdkTest.php',[PHP,'-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=openssl','-d','extension=mbstring',str(ROOT/'backend/tests/KycAwsSdkTest.php')]),('KycHttpBoundaryTest.php',[PHP,'-n',str(ROOT/'backend/tests/KycHttpBoundaryTest.php')])]
    for name,command in commands:
        start=time.monotonic();p=subprocess.run(command,cwd=REPO,capture_output=True,text=True,timeout=120)
        results.append({'test':name,'command':command,'exit_code':p.returncode,'stdout':p.stdout.strip(),'stderr':p.stderr.strip(),'seconds':round(time.monotonic()-start,2)})
        print(name,p.returncode,flush=True)
    (REPORT/'PHP-REGRESSIONS.json').write_text(json.dumps(results,indent=2)+'\n')
    files=list((ROOT/'backend/services/kyc').glob('*.php'))+list((ROOT/'backend/tests').glob('*Kyc*.php'))+[ROOT/'backend/services/RegistrationIntakeJson.php',ROOT/'backend/config/security.local.php']+list((ROOT/'backend/tests/support').glob('Kyc*.php'))
    syntax=[]
    for file in files:
        p=subprocess.run([PHP,'-n','-l',str(file)],capture_output=True,text=True,timeout=30);syntax.append({'path':file.relative_to(ROOT).as_posix(),'exit_code':p.returncode,'output':p.stdout+p.stderr})
    (REPORT/'PHP-SYNTAX.json').write_text(json.dumps(syntax,indent=2)+'\n');print(json.dumps({'regression_commands':len(results),'regression_failures':sum(x['exit_code']!=0 for x in results),'syntax_files':len(syntax),'syntax_failures':sum(x['exit_code']!=0 for x in syntax)}))
    return int(any(x['exit_code'] for x in results+syntax))
if __name__=='__main__':raise SystemExit(main())
