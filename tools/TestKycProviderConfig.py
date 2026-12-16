import json,unittest
from pathlib import Path
import ValidateKycProviderConfig as v
ROOT=Path(__file__).resolve().parents[1]
def synthetic():
    c=json.loads((ROOT/'configuration/provider-readiness.disabled.json').read_text())
    c.update({'mode':'genuine_development','region':'us-east-1','credential_source':'sdk_default_chain','start_role_arn':'arn:aws:iam::123456789012:role/SYNTHETIC-NOT-A-DEPLOYMENT','max_authorized_trials':1,'spend_cap_usd':'0.01','liveness_threshold':1,'face_threshold':1})
    for key in v.VERSIONS:c[key]='SYNTHETIC-NOT-APPROVED'
    for key in v.DIGESTS:c[key]='a'*64
    for key in v.APPROVALS:c[key]=True
    return c
class Checks(unittest.TestCase):
    def test_disabled_default(self):self.assertFalse(v.validate(json.loads((ROOT/'configuration/provider-readiness.disabled.json').read_text()))['offline_metadata_complete_for_separate_review'])
    def test_metadata_never_authorizes(self):
        r=v.validate(synthetic());self.assertTrue(r['offline_metadata_complete_for_separate_review']);self.assertFalse(r['genuine_processing_authorized']);self.assertFalse(r['automatic_approval']);self.assertEqual(r['network_calls'],0)
    def test_all_required_approvals(self):
        for key in v.APPROVALS:
            c=synthetic();c[key]=False;self.assertFalse(v.validate(c)['offline_metadata_complete_for_separate_review'])
    def test_unknown_secret_keys(self):
        c=synthetic();c['AWS_SECRET_ACCESS_KEY']='SYNTHETIC-DO-NOT-ECHO';r=v.validate(c)
        self.assertIn('CONFIGURATION_KEYS_INVALID',r['errors']);self.assertNotIn('DO-NOT-ECHO',json.dumps(r))
    def test_no_default_region(self):
        for region in [None,'ap-southeast-1','https://evil.example',[],{},1]:
            c=synthetic();c['region']=region;self.assertFalse(v.validate(c)['offline_metadata_complete_for_separate_review'])
    def test_approved_region_inventory(self):
        for region in v.REGIONS:c=synthetic();c['region']=region;self.assertTrue(v.validate(c)['offline_metadata_complete_for_separate_review'])
    def test_bad_thresholds(self):
        for n in [0,101,10**1000,True,'99',float('inf'),float('nan'),None]:
            c=synthetic();c['face_threshold']=n;self.assertFalse(v.validate(c)['offline_metadata_complete_for_separate_review'])
    def test_auto_approval_forbidden(self):
        c=synthetic();c['automatic_approval']=True;self.assertFalse(v.validate(c)['offline_metadata_complete_for_separate_review'])
    def test_role_injection(self):
        c=synthetic();c['start_role_arn']='https://unknown.example';self.assertFalse(v.validate(c)['offline_metadata_complete_for_separate_review'])
    def test_version_and_digest(self):
        for key in v.VERSIONS+v.DIGESTS:
            c=synthetic();c[key]=None;self.assertFalse(v.validate(c)['offline_metadata_complete_for_separate_review'])
    def test_trial_limit(self):
        for n in [0,-1,True,1.1,None]:
            c=synthetic();c['max_authorized_trials']=n;self.assertFalse(v.validate(c)['offline_metadata_complete_for_separate_review'])
    def test_spend_limit(self):
        for cap in ['0','-1','NaN','1e9','1.001',[],None]:
            c=synthetic();c['spend_cap_usd']=cap;self.assertFalse(v.validate(c)['offline_metadata_complete_for_separate_review'])
    def test_duplicate_json(self):
        for body in [b'{"region":1,"region":2}',b'{"a":{"b":1,"b":2}}',b'{"a":1,"\\u0061":2}']:
            with self.assertRaises(ValueError):v.decode(body)
    def test_oversize(self):
        with self.assertRaises(ValueError):v.decode(b' '*16385)
    def test_invalid_utf8(self):
        with self.assertRaises(ValueError):v.decode(b'{"a":"\xff"}')
    def test_invalid_json(self):
        for body in [b'NaN',b'{',b'{"x":Infinity}']:
            with self.assertRaises(ValueError):v.decode(body)
    def test_top_level(self):
        for c in [[],None,1,True,'x']:self.assertEqual(v.validate(c)['errors'],['CONFIGURATION_OBJECT_REQUIRED'])
    def test_deterministic(self):self.assertEqual(v.validate(synthetic()),v.validate(synthetic()))
if __name__=='__main__':
    r=unittest.TextTestRunner().run(unittest.defaultTestLoader.loadTestsFromTestCase(Checks))
    (ROOT/'reports/module01b-native-acceptance/PROVIDER-CONFIG-TESTS.json').write_text(json.dumps({'checks':r.testsRun,'failures':len(r.failures),'errors':len(r.errors),'network_calls':0,'genuine_verification':'NOT TESTED'},indent=2))
    raise SystemExit(not r.wasSuccessful())
