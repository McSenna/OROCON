"""Offline tests; no Gradle, application or database is started."""
import json,os,unittest
from unittest.mock import patch
import NativeAcceptanceChecks as c
class Checks(unittest.TestCase):
    def test_suite_selects_own_profile(self):
        e=c.suite_environment()
        self.assertNotIn('OROCONNECT_KYC_DEVELOPMENT_BUILD',e)
        self.assertNotIn('EAS_BUILD_PROFILE',e)
    def test_build_still_requires_private_profile(self):
        e=c.environment()
        self.assertEqual(e['OROCONNECT_KYC_DEVELOPMENT_BUILD'],'1')
        self.assertEqual(e['EAS_BUILD_PROFILE'],'kyc-development')
    def test_suite_still_excludes_inherited_secrets_and_production(self):
        with patch.dict(os.environ,{'AWS_SECRET_ACCESS_KEY':'fictional','OROCONNECT_RELEASE_BUILD':'1','EXPO_PUBLIC_API_BASE_URL':'https://invalid.example'}):
            e=c.suite_environment()
        for key in ['AWS_SECRET_ACCESS_KEY','OROCONNECT_RELEASE_BUILD','EXPO_PUBLIC_API_BASE_URL']:
            self.assertNotIn(key,e)
        self.assertEqual(e['EXPO_OFFLINE'],'1')
        self.assertTrue(e['TEMP'].startswith(str(c.ROOT)))
if __name__=='__main__':
    r=unittest.TextTestRunner().run(unittest.defaultTestLoader.loadTestsFromTestCase(Checks))
    with (c.REPORT/'CHECKS-HARNESS-TESTS.json').open('x') as f:json.dump({'checks':r.testsRun,'failures':len(r.failures),'errors':len(r.errors),'services_started':False},f,indent=2)
    raise SystemExit(not r.wasSuccessful())
