"""Offline owned-process/receipt tests; no model, systemd, database or socket."""
from pathlib import Path
import contextlib,io,json,os,runpy,signal,tempfile,unittest
from unittest.mock import patch
ROOT=Path(__file__).resolve().parents[1]
class PressureDeferral(unittest.TestCase):
    def setUp(self):self.ns=runpy.run_path(str(ROOT/'release_orobot.py'),run_name='offline_pressure_test')
    def test_three_consecutive_hot_samples_pause_once(self):
        gate=self.ns['HostPressureGate']();events=[]
        for n in range(2):gate.observe(True,lambda:events.append('pause'),lambda:events.append('resume'))
        self.assertEqual(events,[])
        for n in range(8):gate.observe(True,lambda:events.append('pause'),lambda:events.append('resume'))
        self.assertEqual(events,['pause']);self.assertTrue(gate.paused)
    def test_six_quiet_samples_resume_existing_process_once(self):
        gate=self.ns['HostPressureGate']();events=[]
        for n in range(3):gate.observe(True,lambda:events.append('pause'),lambda:events.append('resume'))
        for n in range(5):gate.observe(False,lambda:events.append('pause'),lambda:events.append('resume'))
        self.assertEqual(events,['pause'])
        gate.observe(False,lambda:events.append('pause'),lambda:events.append('resume'))
        self.assertEqual(events,['pause','resume']);self.assertFalse(gate.paused)
    def test_intermittent_pressure_resets_quiet_period(self):
        gate=self.ns['HostPressureGate']();events=[]
        for hot in [True]*3+[False]*5+[True]+[False]*5:gate.observe(hot,lambda:events.append('pause'),lambda:events.append('resume'))
        self.assertEqual(events,['pause']);self.assertTrue(gate.paused)
    def test_pause_failure_does_not_claim_paused(self):
        gate=self.ns['HostPressureGate']()
        def fail():raise RuntimeError('SIGNAL_FAILED')
        with self.assertRaisesRegex(RuntimeError,'SIGNAL_FAILED'):
            for n in range(3):gate.observe(True,fail,lambda:None)
        self.assertFalse(gate.paused)
    def test_receipt_is_unavailable_while_paused_and_same_inode_returns(self):
        class Child:
            pid=12345
            def poll(self):return None
            def send_signal(self,value):self.sent.append(value)
        child=Child();child.sent=[]
        with tempfile.TemporaryDirectory()as tmp:
            r=Path(tmp);p=r/'ADMISSION.json';p.write_text(json.dumps({'guard_pid':os.getpid(),'server_pid':child.pid}));p.chmod(0o444)
            original=p.stat().st_ino;fn=self.ns['pressure_transition'];fn.__globals__['RUNTIME']=r
            # Windows lacks SIGSTOP/SIGCONT; inject only signal constants offline.
            real=fn.__globals__['signal']
            class Signals:SIGSTOP=19;SIGCONT=18
            fn.__globals__['signal']=Signals
            try:
                with patch.object(os,'getuid',return_value=p.stat().st_uid,create=True),contextlib.redirect_stdout(io.StringIO()):fn(child,True);self.assertFalse(p.exists());fn(child,False)
                self.assertEqual(p.stat().st_ino,original);self.assertEqual(child.sent,[19,18])
            finally:fn.__globals__['signal']=real;p.chmod(0o600)
    def test_wrong_pid_cannot_pause_any_process(self):
        class Child:
            pid=12345
            def poll(self):return None
            def send_signal(self,value):raise AssertionError('NO_SIGNAL_ALLOWED')
        with tempfile.TemporaryDirectory()as tmp:
            r=Path(tmp);p=r/'ADMISSION.json';p.write_text(json.dumps({'guard_pid':os.getpid(),'server_pid':999}));p.chmod(0o444)
            fn=self.ns['pressure_transition'];fn.__globals__['RUNTIME']=r
            try:
                with patch.object(os,'getuid',return_value=p.stat().st_uid,create=True),self.assertRaisesRegex(RuntimeError,'PRESSURE_PROCESS_CUSTODY_REQUIRED'):fn(Child(),True)
            finally:p.chmod(0o600)
    def test_hard_guards_and_no_restart_are_retained(self):
        s=(ROOT/'release_orobot.py').read_text()
        self.assertIn("guard['require_sample'](sample(),'orobot',True)",s)
        self.assertIn("current=guard['require_sample'](sample(),'orobot')",s)
        self.assertIn("raise RuntimeError('HOST_SWAP_USE_INCREASED')",s)
        self.assertEqual(s.count('subprocess.Popen('),1)
        self.assertIn('child.send_signal(signal.SIGCONT)\n            child.terminate()',s)
        self.assertIn('Restart=no',(ROOT/'oroconnect-orobot.service.in').read_text())
if __name__=='__main__':unittest.main()
