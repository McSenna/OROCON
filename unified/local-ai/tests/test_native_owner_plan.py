"""Review generated owner procedure without running its root main."""
from pathlib import Path
import hashlib,importlib.util,json,sys,unittest
from unittest.mock import patch
ROOT=Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location('owner_plan',ROOT/'native-supervision-review/owner_selftest.py')
owner=importlib.util.module_from_spec(spec);spec.loader.exec_module(owner)
class OwnerPlanTests(unittest.TestCase):
    def test_embedded_source_exact_and_native_caps(self):
        self.assertEqual(hashlib.sha256(owner.GUARD_SOURCE.encode()).hexdigest(),owner.GUARD_PIN)
        self.assertEqual(owner.GUARD_SOURCE,(ROOT/'native_job_guard.py').read_text())
        for value in ('CPUQuota=100%','MemoryMax=768M','MemorySwapMax=0','KillMode=control-group','RuntimeMaxSec=30','DynamicUser=yes','PrivateNetwork=yes','UMask=0077'):
            self.assertIn('--property='+value,owner.COMMAND)
        self.assertEqual(owner.COMMAND[-1],'--self-test');self.assertIn('--collect',owner.COMMAND)
    def test_laptop_cannot_reserve_or_launch(self):
        with patch.object(owner.sys,'platform','win32'),patch.object(owner.subprocess,'Popen')as run,patch.object(owner.Path,'mkdir')as mkdir,self.assertRaisesRegex(RuntimeError,'ROOT_HOST_LINUX'):
            owner.main()
        run.assert_not_called();mkdir.assert_not_called()
    def test_actual_exit_zero_empty_output_is_not_accepted(self):
        with self.assertRaisesRegex(RuntimeError,'RECEIPT_MISSING'):owner.guard_record(b'')
    def test_duplicate_native_results_rejected(self):
        line=json.dumps({'schema':'oroconnect.native-job.v1'}).encode()+b'\n'
        with self.assertRaisesRegex(RuntimeError,'RECEIPT_MISSING'):owner.guard_record(line+line)
    def test_closed_metadata_semantics(self):
        self.assertTrue(owner.closed({'LoadState':'not-found'}))
        self.assertFalse(owner.closed({'LoadState':'loaded','ActiveState':'active','MainPID':'42'}))
        with self.assertRaisesRegex(RuntimeError,'CGROUP_IDENTITY'):
            owner.closed({'LoadState':'loaded','ActiveState':'inactive','MainPID':'0','ControlGroup':'/system.slice/apache2.service'})
    def test_receipts_only_new_directory_and_old_orobot_remains_unconsumed(self):
        source=(ROOT/'native-selftest-owner.py.in').read_text()
        self.assertEqual(source.count('exclusive(STATE/'),3)
        self.assertIn('OROBOT_ALREADY_RESERVED_STOP',source)
        for action in ('reset-failed','daemon-reload','systemctl restart','chmod(','os.kill(','rmtree('):self.assertNotIn(action,source)
        self.assertIn("'orobot_attempt_consumed':False",source)
if __name__=='__main__':unittest.main(verbosity=2)
