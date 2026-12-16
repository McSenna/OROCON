"""Offline tests of the derived r2 harness; no Linux/SQL/network launch."""
from pathlib import Path
from types import SimpleNamespace
from unittest.mock import patch
import hashlib,importlib.util,json,stat,subprocess,sys,tarfile,unittest

ROOT=Path(__file__).resolve().parents[2]
REVIEW=ROOT/'docs/verification/linux-native-campaign-correction-20261207-r2'
SOURCE=REVIEW/'source'
HERE=SOURCE/'tools/linux-native'


def module(name):
    spec=importlib.util.spec_from_file_location('correction_'+name,HERE/(name+'.py'))
    m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m);return m


c=module('common');owner=module('owner');plan=c.load('plan')


class Receipts:
    values={};unsafe=False
    def __init__(self,path):self.path=str(path)
    def __truediv__(self,name):return type(self)(self.path+'/'+name)
    def __eq__(self,other):return isinstance(other,type(self))and self.path==other.path
    def resolve(self):return self
    def lstat(self):return SimpleNamespace(st_mode=(stat.S_IFREG|0o600)if self.path.endswith('.json')else(stat.S_IFDIR|(0o755 if self.unsafe else 0o700)),st_uid=0,st_nlink=1,st_size=4000)
    def read_bytes(self):return json.dumps(self.values[self.path.rsplit('/',1)[1]]).encode()


