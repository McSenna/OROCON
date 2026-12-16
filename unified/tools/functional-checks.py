"""Focused fictional tests only. No services/build/provider/network/RAM polling."""
from pathlib import Path
import subprocess,time,os,json,sys,zipfile,hashlib
r=Path(__file__).resolve().parents[1];out=r/'docs/verification'/('functional-'+time.strftime('%Y%m%d-%H%M%S')+'-'+os.urandom(3).hex());out.mkdir();results=[]
def run(name,args,cwd=r):
    with(out/(name+'.txt')).open('xb')as f:
        try: code=subprocess.run(list(map(str,args)),cwd=cwd,stdout=f,stderr=subprocess.STDOUT,timeout=100).returncode
        except subprocess.TimeoutExpired:code='TIMEOUT'
    results.append(dict(name=name,exit_code=code));(out/'RESULTS.json').write_text(json.dumps(results,indent=2)+'\n');print(json.dumps(results[-1]),flush=True)
base=['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext'];pure=base+sum((['-d','extension='+x]for x in['mbstring','gd','fileinfo','openssl']),[]);sql=pure+['-d','extension=pdo_sqlite','-d','extension=curl']
group=sys.argv[1]
if group=='focused':
    for name in ['DocumentPerspectiveQualityTest','DocumentOrientationNativeTest','RegistrationRecoveryWorkflowTest','RegistrationRecoveryBoundaryTest','RegistrationRegistryProducerTest','DocumentFrameQualityTest','DocumentImageQualityTest','RegistrationRetentionWorkerTest']:
        run(name,pure+[r/('backend/tests/'+name+'.php')])
elif group=='regression':
    for name in ['RegistrationIntakeEvidenceBoundaryTest','RegistrationCompletionTest','RegistrationDefinitiveTest','RegistrationStoragePolicyTest','RegistrationBackupAssetTest','TesseractProcessTest']:
        cmd=pure+(['-d','disable_functions=proc_open,proc_get_status,proc_terminate,proc_close']if name=='TesseractProcessTest'else[])
        run(name,cmd+[r/('backend/tests/'+name+'.php')])
    for name in ['DocumentQualityAttestationTest','DocumentCashierWorkflowTest','DocumentCatalogPdfTest','ServiceAnalyticsCompletionTest','TrustedExchangeGapTest']:
        run(name,sql+[r/('backend/tests/'+name+'.php')])
elif group=='syntax':
    import ast
    with zipfile.ZipFile(r/'docs/checkpoints/functional-before-2249-20261204.zip')as z:old={n:h for h,n in(x.split('  ',1)for x in z.read('SHA256SUMS.txt').decode().splitlines())}
    changed=[]
    for folder in ['backend/services','backend/tests','tools']:
        for p in(r/folder).rglob('*.php'):
            if 'vendor'in p.parts:continue
            if old.get(p.relative_to(r).as_posix())!=hashlib.sha256(p.read_bytes()).hexdigest():changed.append(p)
    for p in changed:run(p.stem,base+['-l',p])
    for p in(r/'tools').glob('functional-*.py'):ast.parse(p.read_text())
elif group=='mobile':run('mobile',['C:/Program Files/nodejs/node.exe','--test','--test-concurrency=1','tests/imageQualityFeedback.test.cjs','tests/nativeCaptureAdmission.test.cjs','tests/kycNativeFlow.test.cjs'],r/'mobile')
elif group=='recovery':
    for name in ['RegistrationRecoveryWorkflowTest','RegistrationRecoveryBoundaryTest']:run(name,pure+[r/('backend/tests/'+name+'.php')])
elif group=='registry':run('RegistrationRegistryProducerTest',pure+[r/'backend/tests/RegistrationRegistryProducerTest.php'])
else:raise SystemExit('UNKNOWN_GROUP')
print(str(out.relative_to(r)));raise SystemExit(any(x['exit_code']!=0 for x in results))
