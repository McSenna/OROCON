"""Focused offline registration checks; no server, MariaDB, network or SDK calls."""
from pathlib import Path
import hashlib,json,os,subprocess,sys,time
root=Path(__file__).resolve().parents[1];php=Path('C:/xampp/php/php.exe')
parent=root/'docs/verification/registration-completion';parent.mkdir(exist_ok=True)
run=parent/('run-'+time.strftime('%Y%m%d-%H%M%S')+'-'+os.urandom(3).hex());run.mkdir()
args=[str(php),'-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=mbstring','-d','extension=openssl','-d','extension=fileinfo']
results=[]
def check(name,command,timeout=90):
    with (run/(name+'.txt')).open('xb')as f:
        try:code=subprocess.run(command,cwd=root,stdout=f,stderr=subprocess.STDOUT,timeout=timeout).returncode
        except subprocess.TimeoutExpired:code='TIMEOUT'
    v={'name':name,'exit_code':code,'status':'PASS'if code==0 else'FAIL','output':name+'.txt'};results.append(v);print(json.dumps(v),flush=True)
for file in sorted((root/'backend/services').rglob('Registration*.php')):
    check('syntax-'+file.stem,[str(php),'-n','-l',str(file)])
for name in ['IdentityUploadService.php','config/UnifiedDevelopment.php','config/UnifiedKycComposition.php','config/RegistrationHttpAdmission.php','controllers/RegistrationStatusController.php','helpers/security.php','helpers/session.php','services/kyc/AutomaticApproval.php','integration/router.php','integration/Authorization.php','integration/Profile.php']:
    file=root/'backend'/name if '/'in name else root/'backend/services'/name
    check('syntax-'+file.stem,[str(php),'-n','-l',str(file)])
for file in [root/'tools/registration-preflight.php',root/'tools/issue-registration-trial-grant.php',root/'backend/unified-router.php']:
    check('syntax-'+file.stem,[str(php),'-n','-l',str(file)])
for case,extra in [('RegistrationIntakeFieldPolicyTest',[]),('RegistrationIntakeJsonTest',[]),('RegistrationIntakeDTest',[]),
                   ('RegistrationIntakeETest',[]),('RegistrationKycFoundationTest',[]),('RegistrationKycCapabilitiesTest',['-d','extension=gd']),
                   ('KycPolicyProfileTest',['-d','extension=gd']),('KycHttpBoundaryTest',[]),
                   ('encrypted-image-storage',['-d','extension=gd']),('RegistrationCompletionTest',['-d','extension=gd']),
                   ('RegistrationProviderWiringTest',[])]:
    if not(root/'backend/tests'/(case+'.php')).exists():continue
    check(case,args+extra+[str(root/'backend/tests'/(case+'.php'))],timeout=180)
(run/'RESULTS.json').write_text(json.dumps(results,indent=2)+'\n',encoding='utf-8')
print(json.dumps({'report':str(run.relative_to(root)),'failures':sum(r['status']!='PASS'for r in results),'services_started':False}))
sys.exit(1 if any(r['status']!='PASS'for r in results)else 0)
