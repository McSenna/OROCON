"""Offline synthetic receipt validation; no Linux service/model execution."""
from pathlib import Path
import ast,copy,hashlib,importlib.util,json,subprocess,sys,types,unittest
from unittest.mock import patch
ROOT=Path(__file__).resolve().parents[1]
SCRIPT=ROOT/'native-orobot-review/owner_orobot.py'
spec=importlib.util.spec_from_file_location('orobot_owner_review',SCRIPT)
owner=importlib.util.module_from_spec(spec);spec.loader.exec_module(owner)

def resource():
    return {'available':5*1024**3,'host_swap':0,'cpu_quota':100000,'cpu_period':100000,
        'affinity_count':1,'memory_max':768*1024**2,'swap_max':0,'swap_current':0,
        'memory_current':145*1024**2,'memory_peak':150*1024**2,
        'events':{'max':0,'oom':0,'oom_kill':0},'cpu_times':[0]*8}

def engine():
    return {'engine':'llama.cpp-b13017','model_sha256':owner.MODEL_PIN,'shared_lock':'PASS',
        'no_provider_fallback':'PASS','automatic_activation':False,'results':[
            {'language':language,'wall_seconds':6.0,'usage':{'completion_tokens':40},
                'reply':{'provider_used':True},'validation':{'accepted':True,'safe_reason':None},
                'language_fluency':'HUMAN REVIEW REQUIRED'}for language in ('english','filipino','bicolano')]}

def encoded(v,outage=True):
    return json.dumps(v).encode()+b'\n'+(b'{"stopped_runtime_fallback":"PASS","provider_used":false}\n'if outage else b'')

