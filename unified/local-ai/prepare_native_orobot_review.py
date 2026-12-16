"""Local-only independent AI handoff. Never runs root main or inference."""
from pathlib import Path
import ast,hashlib,importlib.util,json,re,subprocess,sys
ROOT=Path(__file__).resolve().parent
UNIFIED=ROOT.parent
REVIEW=ROOT/'native-orobot-review'
OUT=UNIFIED/'docs/verification/native-orobot-preparation-20261207'
def sha(b):return hashlib.sha256(b).hexdigest()
def put(p,b):p.write_bytes(b.encode()if isinstance(b,str)else b)
def verify(base,path,pin):
    raw=path.read_bytes()
    if sha(raw)!=pin:raise RuntimeError('PREVIOUS_MANIFEST_CHANGED')
    count=0
    for line in raw.decode().splitlines():
        digest,name=line.split('  ',1)
        if sha((base/name).read_bytes())!=digest:raise RuntimeError('PREVIOUS_FILE_CHANGED_'+name)
        count+=1
    return {'manifest_sha256':pin,'entries_unchanged':count}
def main():
    preserved=[verify(UNIFIED,ROOT/'native-model-review/SHA256SUMS.txt','30680cb8657a05cc10d2e1b0134d7f0f1815743875ec4dd973f0772c31b4dd41'),
        verify(UNIFIED,ROOT/'native-supervision-review/SHA256SUMS.txt','43c87cdbbf7586736df66783aa2d525b9e4c08782dfcd2f4317eb9535beffa04')]
    r3=UNIFIED/'benchmarks/local-ai-vps-20261207-r3'
    preserved.append(verify(r3,r3/'OWNER-REVIEW-SHA256SUMS.txt','f8e85fc12f1ed4357c002ca0e308f21fb30de5c07c4f47adfec592fcd8cc13a3'))
    REVIEW.mkdir(exist_ok=False);OUT.mkdir(exist_ok=False)
    previous=(ROOT/'native-model-review/owner_vision.py').read_text();tree=ast.parse(previous)
    names={'exclusive','unit','closed','guard_record','private_directory','selftest_verified','vision_record','stop_owned'}
    functions='\n\n'.join(ast.get_source_segment(previous,node)for node in tree.body if isinstance(node,ast.FunctionDef)and node.name in names)
    pins={name:sha((ROOT/name).read_bytes())for name in ('native_job_guard.py','native_workload.py')}
    spec=importlib.util.spec_from_file_location('native_ai_unit',ROOT/'native_unit_spec.py')
    unit=importlib.util.module_from_spec(spec);spec.loader.exec_module(unit)
    body=(ROOT/'native-orobot-owner.py.in').read_text().replace('__PINS__',repr(pins)).replace('__COMMAND__',repr(unit.command('orobot'))).replace('__SHARED_FUNCTIONS__',functions)
    ast.parse(body);put(REVIEW/'owner_orobot.py',body)
    shell="(\numask 077\nif /usr/bin/timeout 1100s /usr/bin/python3 -I -S -B - <<'OROCONNECT_NATIVE_OROBOT_ONLY'\n"+body+"\nOROCONNECT_NATIVE_OROBOT_ONLY\nthen oro_native_exit=0; else oro_native_exit=$?; fi\nprintf 'NATIVE_OROBOT_EXIT_CODE=%s\\n' \"$oro_native_exit\"\nexit \"$oro_native_exit\"\n)\n"
    put(REVIEW/'01-OROBOT-ONLY.COMMAND.txt',shell)
    p=subprocess.run(['C:/Program Files/Git/bin/bash.exe','--noprofile','--norc','-n',str(REVIEW/'01-OROBOT-ONLY.COMMAND.txt')],capture_output=True,timeout=10)
    if p.returncode:raise RuntimeError('BASH_SYNTAX_STOP')
    results=[]
    for name in ('test_native_orobot_owner','test_native_job_guard'):
        p=subprocess.run([sys.executable,'-I','-S','-B',str(ROOT/'tests'/(name+'.py'))],capture_output=True,timeout=45)
        raw=p.stdout+p.stderr;put(OUT/(name+'.txt'),raw)
        match=re.search(rb'Ran (\d+) tests?',raw)
        results.append({'suite':name,'exit_code':p.returncode,'count':int(match[1])if match else None})
        if p.returncode:raise RuntimeError('OFFLINE_TEST_FAILED_'+name)
    observed={'source':'OWNER_REPORTED_NATIVE_VISION_PASS','saved_receipts':'Independently required by prepared command',
        'marker':'NATIVE_VISION_ENGINES_PASS_UNIT_CLOSED_OROBOT_NOT_STARTED','exit_code':0,'guard_status':'PASS',
        'worker_exit_code':0,'yunet_negative_tests':'PASS','sface_128_features_finite_comparison':'PASS',
        'tesseract_expected_words_found':True,'execution_seconds':5.2577,'peak_cgroup_bytes':153251840,
        'oom_events':0,'benchmark_swap_bytes':0,'production_unchanged':True,'unit_closed':True,'orobot_started':False,
        'positive_face_accuracy':'NOT TESTED','validated_pad':'NOT TESTED'}
    put(OUT/'OWNER-REPORTED-VISION-PASS.json',json.dumps(observed,indent=2)+'\n')
    report={'status':'PASS_OFFLINE_PREPARATION_NOT_INFERENCE_ACCEPTANCE','tests':results,'bash_syntax':'PASS',
        'preserved_manifests':preserved,'vps_commands':0,'inference_calls':0,'native_databases_started':0,
        'existing_code_and_models':'READ_ONLY_UNCHANGED','public_facts_only':True,'vision_repeated':False,
        'language_fluency':'HUMAN REVIEW REQUIRED','production':'UNCHANGED_NO_CONNECTION'}
    put(OUT/'RESULTS.json',json.dumps(report,indent=2)+'\n')
    names=['local-ai/'+name for name in ('native-orobot-owner.py.in','prepare_native_orobot_review.py','tests/test_native_orobot_owner.py','native_job_guard.py','native_workload.py','native_unit_spec.py')]
    names += [p.relative_to(UNIFIED).as_posix()for p in sorted(REVIEW.iterdir())if p.is_file()]
    names += [p.relative_to(UNIFIED).as_posix()for p in sorted(OUT.iterdir())if p.is_file()]
    manifest=''.join(sha((UNIFIED/name).read_bytes())+'  '+name+'\n'for name in names)
    put(REVIEW/'SHA256SUMS.txt',manifest)
    print(json.dumps({**report,'manifest_sha256':sha(manifest.encode()),'command_sha256':sha(shell.encode()),'entries':len(names)}))
if __name__=='__main__':main()
