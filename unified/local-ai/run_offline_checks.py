"""Fixed synthetic-only checks, no downloads, native DB, live provider or secrets.
Creates a NEW results directory exclusively. It never runs production launchers.
Run with the reviewed local Python, from any directory; no automatic retry.
"""
from pathlib import Path
import hashlib
import json
import os
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[1]
OUT = ROOT / 'docs' / 'verification' / 'local-alternatives-20261206-r1'


def main():
    gd_regression = sys.argv[1:] == ['--gd-regression']
    local_final = sys.argv[1:] == ['--local-final']
    if sys.argv[1:] and not (gd_regression or local_final):
        raise SystemExit('Only optional --gd-regression or --local-final; fixed offline checks only')
    out = OUT.with_name(OUT.name+('-gd' if gd_regression else '-final')) if (gd_regression or local_final) else OUT
    out.mkdir(mode=0o700)  # Exclusive, preserve any previous run.
    php = Path('C:/xampp/php/php.exe')
    jobs = [('local-php', [str(php), str(ROOT/'backend/tests/LocalAlternativesTest.php')], ROOT),
            ('local-python', [sys.executable, '-I', '-B', '-m', 'unittest', 'discover', '-s', str(ROOT/'local-ai/tests'), '-v'], ROOT)]
    for name in ['RegistrationKycFoundationTest','RegistrationKycCapabilitiesTest','KycPolicyProfileTest','KycAwsSdkTest','OroBotConversationTest','OroBotAwsSdkTest']:
        extensions=['-d','extension=gd'] if name in ['RegistrationKycCapabilitiesTest','KycPolicyProfileTest','OroBotConversationTest'] else []
        jobs.append((name,[str(php),*extensions,str(ROOT/'backend/tests'/f'{name}.php')],ROOT))
    mobile = ROOT/'mobile'
    jobs.append(('mobile', ['node','--test','--test-concurrency=1','tests/localCaptureFlow.test.cjs','tests/orobot.test.cjs',
                            'tests/kycFoundation.test.cjs','tests/registrationIntakeCaptureFiles.test.cjs'],mobile))
    jobs.append(('lint', ['node','node_modules/eslint/bin/eslint.js','src/features/kycFoundation/localCaptureFlow.ts'], mobile))
    for p in sorted((ROOT/'backend/services/local').glob('*.php')):
        jobs.append(('lint-'+p.stem,[str(php),'-l',str(p)],ROOT))
    jobs.append(('lint-LocalAlternativesTest',[str(php),'-l',str(ROOT/'backend/tests/LocalAlternativesTest.php')],ROOT))
    jobs.append(('owned-evidence',[str(php),str(ROOT/'backend/tests/LocalOwnedEvidenceTest.php')],ROOT))
    jobs.append(('worker-subprocess',[str(php),str(ROOT/'backend/tests/LocalVisionProcessTest.php')],ROOT))
    if gd_regression:
        # Recheck ONLY the three tests that stopped because default CLI lacks GD.
        # Per-process extension admission; php.ini and running services unchanged.
        jobs=[(name,[str(php),'-d','extension=gd',str(ROOT/'backend/tests'/f'{name}.php')],ROOT)
              for name in ['RegistrationKycCapabilitiesTest','KycPolicyProfileTest','OroBotConversationTest']]
    if local_final:
        jobs=[(name,[str(php),str(ROOT/'backend/tests'/f'{name}.php')],ROOT)
              for name in ['LocalAlternativesTest','LocalVisionProcessTest']]
        jobs += [('lint-'+p.stem,[str(php),'-l',str(p)],ROOT) for p in sorted((ROOT/'backend/services/local').glob('*.php'))]
        jobs += [('lint-'+name,[str(php),'-l',str(ROOT/'backend/tests'/f'{name}.php')],ROOT)
                 for name in ['LocalAlternativesTest','LocalVisionProcessTest']]
    results=[]
    for name,args,cwd in jobs:
        # Fixed reviewed test programs only. No caller-supplied commands or shell.
        try:
            result=subprocess.run(args,cwd=cwd,capture_output=True,timeout=240,env={**os.environ,'AWS_EC2_METADATA_DISABLED':'true'})
            body=result.stdout+result.stderr; code=result.returncode
        except subprocess.TimeoutExpired:
            # subprocess.run stops ONLY its own fixed test child on timeout.
            body=b'OFFLINE_CHECK_TIMEOUT_NOT_PASS\n'; code=124
        with (out/f'{name}.txt').open('xb') as f: f.write(body)
        results.append({'name':name,'exit_code':code,'output_sha256':hashlib.sha256(body).hexdigest()})
        print(json.dumps({'name':name,'exit_code':code}),flush=True)
    report={'status':'PASS' if all(r['exit_code']==0 for r in results) else 'FAIL', 'results':results,
            'actual_model_inference':'NOT TESTED','physical_android':'NOT TESTED','native_mariadb':'NOT TESTED',
            'live_provider_calls':0,'production_operations':0,'sqlite':':memory: synthetic only'}
    with (out/'RESULTS.json').open('x',encoding='utf-8') as f: json.dump(report,f,indent=2)
    return 0 if report['status']=='PASS' else 1


if __name__=='__main__': sys.exit(main())
