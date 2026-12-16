"""Offline synthetic admission/receipt checks, never Linux/service acceptance."""
from pathlib import Path
import copy,hashlib,importlib.util,json,subprocess,sys,unittest
from unittest.mock import patch
ROOT=Path(__file__).resolve().parents[1]
SCRIPT=ROOT/'native-model-review/owner_vision.py'
spec=importlib.util.spec_from_file_location('vision_owner_plan',SCRIPT)
owner=importlib.util.module_from_spec(spec);spec.loader.exec_module(owner)

def guard():
    return {'schema':'oroconnect.native-job.v1','status':'PASS','phase':'vision',
        'worker_exit_code':0,'workload_kind':'NATIVE_RESOURCE_SELFTEST_NO_MODELS','invocation_id':'a'*32,
        'final_resources':{'available':5*1024**3,'host_swap':0,'cpu_quota':100000,'cpu_period':100000,
            'affinity_count':1,'memory_max':768*1024**2,'swap_max':0,'swap_current':0,
            'memory_current':9*1024**2,'memory_peak':10*1024**2,
            'events':{'max':0,'oom':0,'oom_kill':0},'cpu_times':[0]*8}}

class ModelOwnerTests(unittest.TestCase):
    def test_existing_guard_and_workload_are_byte_exact(self):
        owner.sources_verified()
        for name,body in owner.FILES.items():
            self.assertEqual(body,(ROOT/name).read_text())
            self.assertEqual(hashlib.sha256(body.encode()).hexdigest(),owner.PINS[name])

    def test_source_corruption_stops(self):
        values=dict(owner.FILES);values['native_job_guard.py']+='\n'
        with patch.object(owner,'FILES',values),self.assertRaisesRegex(RuntimeError,'SOURCE_HASH'):
            owner.sources_verified()

    def test_source_scope_cannot_expand(self):
        with patch.object(owner,'FILES',{**owner.FILES,'another.py':'pass'}),self.assertRaisesRegex(RuntimeError,'SOURCE_SCOPE'):
            owner.sources_verified()

    def test_unit_preserves_reviewed_caps_and_isolation(self):
        args=owner.COMMAND
        for value in ('CPUQuota=100%','CPUAffinity=0','MemoryHigh=512M','MemoryMax=768M',
            'MemorySwapMax=0','RuntimeMaxSec=900','KillMode=control-group','Restart=no','DynamicUser=yes',
            'ProtectSystem=strict','ProtectHome=yes','PrivateNetwork=yes','NoNewPrivileges=yes','UMask=0077'):
            self.assertIn('--property='+value,args)
        self.assertEqual(args[-5:],['-I','-S','-B',(owner.CODE/'native_job_guard.py').as_posix(),'vision'])
        self.assertIn('--collect',args)

    def test_exact_flags_cannot_start_on_laptop(self):
        r=subprocess.run([sys.executable,'-I','-S','-B',str(SCRIPT)],capture_output=True,timeout=5)
        self.assertEqual(r.returncode,1)
        self.assertIn(b'ROOT_HOST_LINUX_REQUIRED',r.stdout)

    def test_laptop_cannot_create_state_or_start_unit(self):
        with patch.object(owner.sys,'platform','win32'),patch.object(owner.Path,'mkdir')as mkdir,patch.object(owner.subprocess,'Popen')as run,self.assertRaisesRegex(RuntimeError,'ROOT_HOST'):
            owner.main()
        mkdir.assert_not_called();run.assert_not_called()

    def test_selftest_validator_happy_path_and_rejections(self):
        record=guard();before={'apache2.service':{'InvocationID':'b'*32}}
        attempt={'kind':'NATIVE_GUARD_ONLY_NO_MODELS','unit':owner.UNIT,'guard_sha256':owner.PINS['native_job_guard.py'],'production_before':before}
        result={'status':'PASS_NATIVE_SUPERVISION_ONLY','safe_reason':None,'systemd_run_exit_code':0,
            'production_unchanged':True,'unit_closed':True,'automatic_retry':False,'models_executed':0,
            'orobot_attempt_consumed':False,'native_guard':record,'invocation_id':'a'*32}
        raw=json.dumps(record).encode()+b'\nNATIVE_JOB_GUARD_COMPLETE\n'
        import tempfile,types
        with tempfile.TemporaryFile()as output:
            output.write(raw);output.flush()
            import os,stat
            class Meta:
                st_mode=stat.S_IFREG|0o600;st_uid=0;st_nlink=1;st_size=len(raw)
            common=types.SimpleNamespace(private_json=lambda p:copy.deepcopy(attempt if p.name=='ATTEMPT.json'else result))
            def opened(*_):
                output.seek(0);output.truncate()
                output.write(json.dumps(record).encode()+b'\nNATIVE_JOB_GUARD_COMPLETE\n');output.flush()
                output.seek(0);return os.dup(output.fileno())
            flags={'O_NOFOLLOW':0,'O_NOATIME':0}
            with patch.object(owner,'private_directory'),patch.object(owner.Path,'lstat',return_value=Meta()),patch.object(owner.Path,'resolve',lambda p:p),patch.object(owner.os,'open',side_effect=opened),patch.multiple(owner.os,create=True,**flags):
                self.assertEqual(owner.selftest_verified(common,before),'a'*32)
                for key,value in (('unit_closed',False),('systemd_run_exit_code',1),('models_executed',1),('production_unchanged',False),('orobot_attempt_consumed',True)):
                    with self.subTest(key=key):
                        previous=result[key];result[key]=value
                        with self.assertRaisesRegex(RuntimeError,'SELFTEST_BINDING'):
                            owner.selftest_verified(common,before)
                        result[key]=previous
                record['final_resources']['swap_current']=1
                with self.assertRaisesRegex(RuntimeError,'MEMORY_LIMIT'):
                    owner.selftest_verified(common,before)

    def test_vision_receipt_accepts_only_synthetic_engine_contract(self):
        value={'engine':'opencv-yunet-sface','biometric_verified':False,'pad':'not_performed','approval':'disabled',
            'tesseract':{'synthetic_expected_words_found':True},'negative_images':[{'result':{'expected_no_face':True}}]*2,
            'sface_tensor_path':{'result':{'feature_a':{'elements':128},'feature_b':{'elements':128},
                'calibrated':False,'biometric_verified':False,'automatic_activation':False}}}
        self.assertEqual(owner.vision_record(json.dumps(value).encode()),value)
        for key,change in (('biometric_verified',True),('approval','active'),('pad','validated')):
            candidate=copy.deepcopy(value);candidate[key]=change
            with self.assertRaisesRegex(RuntimeError,'ENGINE_RESULT'):
                owner.vision_record(json.dumps(candidate).encode())
        value['tesseract']['synthetic_expected_words_found']=False
        with self.assertRaisesRegex(RuntimeError,'ENGINE_RESULT'):
            owner.vision_record(json.dumps(value).encode())

    def test_no_empty_or_duplicate_result_success(self):
        for raw in (b'',b'\n',b'{"engine":"opencv-yunet-sface"}\n'*2):
            with self.assertRaisesRegex(RuntimeError,'ENGINE_RECEIPT_MISSING'):
                owner.vision_record(raw)
        with self.assertRaisesRegex(RuntimeError,'GUARD_RECEIPT_MISSING'):
            owner.guard_record(b'')

    def test_cleanup_only_exact_matching_invocation(self):
        ready=json.dumps({'stage':'NATIVE_GUARD_READY','invocation_id':'a'*32}).encode()
        active={'Id':owner.UNIT,'LoadState':'loaded','ActiveState':'active','MainPID':'2','InvocationID':'b'*32}
        with patch.object(owner,'unit',return_value=active),patch.object(owner.subprocess,'run')as stop:
            with self.assertRaisesRegex(RuntimeError,'OWNED_CLOSURE_UNCONFIRMED'):owner.stop_owned(ready)
            stop.assert_not_called()
        with patch.object(owner,'unit',side_effect=[{**active,'InvocationID':'a'*32},{'LoadState':'not-found'}]),patch.object(owner.subprocess,'run')as stop:
            stop.return_value.returncode=0;owner.stop_owned(ready)
            self.assertEqual(stop.call_args.args[0],['/usr/bin/systemctl','stop',owner.UNIT])

    def test_original_bundle_not_mutated_or_rerun(self):
        source=SCRIPT.read_text()
        for bad in ('control.py','os.utime(','rmtree(','reset-failed','daemon-reload','systemctl restart'):
            self.assertNotIn(bad,source)
        self.assertIn('ATTEMPT_OR_CODE_ALREADY_EXISTS_NO_RETRY',source)
        self.assertIn('OROBOT_ALREADY_RESERVED_STOP',source)
        self.assertIn("'historical_receipts_rewritten':False",source)
        self.assertNotIn("'orobot']",repr(owner.COMMAND))

    def test_synthetic_workload_uses_existing_functions_without_old_watchdog(self):
        text=owner.FILES['native_workload.py']
        self.assertIn('benchmark.vision()',text)
        self.assertNotIn('watchdog(',text)
        self.assertNotIn('benchmark.main(',text)

if __name__=='__main__':unittest.main(verbosity=2)
