"""Synthetic offline unit tests. Never starts Gradle, a service or a device."""
import importlib.util,json,os,sys,tempfile,unittest,subprocess,zipfile
from pathlib import Path
from unittest.mock import patch
import PrivateBuild as b

ROOT=Path(__file__).resolve().parents[2]
spec=importlib.util.spec_from_file_location('handoff_source_renderer',ROOT/'tools/MakeApkHandoff.py')
g=importlib.util.module_from_spec(spec);sys.path.insert(0,str(ROOT/'tools'));spec.loader.exec_module(g)
REPORT=ROOT/'reports/module01b-apk-completion'
class Safety(unittest.TestCase):
    def good(self):return {'total_physical_bytes':8*b.GIB,'available_physical_bytes':3*b.GIB,'available_commit_bytes':4*b.GIB,'cpu_count':2}
    def test_admission_boundary(self):self.assertTrue(b.admission(self.good(),12*b.GIB)['admitted'])
    def test_memory_boundary(self):
        m=self.good();m['available_physical_bytes']-=1;self.assertFalse(b.admission(m,12*b.GIB)['admitted'])
    def test_commit_boundary(self):
        m=self.good();m['available_commit_bytes']-=1;self.assertFalse(b.admission(m,12*b.GIB)['admitted'])
    def test_disk_boundary(self):self.assertFalse(b.admission(self.good(),12*b.GIB-1)['admitted'])
    def test_cpu_boundary(self):
        m=self.good();m['cpu_count']=1;self.assertFalse(b.admission(m,12*b.GIB)['admitted'])
    def test_current_measurement_refused(self):
        v=json.loads((REPORT/'RESOURCE-SETTLED.json').read_text());m=b.memory();m['available_physical_bytes']=v['native_memory_disk']['available_physical_bytes'];self.assertFalse(b.admission(m,12*b.GIB)['admitted'])
    def test_admission_starts_nothing(self):self.assertFalse(b.admission(self.good(),12*b.GIB)['gradle_started'])
    def test_traversal_and_aliases(self):
        for n in ['../x','/x','C:/x','x\\y','x//y','x/./y','x/../y','x/','x/CON','aux.txt','x/name.','x/name ','x/*']:
            self.assertFalse(b.safe_member(n),n)
    def test_normal_paths(self):self.assertTrue(b.safe_member('node_modules/@expo/package/file.ts'))
    def test_shell_metacharacters_rejected(self):
        for s in ['&','|','>','<','^','%','!','\n']:
            with self.assertRaises(AssertionError):b.paths('C:/fictional'+s+'build')
    def test_no_install_or_release_stages(self):
        self.assertEqual(set(b.STAGES),{'java','dev-menu','assemble'})
        for task,bound,prior in b.STAGES.values():self.assertNotIn('install',task);self.assertNotIn('Release',task)
    def test_stage_order(self):self.assertEqual(b.STAGES['dev-menu'][2],'java');self.assertEqual(b.STAGES['assemble'][2],'dev-menu')
    def test_explicit_bounds(self):self.assertEqual([r[1] for r in b.STAGES.values()],[1800,1800,5400])
    def test_command_retains_one_worker_and_no_reset(self):
        for s in b.STAGES:
            cmd=b.command(s,Path('C:/fictional/host'),Path('C:/fictional/private'))
            self.assertIn('--max-workers=1',cmd);self.assertIn('--no-parallel',cmd)
            for token in ['--clear','--refresh-dependencies','--debug','clean','--scan']:self.assertNotIn(token,cmd)
    def test_exclusive_receipts(self):
        with tempfile.TemporaryDirectory(prefix='apk-harness-',dir=ROOT/'.build') as d:
            p=Path(d)/'ATTEMPT.json';self.assertTrue(p.resolve().is_relative_to((ROOT/'.build').resolve()))
            b.write(p,{'synthetic':True})
            with self.assertRaises(FileExistsError):b.write(p,{'synthetic':False})
            self.assertTrue(json.loads(p.read_text())['synthetic'])
    def test_properties_renderer(self):
        old=(g.SOURCE/'android/gradle.properties').read_bytes();s=g.properties(old).decode()
        for v in ['org.gradle.jvmargs=-Xmx1024m -XX:MaxMetaspaceSize=384m','org.gradle.workers.max=1','org.gradle.parallel=false','kotlin.compiler.execution.strategy=in-process','kotlin.incremental=true','org.gradle.java.installations.auto-download=false']:
            self.assertIn(v,s)
        self.assertEqual(s.count('org.gradle.workers.max='),1)
    def test_renderer_keeps_framework_profile(self):
        s=g.properties((g.SOURCE/'android/gradle.properties').read_bytes()).decode()
        for v in ['android.kotlinVersion=2.2.21','newArchEnabled=true','hermesEnabled=true','android.builder.sdkDownload=false']:self.assertIn(v,s)
    def test_duplicate_property_refused(self):
        with self.assertRaises(AssertionError):g.properties(b'org.gradle.workers.max=1\norg.gradle.workers.max=2\n')
    def test_config_renderer_retains_genuine_deny(self):
        s=g.config((g.SOURCE/'app.config.js').read_bytes()).decode()
        self.assertIn('genuineBiometricCallsAuthorized: false',s);self.assertIn(g.API,s);self.assertIn('com.oroconnect.mobile.kycdev',s)
    def test_config_refuses_unexpected_source(self):
        with self.assertRaises(AssertionError):g.config(b'fictional config')
    def test_environment_no_secrets_release_or_lan(self):
        with tempfile.TemporaryDirectory(prefix='apk-harness-',dir=ROOT/'.build') as d:
            self.assertTrue(Path(d).resolve().is_relative_to((ROOT/'.build').resolve()))
            with patch.dict(os.environ,{'AWS_SECRET_ACCESS_KEY':'fictional','COMPOSER_AUTH':'fictional','OROCONNECT_RELEASE_BUILD':'1','EXPO_PUBLIC_API_BASE_URL':'https://oroconnect.tech/api/index.php','NODE_OPTIONS':'fictional'}):e=b.env(Path(d),Path('C:/Jdk17'),Path('C:/Sdk'))
            for k in ['AWS_SECRET_ACCESS_KEY','COMPOSER_AUTH','OROCONNECT_RELEASE_BUILD','NODE_OPTIONS']:self.assertNotIn(k,e)
            self.assertEqual(e['EXPO_PUBLIC_API_BASE_URL'],g.API);self.assertEqual(e['EXPO_PUBLIC_MODULE01B_SYNTHETIC_CAPTURE'],'0')
            for k in ['TEMP','TMP','ANDROID_USER_HOME','GRADLE_USER_HOME','EXPO_HOME','NODE_COMPILE_CACHE','npm_config_cache']:self.assertTrue(Path(e[k]).resolve().is_relative_to(Path(d).resolve()))
    def test_no_force_kill_or_provider_client(self):
        s=Path(b.__file__).read_text();self.assertNotIn('taskkill',s);self.assertNotIn('boto3',s);self.assertNotIn('rekognition.',s)
    def test_prepared_copy_retains_every_source_guard(self):
        s=Path(b.__file__).read_text();self.assertIn("controls={n:row['sha256'] for n,row in index.items()}",s)
        self.assertIn("'PRIOR_STAGE_NOT_VERIFIED'",s);self.assertIn("'BUILD_CONTROL_CHANGED'",s)
    def test_npm_javascript_build_directories_preserved(self):
        s=(ROOT/'tools/CompleteApkHandoff.py').read_text()
        self.assertIn("p.parent.name in {'android','ReactAndroid'}",s)
        self.assertIn("expo['main']",s);self.assertIn("expo['types']",s)
    def test_exit_and_success_required_before_apk_verification(self):
        s=Path(b.__file__).read_text();self.assertIn("r['build_successful'] and r['exit_code']==0 and not r['timed_out'] and not r['interrupted']",s)
    def test_optimized_python_refused_before_execution(self):
        r=subprocess.run([sys.executable,'-O',str(Path(b.__file__)),'check','--workspace',str(ROOT),'--manifest-sha256','0'*64],capture_output=True,text=True,timeout=20)
        self.assertNotEqual(r.returncode,0);self.assertIn('OPTIMIZED_PYTHON_REFUSED_GUARDS_REQUIRED',r.stderr)
    def test_inode_guard_uses_same_authoritative_api(self):
        s=(ROOT/'tools/CompleteApkHandoff.py').read_text()
        self.assertIn('identity_before=p.stat()',s);self.assertIn('identity_before.st_ino',s);self.assertIn('identity_after.st_ino',s)
        p=Path(b.__file__);before=p.stat();p.read_bytes();after=p.stat()
        self.assertEqual((before.st_ino,before.st_size,before.st_mtime_ns),(after.st_ino,after.st_size,after.st_mtime_ns))
    def test_actual_archive_config_and_plain_file_paths(self):
        spec=importlib.util.spec_from_file_location('small_archive_test',ROOT/'tools/CompleteApkHandoff.py');m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
        names=['app.config.js','metro.config.js','android/gradle.properties','android/gradle/wrapper/gradle-wrapper.properties','node_modules/expo/src/Expo.ts','node_modules/expo/build/Expo.d.ts','node_modules/expo-dev-menu/build/DevMenu.js']
        items=[(g.SOURCE/n,(g.SOURCE/n).stat()) for n in names]
        with tempfile.TemporaryDirectory(prefix='apk-archive-test-',dir=ROOT/'.build') as d:
            folder=Path(d);self.assertTrue(folder.resolve().is_relative_to((ROOT/'.build').resolve()));(folder/'handoff').mkdir()
            with zipfile.ZipFile(folder/'handoff/sources.zip','x') as z:z.writestr('SYNTHETIC.txt','synthetic archive test only')
            (folder/'GRADLE-DISTRIBUTION-PIN.json').write_text(json.dumps({'sha256':'a'*64}))
            def save(name,value):
                with (folder/name).open('x',encoding='utf-8') as f:json.dump(value,f)
            def read(name):return json.loads((folder/name).read_text(encoding='utf-8'))
            with patch.object(m,'REPORT',folder),patch.object(m,'inventory',return_value=items),patch.object(m,'save',save),patch.object(m,'read',read):m.main()
            result=read('HANDOFF-ARCHIVE.json');self.assertEqual(result['entries'],7);self.assertFalse(result['gradle_started'])
            with zipfile.ZipFile(folder/'handoff/sources.payload.zip') as z:
                self.assertIsNone(z.testzip());self.assertIn('apiBase',z.read('app.config.js').decode())
if __name__=='__main__':
    r=unittest.TextTestRunner().run(unittest.defaultTestLoader.loadTestsFromTestCase(Safety))
    with (REPORT/'HARNESS-TESTS-FINAL-R4.json').open('x') as f:json.dump({'tests':r.testsRun,'failures':len(r.failures),'errors':len(r.errors),'gradle_started':False,'provider_calls':0,'device_operations':0},f,indent=2)
    raise SystemExit(not r.wasSuccessful())
