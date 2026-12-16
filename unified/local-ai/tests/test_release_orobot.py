"""Offline runtime wiring checks. Never starts systemd, models or a socket."""
from pathlib import Path
import ast,errno,hashlib,json,os,runpy,subprocess,sys,unittest

ROOT=Path(__file__).resolve().parents[1]

class HostedRuntimeReview(unittest.TestCase):
    def setUp(self):self.w=runpy.run_path(str(ROOT/'release_orobot.py'),run_name='offline_hosted_runtime')
    def test_exact_isolated_invocation_and_source_compilation(self):
        self.assertTrue(sys.flags.isolated and sys.flags.no_site and sys.flags.dont_write_bytecode)
        ast.parse((ROOT/'release_orobot.py').read_bytes())
    def test_successful_native_guard_source_unchanged(self):
        raw=(ROOT/'native_job_guard.py').read_bytes()
        self.assertEqual(hashlib.sha256(raw).hexdigest(),self.w['GUARD_PIN'])
        self.assertIn("guard['linux_sampler']()",(ROOT/'release_orobot.py').read_text())
        self.assertIn("guard['require_sample'](sample(),'orobot',True)",(ROOT/'release_orobot.py').read_text())
        self.assertNotIn('heartbeat',(ROOT/'release_orobot.py').read_text().split('from pathlib',1)[1].lower())
    def test_kernel_denial_proof_never_accepts_refused_connection(self):
        class Socket:
            def __init__(self,code):self.code=code;self.addresses=[]
            def __enter__(self):return self
            def __exit__(self,*args):return False
            def settimeout(self,value):pass
            def connect_ex(self,address):self.addresses.append(address);return self.code
        original=self.w['outbound_connect_denied'].__globals__['socket']
        for code in (errno.EPERM,errno.EACCES,errno.ECONNREFUSED,0):
            wire=Socket(code)
            class Module:
                AF_INET=2;SOCK_STREAM=1
                @staticmethod
                def socket(*_):return wire
            self.w['outbound_connect_denied'].__globals__['socket']=Module
            if code in (errno.EPERM,errno.EACCES):self.w['outbound_connect_denied']()
            else:
                with self.assertRaisesRegex(RuntimeError,'OUTBOUND_CONNECT_FILTER_NOT_ENFORCED'):self.w['outbound_connect_denied']()
            self.assertEqual(wire.addresses,[('127.0.0.1',1)])
        self.w['outbound_connect_denied'].__globals__['socket']=original
    def test_php_and_python_use_same_fixed_server_arguments(self):
        php='C:/xampp/php/php.exe'if os.name=='nt'else '/usr/bin/php'
        source=ROOT.parent/'backend/services/local/HostedOroBotAdmission.php'
        p=subprocess.run([php,'-n','-r','require $argv[1]; echo json_encode(HostedOroBotAdmission::arguments(),JSON_THROW_ON_ERROR);',str(source)],capture_output=True,text=True,timeout=10,check=True)
        self.assertEqual(json.loads(p.stdout),self.w['arguments']())
    def test_reviewed_unit_preserves_limits_and_outbound_denial(self):
        text=(ROOT/'oroconnect-orobot.service.in').read_text()
        for item in ('DynamicUser=yes','CPUQuota=100%','CPUAffinity=0','MemoryMax=2G','MemorySwapMax=0','Restart=no',
            'KillMode=control-group','NoNewPrivileges=yes','RuntimeDirectoryPreserve=no','ProtectHome=yes',
            'SystemCallFilter=~@mount connect','SystemCallErrorNumber=EPERM','SystemCallArchitectures=native',
            'IPAddressDeny=any','IPAddressAllow=localhost','SocketBindAllow=ipv4:tcp:11434','-/var/lib/mysql','-/etc/oroconnect'):
            self.assertIn(item,text)
        self.assertIn('Environment=OROCONNECT_INSTALLED_MANIFEST_SHA256=cb259c364687b24edf81f4d7ed15700ba402c80f17fba9be859a0e4fd2e795fe',text)
        self.assertIn('Installation/start still require release authorization.',text)
        self.assertNotIn('Restart=always',text)
    def test_no_native_execution_on_offline_host(self):
        if sys.platform=='linux':self.skipTest('Do not invoke the native entry in offline Linux review')
        p=subprocess.run([sys.executable,'-I','-S','-B',str(ROOT/'release_orobot.py')],capture_output=True,text=True,timeout=5)
        self.assertEqual(p.returncode,1);self.assertIn('ISOLATED_UNPRIVILEGED_LINUX_REQUIRED',p.stdout)

if __name__=='__main__':unittest.main()
