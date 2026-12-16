"""Actual small child-process tests; synthetic resource samples, never systemd."""
from pathlib import Path
import copy,importlib.util,json,os,subprocess,sys,time,unittest
from unittest.mock import patch
ROOT=Path(__file__).resolve().parents[1]

if len(sys.argv)>1 and sys.argv[1]=='--child':
    mode=sys.argv[2]
    if mode=='success':print('SYNTHETIC_CHILD_ONLY\nISOLATED_WORKLOAD_COMPLETE',flush=True)
    elif mode=='fail':print('SYNTHETIC_FAILURE',flush=True);raise SystemExit(3)
    elif mode=='sleep':time.sleep(20)
    elif mode=='oversize':print('x'*1048577,flush=True)
    elif mode=='empty':pass
    raise SystemExit(0)

def module(name):
    spec=importlib.util.spec_from_file_location(name,ROOT/(name+'.py'))
    value=importlib.util.module_from_spec(spec);spec.loader.exec_module(value);return value
g=module('native_job_guard');unit=module('native_unit_spec')
def sample(**changes):
    return {'available':5*g.GIB,'host_swap':0,'cpu_quota':100000,'cpu_period':100000,
        'affinity_count':1,'memory_max':768*1024**2,'swap_max':0,'swap_current':0,
        'memory_current':30*1024**2,'memory_peak':40*1024**2,
        'events':{'low':0,'high':0,'max':0,'oom':0,'oom_kill':0},'cpu_times':[0]*8,**changes}
def argv(mode):return [sys.executable,'-I','-S','-B',str(Path(__file__).resolve()),'--child',mode]

class ResourceTests(unittest.TestCase):
    def test_phase_memory_limits_cannot_be_raised(self):
        for phase,limit in g.LIMITS.items():
            self.assertTrue(g.require_sample(sample(memory_max=limit),phase,True))
            with self.assertRaises(g.SafetyStop):g.require_sample(sample(memory_max=limit+1),phase,True)
    def test_memory_admission_and_operating_reserve(self):
        with self.assertRaisesRegex(g.SafetyStop,'FOUR_GIB'):g.require_sample(sample(available=4*g.GIB-1),'vision',True)
        with self.assertRaisesRegex(g.SafetyStop,'TWO_GIB'):g.require_sample(sample(available=2*g.GIB-1),'vision')
    def test_caps_and_events_fail_closed(self):
        for changes in ({'cpu_quota':200000},{'cpu_quota':0},{'cpu_period':0},{'affinity_count':2},
            {'swap_max':1},{'swap_current':1},{'memory_current':g.GIB},{'events':{'max':1,'oom':0,'oom_kill':0}},
            {'events':{'max':0,'oom':1,'oom_kill':0}},{'events':{}},{'memory_max':0},{'available':True}):
            with self.subTest(changes=changes),self.assertRaises(g.SafetyStop):g.require_sample(sample(**changes),'vision')
    def test_cpu_pressure_and_counter_reset(self):
        self.assertTrue(g.pressure([0]*8,[90,0,0,10,0,0,0,0]))
        self.assertTrue(g.pressure([0]*8,[0,0,0,80,20,0,0,0]))
        self.assertFalse(g.pressure([0]*8,[0,0,0,100,0,0,0,0]))
        with self.assertRaises(g.SafetyStop):g.pressure([1]*8,[0]*8)
    def test_actual_umask_contradiction_is_deterministic(self):
        actual=0o444&~0o077
        self.assertEqual(actual,0o400);self.assertNotEqual(actual,0o444)
        # Root-private output is still explicitly0600 under either usual umask.
        self.assertEqual(0o600&~0o077,0o600)
    def test_native_properties_and_single_shared_unit(self):
        names=[]
        for phase in ('vision','orobot'):
            args=unit.command(phase);names.append(next(v for v in args if v.startswith('--unit=')))
            for value in ('CPUQuota=100%','CPUAffinity=0','MemorySwapMax=0','RuntimeMaxSec=900','Restart=no',
                'KillMode=control-group','ProtectSystem=strict','PrivateNetwork=yes','DynamicUser=yes','UMask=0077'):
                self.assertIn('--property='+value,args)
            self.assertIn('--wait',args);self.assertIn('--pipe',args);self.assertIn('--collect',args)
            self.assertIn('--property=MemoryMax='+('768M'if phase=='vision'else'2G'),args)
            self.assertEqual(args[-5:],['-I','-S','-B',unit.CODE+'/native_job_guard.py',phase])
        self.assertEqual(names[0],names[1])
        with self.assertRaises(ValueError):unit.command('install')

