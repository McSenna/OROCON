"""Offline kernel-table fixtures only; no socket binds, processes or VPS calls."""
from pathlib import Path
import errno,importlib.util,unittest
s=importlib.util.spec_from_file_location('closure',Path(__file__).with_name('listener_check.py'))
m=importlib.util.module_from_spec(s);s.loader.exec_module(m)
HEADER=' sl local_address rem_address st tx_queue rx_queue tr tm->when retrnsmt uid timeout inode\n'

def reader(states):
    return lambda name:HEADER+(''.join('0: 0100007F:8493 0100007F:1234 '+v+' 0:0 0:0 0 0 0 0\n'for v in states)if name.endswith('/tcp')else'')
def busy(port):raise OSError(errno.EADDRINUSE,'synthetic')

class ClosureTests(unittest.TestCase):
    def test_empty_tables_and_bind_success_pass(self):self.assertTrue(m.closed_port_check(33939,lambda p:None,reader([]))['closed'])
    def test_busy_without_kernel_state_is_not_accepted(self):self.assertFalse(m.closed_port_check(33939,busy,reader([]))['closed'])
    def test_time_wait_only_is_not_a_live_listener(self):
        value=m.closed_port_check(33939,busy,reader(['06']))
        self.assertTrue(value['closed']);self.assertEqual(value['reason'],'TIME_WAIT_ONLY_NO_LISTENER')
    def test_listen_and_established_or_other_states_deny(self):
        for state in ('0A','01','08','04','05'):
            self.assertFalse(m.closed_port_check(33939,busy,reader([state]))['closed'])
    def test_mixed_time_wait_and_listener_deny(self):self.assertFalse(m.closed_port_check(33939,busy,reader(['06','0A']))['closed'])
    def test_other_bind_errors_deny_even_with_time_wait(self):
        def denied(port):raise OSError(errno.EACCES,'synthetic')
        self.assertFalse(m.closed_port_check(33939,denied,reader(['06']))['closed'])
    def test_malformed_and_missing_metadata_fail_closed(self):
        for text in ('',HEADER+'invalid\n',HEADER+'0: MALFORMED A 06 0 0 0 0 0 0\n'):
            with self.assertRaises(RuntimeError):m.closed_port_check(33939,lambda p:None,lambda n:text)
    def test_other_ports_are_not_treated_as_target(self):self.assertEqual(m.tcp_port_states(33965,reader(['0A'])),[])
    def test_invalid_port_denied(self):
        for port in (True,3306,'33939',70000):
            if port==3306:continue
            with self.assertRaises(RuntimeError):m.tcp_port_states(port,reader([]))

if __name__=='__main__':unittest.main(verbosity=2)
