"""Lightweight targeted checks; no Gradle, services, network or resource polling."""
from pathlib import Path
import subprocess, json, os, time, sys
r=Path(__file__).resolve().parents[1]
out=r/'docs/verification'/('gestures-'+time.strftime('%Y%m%d-%H%M%S')+'-'+os.urandom(3).hex())
out.mkdir(exist_ok=False); results=[]
def run(name,args,cwd=r,timeout=90):
    with (out/(name+'.txt')).open('xb') as f:
        try: code=subprocess.run(list(map(str,args)),cwd=cwd,stdout=f,stderr=subprocess.STDOUT,timeout=timeout).returncode
        except subprocess.TimeoutExpired: code='TIMEOUT'
    results.append(dict(name=name,exit_code=code,status='PASS' if code==0 else 'FAIL'))
    (out/'RESULTS.json').write_text(json.dumps(results,indent=2)+'\n',encoding='utf-8');print(json.dumps(results[-1]),flush=True)
php=['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext']
pure=php+sum((['-d','extension='+x]for x in ['mbstring','gd','fileinfo','openssl']),[])
sql=pure+['-d','extension=pdo_sqlite','-d','extension=curl']
group=sys.argv[1]
if group=='java':
    classes=out/'classes';classes.mkdir()
    j='C:/Program Files/Android/Android Studio/jbr/bin/'
    run('compile-java-temporal-engine',[j+'javac.exe','-J-Xmx96m','-d',classes,r/'mobile/modules/oroconnect-kyc/android/src/main/java/expo/modules/oroconnectkyc/GestureSequence.java',r/'mobile/tests/native/GestureSequenceTest.java'])
    if results[-1]['exit_code']==0:run('java-temporal-engine',[j+'java.exe','-Xmx48m','-cp',classes,'expo.modules.oroconnectkyc.GestureSequenceTest'])
elif group=='php':
    for name,cmd in [('DocumentFrameQualityTest',pure),('DocumentImageQualityTest',pure),('DocumentQualityAttestationTest',sql),('RegistrationCompletionTest',pure),('DocumentCashierWorkflowTest',sql),('DocumentCashierExportTest',pure)]:
        run(name,cmd+[r/('backend/tests/'+name+'.php')])
elif group=='extra':
    for name in ['RegistrationRegistryProducerTest','RegistrationStoragePolicyTest','RegistrationBackupAssetTest','RegistrationRetentionWorkerTest','KycAwsSdkTest']:
        run(name,pure+[r/('backend/tests/'+name+'.php')])
elif group=='native-js':
    run('native-js',['C:/Program Files/nodejs/node.exe','--test','--test-concurrency=1','tests/kycNativeFlow.test.cjs','tests/nativeCaptureAdmission.test.cjs','tests/imageQualityFeedback.test.cjs'],r/'mobile')
elif group=='regression':
    for name,cmd in [('RegistrationIntakeEvidenceBoundaryTest',pure),('RegistrationKycCapabilitiesTest',pure),('TrustedExchangeGapTest',sql)]:
        run(name,cmd+[r/('backend/tests/'+name+'.php')])
elif group=='syntax':
    import zipfile,hashlib,ast
    with zipfile.ZipFile(r/'docs/checkpoints/gestures-before-2138-20261204.zip')as z:
        old={n:h for h,n in (x.split('  ',1)for x in z.read('SHA256SUMS.txt').decode('utf-8').splitlines())}
    changed=[]
    for p in (r/'backend').rglob('*.php'):
        if 'vendor' in p.parts:continue
        name=p.relative_to(r).as_posix()
        if old.get(name)!=hashlib.sha256(p.read_bytes()).hexdigest():changed.append(p)
    for p in (r/'tools').glob('*.php'):
        if old.get(p.relative_to(r).as_posix())!=hashlib.sha256(p.read_bytes()).hexdigest():changed.append(p)
    for p in changed:run(p.stem,php+['-l',p])
    for p in (r/'tools').glob('gesture-*.py'):ast.parse(p.read_text(encoding='utf-8'))
    print(json.dumps({'syntax_php_files':len(changed),'python_ast':'PASS'}))
else:raise SystemExit('UNKNOWN_GROUP')
print(str(out.relative_to(r)),flush=True)
raise SystemExit(any(x['exit_code']!=0 for x in results))
