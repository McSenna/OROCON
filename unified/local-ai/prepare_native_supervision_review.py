"""Local evidence/review preparation only. No VPS or native database operations."""
from pathlib import Path
import ast,difflib,hashlib,importlib.util,json,re,subprocess,sys
ROOT=Path(__file__).resolve().parent
UNIFIED=ROOT.parent
REVIEW=ROOT/'native-supervision-review'
OUT=UNIFIED/'docs/verification/native-supervision-20261207-r1'
def sha(b):return hashlib.sha256(b).hexdigest()
def put(p,b):p.write_bytes(b.encode()if isinstance(b,str)else b)
def main():
    REVIEW.mkdir(exist_ok=False);OUT.mkdir(exist_ok=False)
    source=(ROOT/'native_job_guard.py').read_text();source_pin=sha(source.encode())
    spec=importlib.util.spec_from_file_location('unit_for_review',ROOT/'native_unit_spec.py')
    unit=importlib.util.module_from_spec(spec);spec.loader.exec_module(unit)
    command=unit.command('vision');command=[v.replace('RuntimeMaxSec=900','RuntimeMaxSec=30')for v in command]
    index=command.index('--')+1
    command=command[:index]+['/usr/bin/python3','-I','-S','-B','-c',source,'--self-test']
    template=(ROOT/'native-selftest-owner.py.in').read_text()
    body=template.replace('__GUARD_SOURCE__',"r'''"+source+"'''").replace('__GUARD_PIN__',source_pin).replace('__COMMAND__',repr(command))
    # COMMAND contains an argv representation, not shell-built executable text.
    # For readability it references the already visible GUARD_SOURCE variable.
    body=body.replace(repr(command),repr(command[:-2])+" + [GUARD_SOURCE, '--self-test']",1)
    ast.parse(body);put(REVIEW/'owner_selftest.py',body)
    shell="(\numask 077\nif /usr/bin/timeout 120s /usr/bin/python3 -I -S -B - <<'OROCONNECT_NATIVE_GUARD_SELFTEST'\n"+body+"\nOROCONNECT_NATIVE_GUARD_SELFTEST\nthen oro_native_exit=0; else oro_native_exit=$?; fi\nprintf 'NATIVE_SUPERVISION_EXIT_CODE=%s\\n' \"$oro_native_exit\"\nexit \"$oro_native_exit\"\n)\n"
    put(REVIEW/'01-SELFTEST-ONLY-AFTER-APPROVAL.COMMAND.txt',shell)
    result=subprocess.run(['C:/Program Files/Git/bin/bash.exe','--noprofile','--norc','-n',str(REVIEW/'01-SELFTEST-ONLY-AFTER-APPROVAL.COMMAND.txt')],capture_output=True,timeout=10)
    if result.returncode:raise RuntimeError('BASH_SYNTAX_STOP')
    jobs=[('native_guard',[sys.executable,'-I','-S','-B',str(ROOT/'tests/test_native_job_guard.py')]),
        ('vision_worker',[sys.executable,'-I','-S','-B',str(ROOT/'tests/test_vision_worker.py')]),
        ('owner_procedure',[sys.executable,'-I','-S','-B',str(ROOT/'tests/test_native_owner_plan.py')])]
    php=['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=mbstring',
        '-d','extension=gd','-d','extension=pdo_sqlite','-d','extension=openssl']
    for name in ('LocalAlternativesTest','LocalOwnedEvidenceTest','LocalVisionProcessTest'):
        jobs.append((name,[*php,str(UNIFIED/'backend/tests'/(name+'.php'))]))
    results=[]
    for name,args in jobs:
        p=subprocess.run(args,cwd=UNIFIED,capture_output=True,timeout=45)
        raw=p.stdout+p.stderr;put(OUT/(name+'.txt'),raw)
        match=re.search(rb'Ran (\d+) tests?',raw)
        count=int(match[1])if match else json.loads(p.stdout).get('checks')if p.returncode==0 else None
        results.append({'check':name,'exit_code':p.returncode,'count':count,'output_sha256':sha(raw)})
        if p.returncode:raise RuntimeError('FOCUSED_CHECK_FAILED_'+name)
    old=UNIFIED/'benchmarks/local-ai-vps-20261207-r3'
    manifest=(old/'OWNER-REVIEW-SHA256SUMS.txt').read_bytes()
    assert sha(manifest)=='f8e85fc12f1ed4357c002ca0e308f21fb30de5c07c4f47adfec592fcd8cc13a3'
    for line in manifest.decode().splitlines():
        pin,name=line.split('  ',1);assert sha((old/name).read_bytes())==pin,name
    before=(old/'bundle/source/vision_worker.py').read_bytes();after=(ROOT/'vision_worker.py').read_bytes()
    put(REVIEW/'vision_worker.diff',''.join(difflib.unified_diff(before.decode().splitlines(True),after.decode().splitlines(True),fromfile='preserved-r3-worker',tofile='unified-local-worker')))
    compile_count=0
    for name in ('native_job_guard.py','native_workload.py','native_unit_spec.py','vision_worker.py','prepare_native_supervision_review.py'):
        ast.parse((ROOT/name).read_text(),filename=name);compile_count+=1
    report={'status':'PASS_LOCAL_PREPARATION_NOT_VPS_ACCEPTANCE','results':results,'python_syntax_files':compile_count,
        'guard_source_sha256':source_pin,'owner_selftest_sha256':sha(body.encode()),'command_sha256':sha(shell.encode()),
        'prior_r3_manifest_entries_unchanged':109,'prior_worker_preserved_sha256':sha(before),'new_worker_sha256':sha(after),
        'actual_native_linux_systemd':'NOT TESTED','positive_face_accuracy':'NOT TESTED','validated_pad':'NOT IMPLEMENTED',
        'native_mariadb':'NOT TESTED','sqlite':'Synthetic memory-only regressions','original_mobile_and_apk_changed':False,
        'production_connections':0,'vps_commands':0,'models_executed':0,'models_reinstalled':0,
        'emails_sms':0,'orobot_started':False,'consumed_benchmarks_repeated':False}
    put(OUT/'RESULTS.json',json.dumps(report,indent=2)+'\n')
    observed={'source':'OWNER_REPORTED_R3_SAVED_READBACK','readback_exit_code':0,
        'vision_invocation_id':'14d105e3bd304cc08a3c799b62264c57','vision_status':'FAIL_PRESERVE_NO_RETRY',
        'safe_reason':'HEARTBEAT_CUSTODY_STOP','systemd_run_wrapper_exit':0,'output_bytes':0,'terminal_events':[],
        'cleanup':{'benchmark_closed':True,'files_deleted':0,'phase':'vision','production_unchanged':True},
        'orobot_reported_records_absent':5,'vision_inference_executed':'UNVERIFIED_FROM_EMPTY_OUTPUT'}
    put(OUT/'OWNER-REPORTED-R3-READBACK.json',json.dumps(observed,indent=2)+'\n')
    names=['local-ai/'+name for name in ('native_job_guard.py','native_workload.py','native_unit_spec.py','vision_worker.py',
        'native-selftest-owner.py.in','prepare_native_supervision_review.py','tests/test_native_job_guard.py','tests/test_native_owner_plan.py','tests/test_vision_worker.py')]
    names += [p.relative_to(UNIFIED).as_posix()for p in sorted(REVIEW.iterdir())if p.is_file()]
    names += [p.relative_to(UNIFIED).as_posix()for p in sorted(OUT.iterdir())if p.is_file()]
    review=''.join(sha((UNIFIED/name).read_bytes())+'  '+name+'\n'for name in names)
    put(REVIEW/'SHA256SUMS.txt',review)
    print(json.dumps({**report,'review_entries':len(names),'review_manifest_sha256':sha(review.encode())}))
if __name__=='__main__':main()
