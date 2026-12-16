"""Prepare readable vision-only handoff locally. Never contacts a VPS."""
from pathlib import Path
import ast,hashlib,importlib.util,json,subprocess,sys
ROOT=Path(__file__).resolve().parent
UNIFIED=ROOT.parent
REVIEW=ROOT/'native-model-review'
OUT=UNIFIED/'docs/verification/native-model-preparation-20261207'
def sha(b):return hashlib.sha256(b).hexdigest()
def put(p,b):p.write_bytes(b.encode()if isinstance(b,str)else b)
def verify(root,manifest,pin):
    raw=manifest.read_bytes()
    if sha(raw)!=pin:raise RuntimeError('PREVIOUS_MANIFEST_CHANGED')
    count=0
    for line in raw.decode().splitlines():
        digest,name=line.split('  ',1)
        if sha((root/name).read_bytes())!=digest:raise RuntimeError('PREVIOUS_FILE_CHANGED_'+name)
        count+=1
    return count
def main():
    old=verify(UNIFIED,ROOT/'native-supervision-review/SHA256SUMS.txt','43c87cdbbf7586736df66783aa2d525b9e4c08782dfcd2f4317eb9535beffa04')
    r3=UNIFIED/'benchmarks/local-ai-vps-20261207-r3'
    old_r3=verify(r3,r3/'OWNER-REVIEW-SHA256SUMS.txt','f8e85fc12f1ed4357c002ca0e308f21fb30de5c07c4f47adfec592fcd8cc13a3')
    REVIEW.mkdir(exist_ok=False);OUT.mkdir(exist_ok=False)
    files={name:(ROOT/name).read_text()for name in ('native_job_guard.py','native_workload.py')}
    pins={name:sha(value.encode())for name,value in files.items()}
    old_owner=(ROOT/'native-supervision-review/owner_selftest.py').read_text()
    tree=ast.parse(old_owner)
    functions='\n\n'.join(ast.get_source_segment(old_owner,node)for node in tree.body if isinstance(node,ast.FunctionDef)and node.name in ('exclusive','unit','closed','guard_record'))
    spec=importlib.util.spec_from_file_location('native_model_unit_spec',ROOT/'native_unit_spec.py')
    unit=importlib.util.module_from_spec(spec);spec.loader.exec_module(unit)
    literal='{\n'+',\n'.join(repr(name)+": r'''"+body+"'''"for name,body in files.items())+'\n}'
    body=(ROOT/'native-model-owner.py.in').read_text().replace('__FILES__',literal).replace('__PINS__',repr(pins)).replace('__COMMAND__',repr(unit.command('vision'))).replace('__SHARED_FUNCTIONS__',functions)
    ast.parse(body);put(REVIEW/'owner_vision.py',body)
    shell="(\numask 077\nif /usr/bin/timeout 1100s /usr/bin/python3 -I -S -B - <<'OROCONNECT_NATIVE_VISION_ONLY'\n"+body+"\nOROCONNECT_NATIVE_VISION_ONLY\nthen oro_native_exit=0; else oro_native_exit=$?; fi\nprintf 'NATIVE_VISION_EXIT_CODE=%s\\n' \"$oro_native_exit\"\nexit \"$oro_native_exit\"\n)\n"
    put(REVIEW/'01-VISION-ONLY-AFTER-APPROVAL.COMMAND.txt',shell)
    syntax=subprocess.run(['C:/Program Files/Git/bin/bash.exe','--noprofile','--norc','-n',str(REVIEW/'01-VISION-ONLY-AFTER-APPROVAL.COMMAND.txt')],capture_output=True,timeout=10)
    if syntax.returncode:raise RuntimeError('BASH_SYNTAX_STOP')
    results=[]
    for name in ('test_native_model_owner','test_native_job_guard','test_native_owner_plan','test_vision_worker'):
        r=subprocess.run([sys.executable,'-I','-S','-B',str(ROOT/'tests'/(name+'.py'))],capture_output=True,timeout=45)
        put(OUT/(name+'.txt'),r.stdout+r.stderr)
        results.append({'suite':name,'exit_code':r.returncode})
        if r.returncode:raise RuntimeError('TEST_FAILED_'+name)
    report={'status':'PREPARED_NOT_EXECUTED','offline_suites':results,'bash_syntax':'PASS',
        'preserved_selftest_manifest_entries':old,'preserved_r3_manifest_entries':old_r3,
        'production_connections':0,'vps_commands':0,'models_executed':0,'native_databases_started':0,
        'approval_required_before_root_execution':True,'model_dependencies':'UNCHANGED_READ_ONLY_R1_INSTALL',
        'scope':'One synthetic vision engine run; unit closure included; OroBot remains unused',
        'positive_face_accuracy':'NOT TESTED','validated_liveness':'NOT TESTED'}
    put(OUT/'RESULTS.json',json.dumps(report,indent=2)+'\n')
    observed={'source':'OWNER_REPORTED_NATIVE_SELFTEST_PASS','independent_saved_receipt_readback':'REQUIRED_BY_NEXT_VISION_COMMAND',
        'marker':'NATIVE_SUPERVISION_SELFTEST_PASS_NO_MODELS_OROBOT_NOT_STARTED','exit_code':0,
        'worker_exit_code':0,'native_guard_status':'PASS','cpu_affinity':1,'memory_limit_bytes':805306368,
        'peak_memory_bytes':9773056,'swap_bytes':0,'oom_events':0,'production_unchanged':True,
        'unit_closed':True,'automatic_retry':False,'models_executed':0}
    put(OUT/'OWNER-REPORTED-SELFTEST.json',json.dumps(observed,indent=2)+'\n')
    names=['local-ai/'+name for name in ('native-model-owner.py.in','prepare_native_model_review.py','tests/test_native_model_owner.py','native_job_guard.py','native_workload.py','native_unit_spec.py')]
    names += [p.relative_to(UNIFIED).as_posix()for p in sorted(REVIEW.iterdir())if p.is_file()]
    names += [p.relative_to(UNIFIED).as_posix()for p in sorted(OUT.iterdir())if p.is_file()]
    manifest=''.join(sha((UNIFIED/name).read_bytes())+'  '+name+'\n'for name in names)
    put(REVIEW/'SHA256SUMS.txt',manifest)
    print(json.dumps({**report,'manifest_entries':len(names),'manifest_sha256':sha(manifest.encode()),'command_sha256':sha(shell.encode())}))
if __name__=='__main__':main()
