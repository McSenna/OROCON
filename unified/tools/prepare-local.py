"""Local source composition only. No package install, process launch or network."""
from pathlib import Path
import hashlib, json, shutil, subprocess

root=Path(__file__).resolve().parents[1]
work=root.parent
source=work/'automatic-approval-20261202-r1'/'src'
target=root/'backend'/'services'/'kyc'
for name in ('ApprovalPolicy.php','AutomaticApproval.php','TrustedApprovalAuthority.php'):
    body=(source/name).read_text(encoding='utf-8')
    body=body.replace("__DIR__.'/../../backend/services/kyc/RegistrationKycPdoStore.php'", "__DIR__.'/RegistrationKycPdoStore.php'")
    body=body.replace("__DIR__.'/../../backend/services/IdentityUploadService.php'", "__DIR__.'/../IdentityUploadService.php'")
    body=body.replace("__DIR__.'/../../backend/services/kyc/RegistrationKycVerificationPolicy.php'", "__DIR__.'/RegistrationKycVerificationPolicy.php'")
    (target/name).write_text(body,encoding='utf-8',newline='\n')
for name,old,new in (
    ('ApprovalAssessmentAdapter.php',"__DIR__.'/../../automatic-approval-20261202-r1/src/AutomaticApproval.php'","__DIR__.'/AutomaticApproval.php'"),
    ('DevelopmentOtpAuthorization.php',"__DIR__.'/../../backend/services/RegistrationIntakeSubmissionAuthorization.php'","__DIR__.'/../RegistrationIntakeSubmissionAuthorization.php'")):
    path=target/name;body=path.read_text(encoding='utf-8');path.write_text(body.replace(old,new),encoding='utf-8',newline='\n')

# Reuse already installed, accepted dependencies; never run npm install.
repo=work.parents[1]
for dest,source_dir in ((root/'mobile'/'node_modules',work/'mobile'/'node_modules'),
                        (root/'frontend'/'node_modules',repo/'frontend'/'node_modules'),
                        (root/'backend'/'vendor',repo/'backend'/'vendor')):
    source_dir=source_dir.resolve(strict=True)
    if dest.exists():
        if dest.resolve()!=source_dir: raise SystemExit('Unexpected dependency target')
    else:
        quote=lambda p: "'"+str(p).replace("'","''")+"'"
        subprocess.run(['powershell','-NoProfile','-NonInteractive','-Command',
            'New-Item -ItemType Junction -Path '+quote(dest)+' -Target '+quote(source_dir)+' | Out-Null'],check=True)

# Accepted existing-account EAS config; no separate project, no upload or build.
eas=work/'eas-module01b-existing-project-20261202-r1'/'upload-source'
for name in ('app.config.js','eas.json','metro.config.js'):
    shutil.copyfile(eas/name,root/'mobile'/name)
app=json.loads((root/'mobile'/'app.json').read_text(encoding='utf-8'))
app['expo']['owner']='ianjames123';app['expo']['slug']='oroconnect-mobile'
app['expo'].setdefault('extra',{}).setdefault('eas',{})['projectId']='611892ec-c705-455a-99dd-8983f07c95ae'
(root/'mobile'/'app.json').write_text(json.dumps(app,indent=2)+'\n',encoding='utf-8')
print(json.dumps({'source_composition':'complete','dependencies_installed':False,'build_started':False,'network_calls':0}))