class CorrectionTests(unittest.TestCase):
    def setUp(self):
        Receipts.unsafe=False
        Receipts.values={'ATTEMPT.json':{'lab_id':'bd5edeba48af9be2',
            'source_pin':'46fbabd9113904c18b258ba862b9009b63183b0f295a613f3b789767ecbff107',
            'diagnostic_source_sha256':'6ef0dacd374666ea95fe253226d315f780487ab330723b894f9b2f3d055ae3f3'},
            'RESULT.json':{'lab_id':'bd5edeba48af9be2','status':'PASS','supervisor_exit_code':0,
                'unit_closed':True,'runtime_absent':True,'production_service_generations_unchanged':True,
                'worker':[{'status':'STARTUP_ADMISSION_PASS_NO_DATABASE_NO_HTTP','database_started':False,
                    'http_started':False,'models_executed':0,'protected_path_readability':{path:False for path in
                    ('/var/lib/mysql','/run/mysqld','/etc/mysql','/var/www','/etc/oroconnect','/root')}}]},
            'PRODUCTION-BEFORE.json':[{'Id':'synthetic-fixture-only','InvocationID':'a'*32}],
            'PRODUCTION-AFTER.json':[{'Id':'synthetic-fixture-only','InvocationID':'a'*32}]}

    def reconcile(self):
        with patch.object(owner,'Path',Receipts):return owner.reconciled_startup()

    def test_reconciled_pass_is_accepted_without_inventing_old_shell_exit(self):
        self.assertEqual(self.reconcile()['status'],'SAVED_STARTUP_PASS_RECONCILED')
        self.assertEqual(self.reconcile()['original_shell_exit'],'UNVERIFIED_TRUNCATED_MARKER')

    def test_wrong_lab_or_source_is_rejected(self):
        for key in ('lab_id','source_pin','diagnostic_source_sha256'):
            old=Receipts.values['ATTEMPT.json'][key];Receipts.values['ATTEMPT.json'][key]='wrong'
            with self.assertRaisesRegex(RuntimeError,'BINDING_STOP'):self.reconcile()
            Receipts.values['ATTEMPT.json'][key]=old

    def test_failed_or_incomplete_startup_cannot_admit_database(self):
        for key,value in [('status','STOP'),('supervisor_exit_code',1),('supervisor_exit_code',False),
            ('unit_closed',False),('runtime_absent',False),('production_service_generations_unchanged',False)]:
            old=Receipts.values['RESULT.json'][key];Receipts.values['RESULT.json'][key]=value
            with self.assertRaisesRegex(RuntimeError,'RESULT_STOP'):self.reconcile()
            Receipts.values['RESULT.json'][key]=old

    def test_exposed_protected_path_or_changed_production_rejected(self):
        paths=Receipts.values['RESULT.json']['worker'][0]['protected_path_readability']
        paths['/etc/mysql']=True
        with self.assertRaises(RuntimeError):self.reconcile()
        paths['/etc/mysql']=False
        Receipts.values['PRODUCTION-AFTER.json'][0]['InvocationID']='b'*32
        with self.assertRaisesRegex(RuntimeError,'PRODUCTION_METADATA_STOP'):self.reconcile()

    def test_unsafe_receipt_directory_permissions_rejected(self):
        Receipts.unsafe=True
        with self.assertRaisesRegex(RuntimeError,'CUSTODY_STOP'):self.reconcile()

    def test_valid_failure_survives_short_lived_unit_poll_miss_as_observation_only(self):
        raw={'safe_reason':'OWN_CGROUP_REQUIRED','phase':'NAMESPACE_AND_CUSTODY','unit_invocation_id':'d'*32}
        event=owner.startup_events('NATIVE_LINUX_GUARD_STOP '+json.dumps(raw)+'\n')[0]
        self.assertEqual(event['safe_reason'],'OWN_CGROUP_REQUIRED')
        self.assertEqual(event['observed_worker_invocation_id'],'d'*32)
        self.assertNotIn('InvocationID',event) # Not fabricated systemctl UNIT.json.

    def test_unsafe_messages_and_invocations_are_not_saved(self):
        raw={'safe_reason':'FICTIONAL_SECRET_VALUE','phase':'PRIVATE_CONTENT','unit_invocation_id':'PRIVATE_CONTENT'}
        event=owner.startup_events('NATIVE_LINUX_GUARD_STOP '+json.dumps(raw))[0]
        self.assertEqual(event['safe_reason'],'UNRECOGNIZED_FAILURE_REDACTED')
        self.assertEqual(event['phase'],'UNKNOWN_PHASE')
        self.assertIsNone(event['observed_worker_invocation_id'])
        self.assertNotIn('PRIVATE_CONTENT',json.dumps(event))

    def test_known_driver_code_survives_unknown_sensitive_exception_is_redacted(self):
        self.assertEqual(c.failure(RuntimeError('BOOTSTRAP_DATABASE_IDENTITY_STOP'))['safe_reason'],'BOOTSTRAP_DATABASE_IDENTITY_STOP')
        for error in (RuntimeError('FICTIONAL_PASSWORD_123'),ValueError('FICTIONAL_PASSWORD_123')):
            self.assertNotIn('FICTIONAL_PASSWORD_123',json.dumps(c.failure(error)))

    def test_fresh_unit_runtime_evidence_and_original_resource_limits(self):
        self.assertEqual(c.UNIT,plan.UNIT)
        self.assertNotEqual(c.UNIT,'oroconnect-unified-acceptance.service')
        self.assertEqual(owner.EVIDENCE.as_posix(),'/root/oroconnect-unified-acceptance-20261207-r2')
        self.assertEqual(plan.runtime('a'*16),'/run/oroconnect-unified-acceptance-r2-'+'a'*16)
        original_spec=importlib.util.spec_from_file_location('original_plan',ROOT/'tools/native_linux_plan.py')
        original=importlib.util.module_from_spec(original_spec);original_spec.loader.exec_module(original)
        props=plan.properties('a'*16);before=original.properties('a'*16)
        self.assertEqual([x for x in props if not x.startswith(('WorkingDirectory=','RuntimeDirectory='))],
            [x for x in before if not x.startswith(('WorkingDirectory=','RuntimeDirectory='))])
        self.assertIn('RuntimeDirectoryPreserve=yes',props)

    def test_thin_archive_has_only_five_harness_changes_and_full_manifest(self):
        expected={'tools/linux-native/'+x+'.py'for x in ('common','driver','guard','owner')}|{'tools/native_linux_plan.py','LINUX-SHA256SUMS.txt'}
        with tarfile.open(REVIEW/'HARNESS-CORRECTION.tar')as archive:
            self.assertEqual(set(archive.getnames()),expected)
            self.assertTrue(all(x.isfile()for x in archive.getmembers()))
        self.assertLess((REVIEW/'HARNESS-CORRECTION.tar').stat().st_size,262144)

    def test_all_source_leaves_hash_and_backend_are_unchanged(self):
        old={name:pin for pin,name in (line.split('  ',1)for line in(REVIEW/'ORIGINAL-LINUX-SHA256SUMS.txt').read_text().splitlines())}
        changed=[]
        for line in(REVIEW/'LINUX-SHA256SUMS.txt').read_text().splitlines():
            pin,name=line.split('  ',1)
            self.assertEqual(hashlib.sha256((SOURCE/name).read_bytes()).hexdigest(),pin)
            if pin!=old[name]:changed.append(name)
        self.assertEqual(len(old),1180);self.assertEqual(len(changed),5)
        self.assertFalse(any(name.startswith('backend/')for name in changed))

    def test_exact_isolated_flags_stop_corrected_entrypoints_before_effects_on_windows(self):
        if sys.platform=='linux':self.skipTest('Windows negative admission')
        for name in ('owner','guard','driver'):
            run=subprocess.run([sys.executable,'-I','-S','-B',str(HERE/(name+'.py'))],capture_output=True,text=True,timeout=15)
            self.assertEqual(run.returncode,1,run.stdout+run.stderr)
            self.assertNotIn('PASS',run.stdout)


if __name__=='__main__':unittest.main(verbosity=2)