class OroBotOwnerTests(unittest.TestCase):
    def test_native_phase_and_resource_caps(self):
        args=owner.COMMAND
        self.assertEqual(args[-5:],['-I','-S','-B',(owner.CODE/'native_job_guard.py').as_posix(),'orobot'])
        for value in ('CPUQuota=100%','CPUAffinity=0','MemoryHigh=1536M','MemoryMax=2G','MemorySwapMax=0',
            'RuntimeMaxSec=900','Restart=no','KillMode=control-group','PrivateNetwork=yes','ProtectSystem=strict',
            'ProtectHome=yes','DynamicUser=yes','UMask=0077'):
            self.assertIn('--property='+value,args)

    def test_guard_and_workload_pins_still_original(self):
        for name,pin in owner.PINS.items():self.assertEqual(hashlib.sha256((ROOT/name).read_bytes()).hexdigest(),pin)
        self.assertEqual(set(owner.PINS),{'native_job_guard.py','native_workload.py'})

    def test_exact_flags_laptop_rejection_no_services(self):
        p=subprocess.run([sys.executable,'-I','-S','-B',str(SCRIPT)],capture_output=True,timeout=5)
        self.assertEqual(p.returncode,1);self.assertIn(b'ROOT_HOST_LINUX_REQUIRED',p.stdout)
        with patch.object(owner.sys,'platform','win32'),patch.object(owner.Path,'mkdir')as mkdir,patch.object(owner.subprocess,'Popen')as start,self.assertRaisesRegex(RuntimeError,'ROOT_HOST_LINUX'):
            owner.main()
        start.assert_not_called();mkdir.assert_not_called()

    def test_code_scope_and_permissions_checked_before_content(self):
        with patch.object(owner,'private_directory'),patch.object(owner.Path,'iterdir',return_value=[]),patch.object(owner.Path,'read_bytes')as read,self.assertRaisesRegex(RuntimeError,'CODE_SCOPE'):
            owner.code_verified()
        read.assert_not_called()

    def test_success_requires_all_three_genuine_generations_and_outage(self):
        value=engine();self.assertEqual(owner.orobot_record(encoded(value)),value)
        for raw in (b'',encoded(value,False),encoded(value)+encoded(value)):
            with self.assertRaisesRegex(RuntimeError,'RECEIPT_MISSING'):owner.orobot_record(raw)

    def test_no_fallback_can_count_as_genuine_generation(self):
        for key,change in (('reply',{'provider_used':False}),('validation',{'accepted':False,'safe_reason':'RESPONSE_REJECTED'}),
            ('usage',{'completion_tokens':0}),('usage',{'completion_tokens':True}),('wall_seconds',float('inf')),
            ('wall_seconds',0),('language_fluency','PASS')):
            value=engine();value['results'][0][key]=change
            with self.subTest(key=key),self.assertRaisesRegex(RuntimeError,'GENERATION_NOT_CONFIRMED'):
                owner.orobot_record(encoded(value))

    def test_missing_language_model_change_and_activation_claim_denied(self):
        for key,change in (('results',engine()['results'][:2]),('model_sha256','0'*64),('automatic_activation',True),('shared_lock','SKIPPED')):
            value=engine();value[key]=change
            with self.subTest(key=key),self.assertRaisesRegex(RuntimeError,'ENGINE_RESULT_STOP'):
                owner.orobot_record(encoded(value))

    def test_saved_vision_reconciles_without_running_vision(self):
        before={'apache2.service':{'InvocationID':'b'*32}}
        record={'schema':'oroconnect.native-job.v1','status':'PASS','phase':'vision','worker_exit_code':0,
            'workload_kind':'ISOLATED_MODEL_JOB','invocation_id':'a'*32,'final_resources':resource()}
        vision={'engine':'opencv-yunet-sface','biometric_verified':False,'pad':'not_performed','approval':'disabled',
            'tesseract':{'synthetic_expected_words_found':True},'negative_images':[{'result':{'expected_no_face':True}}]*2,
            'sface_tensor_path':{'result':{'feature_a':{'elements':128},'feature_b':{'elements':128},
                'calibrated':False,'biometric_verified':False,'automatic_activation':False}}}
        attempt={'kind':'NATIVE_SYNTHETIC_VISION_ONLY','unit':owner.UNIT,'sources':owner.PINS,
            'selftest_invocation_id':'c'*32,'no_retry':True,'production_before':before}
        result={'status':'PASS_SYNTHETIC_ENGINES_ONLY_NOT_KYC_ACCEPTANCE','safe_reason':None,
            'systemd_run_exit_code':0,'native_guard':record,'production_unchanged':True,'unit_closed':True,
            'automatic_retry':False,'orobot_started':False,'biometric_verified':False,'automatic_activation':False,
            'invocation_id':'a'*32,'vision':vision}
        common=types.SimpleNamespace(private_json=lambda p:copy.deepcopy(attempt if p.name=='ATTEMPT.json'else result))
        def raw(_):return json.dumps(vision).encode()+b'\n'+json.dumps(record).encode()+b'\nNATIVE_JOB_GUARD_COMPLETE\n'
        sources={name:(ROOT/name).read_text()for name in owner.PINS}
        with patch.object(owner,'private_directory'),patch.object(owner,'private_bytes',side_effect=raw),patch.object(owner,'FILES',sources),patch.object(owner.subprocess,'Popen')as start:
            self.assertEqual(owner.vision_verified(common,before,'c'*32),'a'*32)
            for key,change in (('unit_closed',False),('production_unchanged',False),('orobot_started',True),('worker_exit_code',1)):
                target=record if key=='worker_exit_code'else result;previous=target[key];target[key]=change
                with self.subTest(key=key),self.assertRaisesRegex(RuntimeError,'VISION_SAVED_PASS'):
                    owner.vision_verified(common,before,'c'*32)
                target[key]=previous
            start.assert_not_called()

    def test_closure_only_stops_matching_owned_unit(self):
        active={'LoadState':'loaded','ActiveState':'active','MainPID':'42','InvocationID':'b'*32}
        ready=b'{"stage":"NATIVE_GUARD_READY","invocation_id":"'+b'a'*32+b'"}\n'
        with patch.object(owner,'unit',return_value=active),patch.object(owner.subprocess,'run')as stop,self.assertRaisesRegex(RuntimeError,'OWNED_CLOSURE'):
            owner.stop_owned(ready)
        stop.assert_not_called()

    def test_private_receipt_does_not_follow_symlink(self):
        import stat
        meta=types.SimpleNamespace(st_mode=stat.S_IFREG|0o600,st_uid=0,st_nlink=1,st_size=100)
        with patch.object(owner.Path,'lstat',return_value=meta),patch.object(owner.Path,'resolve',return_value=Path('/different')),patch.object(owner.os,'open')as read,self.assertRaisesRegex(RuntimeError,'EVIDENCE_CUSTODY'):
            owner.private_bytes(Path('/expected'))
        read.assert_not_called()

    def test_no_existing_code_or_evidence_is_written(self):
        source=SCRIPT.read_text()
        for action in ('chmod(','CODE.mkdir','CODE/name;exclusive','rmtree(','reset-failed','daemon-reload','control.py','vision()'):
            self.assertNotIn(action,source)
        self.assertEqual(source.count('exclusive(STATE/'),3)
        self.assertIn('OROBOT_ATTEMPT_ALREADY_EXISTS_NO_RETRY',source)
        self.assertIn('ORIGINAL_OROBOT_ALREADY_RESERVED_STOP',source)
        self.assertIn("'protected_evidence_unchanged':preserved",source)

    def test_reused_shared_guards_byte_identical(self):
        source=(ROOT/'native-model-review/owner_vision.py').read_text();old=ast.parse(source)
        current=SCRIPT.read_text();new=ast.parse(current)
        names=('exclusive','unit','closed','guard_record','private_directory','selftest_verified','vision_record','stop_owned')
        for name in names:
            a=next(n for n in old.body if isinstance(n,ast.FunctionDef)and n.name==name)
            b=next(n for n in new.body if isinstance(n,ast.FunctionDef)and n.name==name)
            self.assertEqual(ast.get_source_segment(source,a),ast.get_source_segment(current,b))

if __name__=='__main__':unittest.main(verbosity=2)
