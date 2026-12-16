import json,unittest
from PrepareKycDesugaring import render,REPORT,COORDINATE
class Checks(unittest.TestCase):
    def source(self):return "android {\n defaultConfig { applicationId 'com.oroconnect.mobile.kycdev' }\n}\ndependencies {\n implementation 'SYNTHETIC-UNCHANGED'\n}\n"
    def test_required_flag(self):self.assertIn('coreLibraryDesugaringEnabled true',render(self.source()))
    def test_exact_pin(self):self.assertEqual(render(self.source()).count(COORDINATE),1)
    def test_unrelated_dependency_preserved(self):self.assertIn("implementation 'SYNTHETIC-UNCHANGED'",render(self.source()))
    def test_repeat_denied(self):
        with self.assertRaises(ValueError):render(render(self.source()))
    def test_production_denied(self):
        with self.assertRaises(ValueError):render(self.source().replace('com.oroconnect.mobile.kycdev','com.oroconnect.mobile'))
    def test_crlf_preserved(self):
        output=render(self.source().replace('\n','\r\n'));self.assertNotIn('\n',output.replace('\r\n',''))
if __name__=='__main__':
    r=unittest.TextTestRunner().run(unittest.defaultTestLoader.loadTestsFromTestCase(Checks))
    (REPORT/'DESUGAR-RENDER-TESTS.json').write_text(json.dumps({'checks':r.testsRun,'failures':len(r.failures),'errors':len(r.errors),'files_modified':0,'gradle_started':False},indent=2))
    raise SystemExit(not r.wasSuccessful())