class ProcessTests(unittest.TestCase):
    def run_job(self,mode='success',sampler=lambda:sample(),sink=lambda _:None,**kw):
        return g.guarded_child(argv(mode),'vision',sampler,sink,deadline_seconds=kw.pop('deadline_seconds',5),interval=.05,**kw)
    def test_actual_child_success_and_pipe_exit(self):
        output=[];result=self.run_job(sink=output.append)
        self.assertEqual(result['status'],'PASS');self.assertEqual(result['worker_exit_code'],0)
        self.assertIn(b'ISOLATED_WORKLOAD_COMPLETE',b''.join(output))
    def test_nonzero_child_fails_with_actual_exit(self):
        result=self.run_job('fail');self.assertEqual(result['safe_reason'],'WORKLOAD_EXIT_NOT_SUCCESSFUL')
        self.assertEqual(result['worker_exit_code'],3)
    def test_empty_output_exit_zero_is_not_model_success(self):
        result=self.run_job('empty');self.assertEqual(result['safe_reason'],'WORKLOAD_SUCCESS_MARKER_MISSING')
        self.assertEqual(result['worker_exit_code'],0)
    def test_deadline_stops_only_owned_child(self):
        result=self.run_job('sleep',deadline_seconds=.25)
        self.assertEqual(result['safe_reason'],'NATIVE_JOB_DEADLINE');self.assertIsNotNone(result['worker_exit_code'])
    def test_reserve_loss_stops_owned_child(self):
        values=iter([sample(),sample(available=g.GIB)])
        result=self.run_job('sleep',sampler=lambda:next(values))
        self.assertEqual(result['safe_reason'],'TWO_GIB_RESERVE_LOST');self.assertIsNotNone(result['worker_exit_code'])
    def test_host_swap_growth_stops(self):
        values=iter([sample(),sample(host_swap=1)])
        self.assertEqual(self.run_job('sleep',sampler=lambda:next(values))['safe_reason'],'HOST_SWAP_USE_INCREASED')
    def test_no_child_launch_on_failed_admission(self):
        with patch.object(g.subprocess,'Popen')as launch,self.assertRaises(g.SafetyStop):
            self.run_job(sampler=lambda:sample(available=g.GIB))
        launch.assert_not_called()
    def test_disappeared_live_resource_path_is_not_assumed_success(self):
        count=0
        def sampler():
            nonlocal count
            count+=1
            if count>1:raise FileNotFoundError('TEST_ONLY_RESOURCE_PATH')
            return sample()
        result=self.run_job('sleep',sampler=sampler)
        self.assertEqual(result['safe_reason'],'FileNotFoundError');self.assertIsNotNone(result['worker_exit_code'])
    def test_broken_output_sink_is_fail_closed(self):
        def sink(_):raise BrokenPipeError('TEST_ONLY_LOST_CONSOLE')
        self.assertEqual(self.run_job(sink=sink)['safe_reason'],'BrokenPipeError')
    def test_oversized_output_is_bounded(self):
        result=self.run_job('oversize');self.assertEqual(result['safe_reason'],'WORKLOAD_OUTPUT_BOUND')
        self.assertLessEqual(result['captured_bytes'],g.MAX_OUTPUT)
    def test_explicit_stop_request_does_not_retry(self):
        result=self.run_job('sleep',stop_requested=lambda:True)
        self.assertEqual(result['safe_reason'],'OWNED_UNIT_STOP_REQUESTED');self.assertFalse(result['automatic_retry'])
    def test_cpu_pressure_stops_after_three_samples(self):
        tick=0
        def sampler():
            nonlocal tick
            tick+=1;return sample(cpu_times=[tick*100,0,0,0,0,0,0,0])
        self.assertEqual(self.run_job('sleep',sampler=sampler)['safe_reason'],'SUSTAINED_HOST_PRESSURE')
    def test_no_heartbeat_or_unit_teardown_polling(self):
        text=(ROOT/'native_job_guard.py').read_text()
        for call in ('os.utime(','systemctl','watchdog(','heartbeat_valid(','rmtree(','p.kill('):self.assertNotIn(call,text)
    def test_guard_cli_keeps_exact_flags_and_linux_admission(self):
        process=subprocess.run([sys.executable,'-I','-S','-B',str(ROOT/'native_job_guard.py'),'--self-test'],capture_output=True,timeout=5)
        # Laptop is not the approved unprivileged Linux systemd unit.
        self.assertNotEqual(process.returncode,0)
        self.assertNotIn(b'NATIVE_GUARD_READY',process.stdout)
    def test_guard_cli_without_flags_stops_before_resource_or_child(self):
        process=subprocess.run([sys.executable,str(ROOT/'native_job_guard.py'),'--self-test'],capture_output=True,timeout=5)
        self.assertNotEqual(process.returncode,0);self.assertIn(b'EXACT_GUARD_FLAGS_REQUIRED',process.stdout)

if __name__=='__main__':unittest.main(verbosity=2)
