"""Offline capability/negative-path tests. No DB, network or application imports."""
from pathlib import Path
import contextlib,copy,importlib.util,io,json,runpy,subprocess,sys,unittest
from unittest.mock import patch

HERE=Path(__file__).resolve().parent
r=runpy.run_path(str(HERE/'php_runtime_requirements.py'))
s=importlib.util.spec_from_file_location('probe',HERE/'vps-native-preflight.py')
p=importlib.util.module_from_spec(s);s.loader.exec_module(p)

def good():
    return {'extensions':[True]*len(r['REQUIRED_EXTENSIONS']),
        'finfo':True,'font':True,'process':True,'missing_extensions':[],
        'missing_functions':[],'missing_classes':[],'pdo_mysql_driver':True,
        'aes_256_gcm':True,'gd_png_jpeg_freetype':True,
        'disabled_functions':list(r['DISABLED_FUNCTIONS'])}

class RuntimeContractTests(unittest.TestCase):
    def test_ctype_and_xmlwriter_are_actual_required_feature_dependencies(self):
        self.assertIn('ctype',r['REQUIRED_EXTENSIONS'])
        self.assertIn('ctype_digit',r['REQUIRED_FUNCTIONS'])
        self.assertIn('XMLWriter',r['REQUIRED_CLASSES'])
        self.assertIn('xmlwriter',r['LOAD_ORDER'])

    def test_mysql_dependency_order_and_no_duplicate_modules(self):
        values=r['LOAD_ORDER']
        self.assertEqual(len(values),len(set(values)))
        self.assertLess(values.index('mysqlnd'),values.index('pdo_mysql'))
        self.assertLess(values.index('pdo'),values.index('pdo_mysql'))
        self.assertLess(values.index('libxml'),values.index('xmlwriter'))

    def test_complete_capabilities_pass(self):self.assertEqual(r['missing'](good()),{})

    def test_missing_ctype_function_fails_even_if_extension_claimed_loaded(self):
        value=good();value['missing_functions']=['ctype_digit']
        self.assertEqual(r['missing'](value)['missing_functions'],['ctype_digit'])

    def test_all_failures_are_reported_together(self):
        value=good();value.update(missing_extensions=['ctype','xmlwriter'],missing_functions=['ctype_digit'],missing_classes=['XMLWriter'],aes_256_gcm=False)
        missing=r['missing'](value)
        self.assertEqual(set(missing),{'missing_extensions','missing_functions','missing_classes','aes_256_gcm'})

    def test_incomplete_or_malformed_report_denied(self):
        for value in (None,{},[],{'missing_functions':[]}):self.assertTrue(r['missing'](value))

    def test_disabled_transport_cannot_be_reenabled(self):
        value=good();value['disabled_functions'].remove('mail')
        self.assertIn('denied_transport_contract',r['missing'](value))
        self.assertFalse(set(r['DISABLED_FUNCTIONS'])&set(r['REQUIRED_FUNCTIONS']))

    def test_no_implicit_requirement_for_unrequested_vendor_features(self):
        for module in ('bcmath','SimpleXML','dom','xml','tokenizer'):
            self.assertIn(module,r['OPTIONAL_EXTENSIONS'])
            self.assertNotIn(module,r['REQUIRED_EXTENSIONS'])

    def test_metadata_probe_is_fixed_and_does_not_execute_application(self):
        text=r['probe_code']()
        for bad in ('getenv(', 'file_get_contents(', 'new PDO(', 'curl_exec(', 'include ', 'require ', 'mail('):self.assertNotIn(bad,text)
        self.assertIn('ctype_digit',text);self.assertIn('class_exists($v,false)',text)

    def test_builtin_modules_are_not_loaded_twice(self):
        bare={'version':80306,'extensions':list(r['LOAD_ORDER']),'dir':'/usr/lib/php/20230831'}
        with patch.object(p,'trusted',side_effect=Path),patch.object(p.Path,'is_dir',return_value=True),\
            patch.object(p.Path,'is_absolute',return_value=True),\
            patch.object(p,'bounded_command',side_effect=[json.dumps(bare),json.dumps(good())])as run:
            result=p.php_probe()
        self.assertEqual(result['explicit_modules'],[])
        self.assertFalse(any(v.startswith('extension=')for v in run.call_args_list[-1].args[0]))

    def test_missing_module_files_collect_capability_errors_before_any_attempt(self):
        bare={'version':80306,'extensions':['Core'],'dir':'/usr/lib/php/20230831'}
        value=good();value['missing_functions']=['ctype_digit'];value['missing_classes']=['XMLWriter']
        output=io.StringIO()
        with patch.object(p,'trusted',side_effect=Path),patch.object(p.Path,'is_dir',return_value=True),\
            patch.object(p.Path,'is_absolute',return_value=True),patch.object(p.Path,'is_file',return_value=False),\
            patch.object(p,'bounded_command',side_effect=[json.dumps(bare),json.dumps(value)]),contextlib.redirect_stdout(output):
            with self.assertRaisesRegex(RuntimeError,'PHP_NATIVE_EXTENSIONS_REQUIRED'):p.php_probe()
        report=json.loads(output.getvalue())
        self.assertEqual(report['missing']['missing_functions'],['ctype_digit'])
        self.assertEqual(report['missing']['missing_classes'],['XMLWriter'])
        self.assertFalse(report['services_started']);self.assertEqual(report['database_connections'],0)

    def test_exact_isolated_python_flags_import_shared_contract(self):
        result=subprocess.run([sys.executable,'-I','-S','-B','-c',
            'import runpy; r=runpy.run_path('+repr(str(HERE/'php_runtime_requirements.py'))+'); assert "ctype" in r["LOAD_ORDER"]; print("ISOLATED_CONTRACT_PASS")'],capture_output=True,text=True,timeout=10)
        self.assertEqual(result.returncode,0,result.stderr);self.assertEqual(result.stdout.strip(),'ISOLATED_CONTRACT_PASS')

    def test_real_local_php_n_capability_probe_no_database_no_network(self):
        php=Path('C:/xampp/php/php.exe')
        if sys.platform!='win32' or not php.is_file():self.skipTest('Local XAMPP runtime unavailable')
        base=json.loads(subprocess.run([str(php),'-n','-r',"echo json_encode(['extensions'=>get_loaded_extensions(),'dir'=>ini_get('extension_dir')]);"],capture_output=True,text=True,timeout=10,check=True).stdout)
        directory=php.parent/'ext'
        args=[str(php),'-n','-d','extension_dir='+str(directory)];loaded={v.lower()for v in base['extensions']}
        for name in r['LOAD_ORDER']:
            if name not in loaded:
                module=directory/('php_'+name+'.dll');self.assertTrue(module.is_file(),str(module))
                args+=['-d','extension='+str(module)]
        args+=['-d','disable_functions='+','.join(r['DISABLED_FUNCTIONS']),'-d','allow_url_fopen=0','-d','memory_limit=128M','-r',r['probe_code']()]
        result=subprocess.run(args,capture_output=True,text=True,timeout=15)
        self.assertEqual(result.returncode,0,result.stderr)
        self.assertTrue(result.stdout.lstrip().startswith('{'),result.stdout+result.stderr)
        self.assertEqual(r['missing'](json.loads(result.stdout)),{})

if __name__=='__main__':unittest.main(verbosity=2)
