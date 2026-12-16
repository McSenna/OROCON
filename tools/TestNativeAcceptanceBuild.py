import json,os,unittest
from pathlib import Path
from unittest.mock import patch
import NativeAcceptanceBuild as b
class Safety(unittest.TestCase):
    def test_scope(self):
        b.validate_request('CONFIG-R1',':oroconnect-kyc-native:tasks',300,['--all'])
    def test_install_rejected(self):
        with self.assertRaises(ValueError):b.validate_request('CONFIG-R1',':app:installDebug',300,[])
    def test_timeout_ceiling(self):
        for bound in [0,1801,True]:
            with self.assertRaises(ValueError):b.validate_request('CONFIG-R1',':app:assembleDebug',bound,[])
    def test_label_traversal(self):
        with self.assertRaises(ValueError):b.validate_request('../old',':app:assembleDebug',300,[])
    def test_dangerous_extra(self):
        for option in ['--refresh-dependencies','--debug','clean','-Ievil']:
            with self.assertRaises(ValueError):b.validate_request('CONFIG-R1',':app:assembleDebug',300,[option])
    def test_secret_environment_excluded(self):
        with patch.dict(os.environ,{'AWS_SECRET_ACCESS_KEY':'fictional','COMPOSER_AUTH':'fictional','EXPO_PUBLIC_API_BASE_URL':'https://invalid.example'}):
            env=b.environment()
        self.assertNotIn('AWS_SECRET_ACCESS_KEY',env);self.assertNotIn('COMPOSER_AUTH',env);self.assertNotIn('EXPO_PUBLIC_API_BASE_URL',env)
    def test_writable_locations(self):
        env=b.environment()
        for key in ['TEMP','TMP','GRADLE_USER_HOME','ANDROID_USER_HOME','npm_config_cache','COMPOSER_HOME','COMPOSER_CACHE_DIR','EXPO_HOME']:
            self.assertTrue(Path(env[key]).resolve().is_relative_to(b.ROOT.resolve()),key)
    def test_legacy_android_preferences_removed(self):
        with patch.dict(os.environ,{'ANDROID_PREFS_ROOT':'C:/fictional-shared','ANDROID_SDK_HOME':'C:/fictional-shared'}):env=b.environment()
        self.assertNotIn('ANDROID_PREFS_ROOT',env);self.assertNotIn('ANDROID_SDK_HOME',env)
    def test_inherited_release_flags_removed(self):
        with patch.dict(os.environ,{'OROCONNECT_RELEASE_BUILD':'1','OROCONNECT_CLOUD_STAGING_BUILD':'1'}):env=b.environment()
        self.assertNotIn('OROCONNECT_RELEASE_BUILD',env);self.assertNotIn('OROCONNECT_CLOUD_STAGING_BUILD',env)
        self.assertEqual(env['OROCONNECT_KYC_DEVELOPMENT_BUILD'],'1')
    def test_no_shared_cache_reset(self):
        source=Path(b.__file__).read_text()
        self.assertNotIn('--clear',source);self.assertNotIn('taskkill',source);self.assertNotIn('rmtree',source)
if __name__=='__main__':
    result=unittest.TextTestRunner().run(unittest.defaultTestLoader.loadTestsFromTestCase(Safety))
    (b.REPORT/'BUILD-HARNESS-TESTS-FINAL.json').write_text(json.dumps({'checks':result.testsRun,'failures':len(result.failures),'errors':len(result.errors),'gradle_started':False},indent=2))
    raise SystemExit(not result.wasSuccessful())
