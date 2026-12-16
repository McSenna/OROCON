"""Offline synthetic policy tests. No MariaDB/systemd/network execution."""
from pathlib import Path
from types import SimpleNamespace
from unittest.mock import patch
import ast,importlib.util,json,subprocess,sys,tempfile,unittest
HERE=Path(__file__).resolve().parent
def module(name):
    spec=importlib.util.spec_from_file_location('test_linux_'+name,HERE/(name+'.py'))
    value=importlib.util.module_from_spec(spec);spec.loader.exec_module(value);return value
c=module('common');owner=module('owner');plan=c.load('plan')

class FakePath:
    values={}
    def __init__(self,name):self.name=str(name)
    def __truediv__(self,name):return FakePath(self.name+'/'+name)
    def read_text(self):return self.values[self.name]

class HarnessTests(unittest.TestCase):
    def resources(self,change=None,available=7*c.GIB,affinity=1):
        base='/sys/fs/cgroup/system.slice/'+c.UNIT+'/'
        files={'cpu.max':'100000 100000','memory.max':str(2*c.GIB),'memory.swap.max':'0',
            'memory.swap.current':'0','memory.current':'100','memory.peak':'200',
            'memory.events':'max 0\noom 0\noom_kill 0'}
        files.update(change or{});FakePath.values={base+k:v for k,v in files.items()}
        FakePath.values['/proc/stat']='cpu 1 1 1 1 1 1 1 1\n'
        with patch.object(c,'Path',FakePath),patch.object(c,'memory',return_value=(available,0)),\
            patch.object(c.os,'sched_getaffinity',return_value=set(range(affinity)),create=True):return c.resources(True)

    def test_positive_resource_policy_is_metadata_only(self):
        self.assertEqual(self.resources()['memory_peak'],200)

    def test_memory_limits_swap_and_oom_never_relaxed(self):
        for change in [{'memory.max':str(3*c.GIB)},{'memory.swap.max':'1'},
            {'memory.swap.current':'1'},{'memory.events':'max 0\noom 1\noom_kill 0'},
            {'memory.events':'max 1\noom 0\noom_kill 0'}]:
            with self.assertRaises(RuntimeError):self.resources(change)

    def test_admission_cpu_floor_stops(self):
        with self.assertRaises(RuntimeError):self.resources(available=4*c.GIB-1)
        with self.assertRaises(RuntimeError):self.resources(affinity=2)
        with self.assertRaises(RuntimeError):self.resources({'cpu.max':'200000 100000'})

    def test_sustained_pressure_input_and_counter_reset(self):
        self.assertTrue(c.hot([0]*8,[90,0,0,10,0,0,0,0]))
        self.assertFalse(c.hot([0]*8,[10,0,0,90,0,0,0,0]))
        with self.assertRaises(RuntimeError):c.hot([1]*8,[0]*8)

    def test_pid_reuse_and_generation_changes_are_not_owned(self):
        p=SimpleNamespace(pid=123,poll=lambda:None)
        with patch.object(c,'proc_identity',return_value={'start':2}):
            self.assertFalse(c.same_process(p,{'start':1}))
            self.assertTrue(c.same_process(p,{'start':2}))
        p.poll=lambda:0
        with patch.object(c,'proc_identity',side_effect=AssertionError('closed process must not be signalled')):
            self.assertFalse(c.same_process(p,{'start':2}))

    def test_unit_closed_does_not_accept_running_main_or_stopping(self):
        self.assertTrue(c.unit_closed({'LoadState':'not-found'}))
        self.assertTrue(c.unit_closed({'ActiveState':'inactive','SubState':'dead','MainPID':'0'}))
        self.assertFalse(c.unit_closed({'ActiveState':'deactivating','SubState':'stop','MainPID':'12'}))

    def test_missing_driver_receipt_is_not_invented_or_a_closure_exception(self):
        with tempfile.TemporaryDirectory()as tmp:
            self.assertIsNone(owner.driver_receipt(Path(tmp)))
            (Path(tmp)/'RESULT.json').write_text('{"status":"FAIL_PRESERVE_STATE"}')
            self.assertEqual(owner.driver_receipt(Path(tmp))['status'],'FAIL_PRESERVE_STATE')

    def test_source_location_override_rejected(self):
        with self.assertRaises(RuntimeError):c.source_verified('a'*64)

    def test_low_memory_owner_probe_launches_nothing(self):
        with patch.object(owner.c,'memory',return_value=(3*c.GIB,0)),\
            patch.object(owner.c,'load')as load:
            with self.assertRaisesRegex(RuntimeError,'FOUR_GIB'):owner.platform_metadata()
        # Loading the side-effect-free approved probe is allowed, but no binary
        # invocation or SQL occurs because admission fails before those calls.
        self.assertEqual(load.call_count,1)

    def test_image_decoder_php_abi_mismatch_stops_before_database(self):
        probe=SimpleNamespace(BINS={},php_probe=lambda:{},trusted=lambda path:path)
        with patch.object(owner.c,'load',return_value=probe),patch.object(owner.c,'memory',return_value=(7*c.GIB,0)):
            with self.assertRaisesRegex(RuntimeError,'IMAGE_DECODER_PHP_ABI'):owner.platform_metadata()

    def test_unit_signal_rejects_changed_invocation(self):
        with patch.object(owner.c,'unit_state',return_value={'InvocationID':'b'*32}),patch.object(owner.subprocess,'run')as run:
            with self.assertRaises(RuntimeError):owner.signal_own('a'*32,'SIGTERM')
            run.assert_not_called()

    def test_handoff_requires_only_guard_remaining_before_chown(self):
        class Lab:
            def resolve(self):return self
            def lstat(self):return SimpleNamespace(st_mode=0o40700,st_uid=123)
        lab=Lab();events=[];state={'InvocationID':'a'*32,'MainPID':'12'}
        identity={'uid':123,'argv':[str(owner.c.ROOT/'tools/linux-native/guard.py')]}
        with patch.object(owner.c,'unit_state',return_value=state),patch.object(owner,'members',return_value=[12,13]),\
            patch.object(owner.os,'chown',create=True)as chown:
            with self.assertRaises(RuntimeError):owner.handoff('a'*32,lab)
            chown.assert_not_called()
        with patch.object(owner.c,'unit_state',return_value=state),patch.object(owner,'members',return_value=[12]),\
            patch.object(owner.c,'proc_identity',return_value=identity),\
            patch.object(owner.os,'chown',side_effect=lambda *args:events.append('chown'),create=True),\
            patch.object(owner.os,'chmod',side_effect=lambda *args:events.append('mode')),\
            patch.object(owner.c,'exclusive',side_effect=lambda *args:events.append('receipt')),\
            patch.object(owner,'signal_own',side_effect=lambda *args:events.append('ack')):
            owner.handoff('a'*32,lab)
        self.assertEqual(events,['chown','mode','receipt','ack'])

    def test_campaign_failed_initial_checkpoint_prevents_workflow(self):
        campaign=module('campaign');called=[]
        def check(ok,label):
            if not ok:raise RuntimeError('EXPECTED_STOP')
        scenario=SimpleNamespace(check=check,workflow=lambda *args:called.append(args))
        with self.assertRaisesRegex(RuntimeError,'EXPECTED_STOP'):
            campaign.run(lambda *args:json.dumps({'users':4,'registration_intakes':0}),None,scenario,None,{})
        self.assertEqual(called,[])

    def test_custody_handoff_precedes_dynamic_uid_release(self):
        text=(HERE/'owner.py').read_text();guard=(HERE/'guard.py').read_text()
        self.assertLess(text.index('os.chown(lab,0,0)'),text.index("signal_own(invocation,'SIGUSR1')"))
        self.assertIn('while not released:',guard)
        for name in ['driver.py','guard.py','owner.py']:
            value=(HERE/name).read_text();self.assertNotIn('.kill(',value);self.assertNotIn('shell=True',value)

    def test_exact_isolated_linux_entrypoints_stop_on_windows_before_actions(self):
        if sys.platform=='linux':self.skipTest('Windows negative admission fixture only')
        for name in ['owner.py','guard.py','driver.py']:
            p=subprocess.run([sys.executable,'-I','-S','-B',str(HERE/name)],capture_output=True,text=True,timeout=10)
            self.assertEqual(p.returncode,1,p.stdout+p.stderr)
            self.assertNotIn('PASS',p.stdout)

    def test_all_python_sources_syntax(self):
        for path in HERE.glob('*.py'):ast.parse(path.read_text(),filename=str(path))

if __name__=='__main__':unittest.main(verbosity=2)
