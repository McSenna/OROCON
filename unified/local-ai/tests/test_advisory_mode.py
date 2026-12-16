"""Fictional authorization/engine doubles only; no real face or models loaded."""
import hashlib
import importlib.util
import json
from pathlib import Path
import tempfile
import time
import unittest

spec=importlib.util.spec_from_file_location('vision_protocol_fixtures',Path(__file__).with_name('test_vision_worker.py'))
fixtures=importlib.util.module_from_spec(spec);spec.loader.exec_module(fixtures)
w=fixtures.w

class AdvisoryProtocolTests(unittest.TestCase):
    def test_non_synthetic_jobs_need_explicit_matching_server_scope(self):
        job=fixtures.job();job['synthetic_only']=False;raw=json.dumps(job).encode()
        with self.assertRaises(w.Refusal):w.request(raw)
        parsed,_,_=w.request(raw,False);self.assertFalse(parsed['synthetic_only'])
        with self.assertRaises(w.Refusal):w.request(json.dumps(fixtures.job()).encode(),False)
        with self.assertRaises(w.Refusal):w.request(raw,0)

    def test_real_scope_requires_current_independent_policy_references(self):
        with tempfile.TemporaryDirectory(prefix='oroconnect-advisory-config-') as d:
            model=Path(d).resolve()/'FICTIONAL-NOT-A-MODEL.onnx';model.write_bytes(b'NOT-A-MODEL')
            entry={'path':str(model),'sha256':hashlib.sha256(model.read_bytes()).hexdigest(),'license_reviewed':True}
            now=int(time.time());authorization={'mode':'local-advisory-staff-review','automatic_activation':False,'issued_at':now-1,'expires_at':now+120}
            for field in ['institution_approval_sha256','privacy_sha256','retention_sha256','profiles_sha256']:authorization[field]='a'*64
            config={'schema':'oroconnect.local-vision.v1','enabled':True,'synthetic_only':False,'yunet':entry,'sface':entry,'processing_authorization':authorization}
            path=Path(d)/'fictional-config.json'
            def inspect(patch=None):
                c={**config,'processing_authorization':{**authorization,**(patch or {})}};path.write_text(json.dumps(c))
                return w.configuration(str(path),hashlib.sha256(path.read_bytes()).hexdigest())
            self.assertFalse(inspect()['synthetic_only'])
            for patch in [{'expires_at':now-1},{'issued_at':now+1000},{'automatic_activation':True},{'mode':'auto-approve'},{'privacy_sha256':'unapproved'},{'retention_sha256':None}]:
                with self.subTest(patch=patch),self.assertRaises(w.Refusal):inspect(patch)

    def test_numerical_advisory_is_not_pad_or_approval(self):
        job=fixtures.job();job['synthetic_only']=False
        config={k:{'path':'FICTIONAL-DOUBLE.onnx','sha256':str(i)*64} for i,k in enumerate(('yunet','sface'),1)}
        result=w.compare(config,job,fixtures.png(),fixtures.png(),fixtures.CvDouble(),fixtures.NumpyDouble())
        self.assertFalse(result['synthetic_only']);self.assertFalse(result['automatic_activation']);self.assertFalse(result['biometric_verified'])
        self.assertEqual(result['comparison'],{'metric':'cosine_similarity','value':0.1,'calibrated':False})
        self.assertEqual(result['pad']['status'],'not_performed');self.assertEqual(result['registration_status'],'pending')

if __name__=='__main__':unittest.main()
