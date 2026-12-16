"""Offline synthetic metadata only; no Linux services or database operations."""
from pathlib import Path
import importlib.util,json,subprocess,sys,unittest
from unittest.mock import patch

SOURCE=Path(__file__).with_name('vps-native-preflight.py')
spec=importlib.util.spec_from_file_location('vps_native_probe',SOURCE)
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)

class ReadOnlyPlanTests(unittest.TestCase):
    def test_four_gib_boundary_preserves_stricter_vps_gate(self):
        for value,expected in [(512*1024**2,False),(4*m.GIB-1,False),(4*m.GIB,True)]:
            self.assertEqual(m.admission({'available_bytes':value}),expected)

    def test_memory_units_and_required_values(self):
        parsed=m.memory_values('MemAvailable: 4194304 kB\nSwapTotal: 2048 kB\nSwapFree: 1024 kB\n')
        self.assertEqual(parsed,{'available_bytes':4*m.GIB,'host_swap_used_bytes':1048576})
        for raw in ['MemAvailable: 1 MB','MemAvailable: -1 kB','SwapFree: 0 kB']:
            with self.assertRaises(RuntimeError):m.memory_values(raw)

    def test_cpu_pressure_and_counter_reset(self):
        self.assertEqual(m.pressure([0]*8,[10,0,10,80,0,0,0,0])['busy_fraction'],.2)
        with self.assertRaises(RuntimeError):m.pressure([1]*8,[0]*8)
        with self.assertRaises(RuntimeError):m.cpu_values('cpu bad data')

    def test_fixed_command_has_no_shell_or_inherited_secrets(self):
        result=subprocess.CompletedProcess(['fixed'],0,b'{}',b'')
        with patch.object(m.subprocess,'run',return_value=result)as run:
            self.assertEqual(m.bounded_command(['/usr/bin/php8.3','-n','-r','echo 1;']),'{}')
        call=run.call_args.kwargs
        self.assertNotIn('shell',call);self.assertEqual(call['timeout'],8)
        self.assertEqual(set(call['env']),{'PATH','LC_ALL','SYSTEMD_PAGER'})
        self.assertEqual(call['stdin'],subprocess.DEVNULL)

    def test_command_failures_and_output_bounds_stop(self):
        for code,out in [(1,b''),(0,b'x'*16385)]:
            with patch.object(m.subprocess,'run',return_value=subprocess.CompletedProcess([],code,out,b'')):
                with self.assertRaises(RuntimeError):m.bounded_command(['/usr/bin/fixed'])
        with patch.object(m.subprocess,'run',return_value=subprocess.CompletedProcess([],1,b'LoadState=not-found',b'')):
            self.assertEqual(m.bounded_command(['/usr/bin/systemctl','show'],allowed=(0,1)),'LoadState=not-found')

    def test_php_no_ini_and_explicit_dependency_order(self):
        bare={'version':80300,'extensions':['Core','openssl'],'dir':'/usr/lib/php/20230831'}
        ready={'extensions':[True]*len(m.REQUIRED),'finfo':True,'font':True,'process':True,
            'missing_extensions':[],'missing_functions':[],'missing_classes':[],
            'pdo_mysql_driver':True,'aes_256_gcm':True,'gd_png_jpeg_freetype':True,
            'disabled_functions':list(m.PHP_REQUIREMENTS['DISABLED_FUNCTIONS'])}
        with patch.object(m,'trusted',side_effect=Path),patch.object(m.Path,'is_dir',return_value=True),\
            patch.object(m.Path,'is_absolute',return_value=True),\
            patch.object(m.Path,'is_file',return_value=True),\
            patch.object(m,'bounded_command',side_effect=[json.dumps(bare),json.dumps(ready)])as run:
            result=m.php_probe()
        # Windows hosts validate the Linux metadata plan with synthetic paths;
        # this is not execution of a Linux binary or proof of its availability.
        args=[value.replace('\\','/')for value in run.call_args_list[1].args[0]]
        self.assertEqual(args[:2],['/usr/bin/php8.3','-n'])
        self.assertLess(args.index('extension=/usr/lib/php/20230831/mysqlnd.so'),args.index('extension=/usr/lib/php/20230831/pdo_mysql.so'))
        self.assertNotIn('extension=/usr/lib/php/20230831/openssl.so',args)
        self.assertIn('extension=/usr/lib/php/20230831/ctype.so',args)
        self.assertIn('extension=/usr/lib/php/20230831/xmlwriter.so',args)
        self.assertIn('disable_functions=mail,fsockopen,pfsockopen,stream_socket_client',args)
        self.assertTrue(result['ready']['finfo'])

    def test_php_unsupported_version_and_incomplete_modules_stop(self):
        with patch.object(m,'trusted',side_effect=Path),\
            patch.object(m,'bounded_command',return_value=json.dumps({'version':80100})):
            with self.assertRaisesRegex(RuntimeError,'VERSION'):m.php_probe()
        bare={'version':80300,'extensions':['Core','openssl'],'dir':'/usr/lib/php/20230831'}
        with patch.object(m,'trusted',side_effect=Path),patch.object(m.Path,'is_dir',return_value=True),\
            patch.object(m.Path,'is_absolute',return_value=True),\
            patch.object(m,'bounded_command',side_effect=[json.dumps(bare),'{}']):
            with self.assertRaisesRegex(RuntimeError,'EXTENSIONS'):m.php_probe()

    def test_exact_isolated_flags_entrypoint_rejects_extra_argument_no_effects(self):
        p=subprocess.run([sys.executable,'-I','-S','-B',str(SOURCE),'--not-authorized'],capture_output=True,text=True,timeout=10)
        self.assertEqual(p.returncode,1)
        result=json.loads(p.stdout)
        self.assertFalse(result['services_started']);self.assertFalse(result['attempt_consumed'])
        self.assertEqual(result['database_connections'],0);self.assertEqual(result['files_written'],0)

    def test_probe_has_no_service_or_sql_mutation_commands(self):
        source=SOURCE.read_text()
        for forbidden in ['systemctl start','systemctl stop','systemctl restart','apt-get','CREATE DATABASE','DROP DATABASE','smtp.gmail.com']:
            self.assertNotIn(forbidden,source)
        self.assertIn("'--no-defaults','--version'",source)

if __name__=='__main__':unittest.main(verbosity=2)
