"""Offline contract tests. OpenCV doubles test calls, NOT biometric accuracy/PAD."""
import base64
import hashlib
import importlib.util
import json
import math
from pathlib import Path
import struct
import tempfile
import unittest

spec = importlib.util.spec_from_file_location('vision_worker', Path(__file__).resolve().parents[1] / 'vision_worker.py')
w = importlib.util.module_from_spec(spec)
spec.loader.exec_module(w)


def png(width=32, height=32):
    # Header-only synthetic protocol fixture, not a decodable identity document.
    return b'\x89PNG\r\n\x1a\n' + b'\x00\x00\x00\x0dIHDR' + struct.pack('>II', width, height) + b'\x00' * 9


def job():
    raw = png(); digest = hashlib.sha256(raw).hexdigest()
    return {'job_id': 'a'*32, 'context_sha256': 'b'*64, 'document_sha256': digest,
            'selfie_sha256': digest, 'document_b64': base64.b64encode(raw).decode(),
            'selfie_b64': base64.b64encode(raw).decode(), 'portrait_box': [0, 0, 1, 1], 'synthetic_only': True}


class ImageDouble:
    shape = (32, 32, 3)
    def __getitem__(self, _):
        return self


class NumpyDouble:
    uint8 = 'TEST'
    @staticmethod
    def frombuffer(raw, dtype):
        return raw


class FeatureDouble:
    def __init__(self,values):self.values=list(values)
    def copy(self):return FeatureDouble(self.values)
    def reshape(self,*_):return self
    def tolist(self):return list(self.values)

class CvDouble:
    IMREAD_COLOR = 1
    FaceRecognizerSF_FR_COSINE = 0
    def __init__(self, faces=1, score=0.1, decode=True):
        self.faces = faces; self.score = score; self.decode = decode
        self.FaceDetectorYN = self; self.FaceRecognizerSF = self; self.sizes = []; self.threads = None; self.features=[]
    def setNumThreads(self, n):
        self.threads = n
    def imdecode(self, raw, kind):
        return ImageDouble() if self.decode else None
    def create(self, *args):
        return self
    def setInputSize(self, size):
        self.sizes.append(size)
    def detect(self, im):
        return 1, None if self.faces is None else [object() for _ in range(self.faces)]
    def alignCrop(self, im, face):
        return im
    def feature(self, im):
        value=self.score if math.isfinite(self.score)and abs(self.score)<=1 else 1.0
        vector=[1.0,0.0] if not self.features else [value,math.sqrt(1-value*value)]
        feature=FeatureDouble(vector+[0.0]*126);self.features.append(feature);return feature
    def match(self, a, b, metric):
        # Simulates an in-place native matcher, without real ML execution.
        a.values[:]=[0.0]*128;b.values[:]=[0.0]*128
        return self.score


class WorkerTests(unittest.TestCase):
    def test_strict_json(self):
        self.assertEqual(w.strict_json('{"x":"日本"}'), {'x': '日本'})
        for raw in ['{"x":1,"x":2}', '{"a":{"x":1,"x":2}}', '{"x":NaN}', '{"x":Infinity}']:
            with self.subTest(raw=raw), self.assertRaises(w.Refusal): w.strict_json(raw)

    def test_dimension_bounds(self):
        for n in [16, 2400]: self.assertEqual(w.image_size(png(n, n)), (n, n))
        for raw in [b'', b'not image', png(15), png(2401), b'x'*4000001, b'\xff\xd8\x00']:
            with self.subTest(size=len(raw)), self.assertRaises(w.Refusal): w.image_size(raw)

    def test_decode_hash_and_base64(self):
        r = job(); self.assertEqual(w.decode_image(r['document_b64'], r['document_sha256']), png())
        for encoded, pin in [('!', 'a'*64), (r['document_b64'], '0'*64), (None, 'a'*64)]:
            with self.subTest(encoded=encoded), self.assertRaises(w.Refusal): w.decode_image(encoded, pin)

    def test_request(self):
        r, a, b = w.request(json.dumps(job()).encode()); self.assertEqual(a, b); self.assertTrue(r['synthetic_only'])
        for patch in [{'job_id':'../x'}, {'synthetic_only':False}, {'approved':True}, {'portrait_box':[0,0,0,1]},
                      {'portrait_box':[0,0,float('nan'),1]}, {'portrait_box':[True,0,1,1]}, {'portrait_box':[0.9,0,0.2,1]}]:
            with self.subTest(patch=patch), self.assertRaises((w.Refusal, ValueError)):
                w.request(json.dumps({**job(), **patch}).encode())
        with self.assertRaises(w.Refusal): w.request(b'x'*11000001)

    def test_model_custody_and_manifest(self):
        with tempfile.TemporaryDirectory(prefix='oroconnect-model-test-') as d:
            p=Path(d).resolve()/'FICTIONAL-NOT-A-MODEL.onnx'; p.write_bytes(b'SYNTHETIC-NOT-ONNX')
            digest=hashlib.sha256(p.read_bytes()).hexdigest()
            self.assertEqual(w.model(str(p), digest), str(p))
            with self.assertRaises(w.Refusal): w.model(str(p), '0'*64)
            with self.assertRaises(w.Refusal): w.model('relative.onnx', digest)
            c={'schema':'oroconnect.local-vision.v1','enabled':True,'synthetic_only':True,
               'yunet':{'path':str(p),'sha256':digest,'license_reviewed':True},
               'sface':{'path':str(p),'sha256':digest,'license_reviewed':True}}
            manifest=Path(d)/'test.json'; manifest.write_text(json.dumps(c))
            self.assertTrue(w.configuration(str(manifest), hashlib.sha256(manifest.read_bytes()).hexdigest())['synthetic_only'])
            with self.assertRaises(w.Refusal): w.configuration(str(manifest), '0'*64)
            c['enabled']=False; manifest.write_text(json.dumps(c))
            with self.assertRaises(w.Refusal): w.configuration(str(manifest),hashlib.sha256(manifest.read_bytes()).hexdigest())

    def test_shipped_config_denies(self):
        p=Path(__file__).resolve().parents[1]/'models.disabled.json'
        with self.assertRaisesRegex(w.Refusal, 'LOCAL_VISION_DISABLED'):
            w.configuration(str(p), hashlib.sha256(p.read_bytes()).hexdigest())

    def compare(self, cv=None, patch=None):
        r=job(); r.update(patch or {})
        c={k:{'path':'FICTIONAL-DOUBLE.onnx','sha256':str(i)*64} for i,k in enumerate(('yunet','sface'), 1)}
        return w.compare(c,r,png(),png(),cv or CvDouble(),NumpyDouble())

    def test_comparison_calls_and_advisory_contract(self):
        cv=CvDouble(); out=self.compare(cv)
        self.assertEqual(cv.threads,1); self.assertEqual(len(cv.sizes),2)
        self.assertEqual(out['comparison'],{'metric':'cosine_similarity','value':0.1,'calibrated':False})
        self.assertFalse(out['biometric_verified']); self.assertFalse(out['automatic_activation'])
        self.assertEqual(out['registration_status'],'pending'); self.assertEqual(out['pad']['status'],'not_performed')
        self.assertEqual(out['document_sha256'],job()['document_sha256'])

    def test_faces_and_decode_fail_closed(self):
        for cv in [CvDouble(faces=None),CvDouble(faces=0),CvDouble(faces=2),CvDouble(decode=False)]:
            with self.subTest(cv=cv),self.assertRaises(w.Refusal): self.compare(cv)

    def test_nonfinite_and_out_of_range_score(self):
        for score in [float('nan'),float('inf'),1.1,-1.1]:
            with self.subTest(score=score),self.assertRaises(w.Refusal): self.compare(CvDouble(score=score))

    def test_small_portrait_crop(self):
        with self.assertRaises(w.Refusal): self.compare(patch={'portrait_box':[0,0,0.1,0.1]})

    def test_real_vectors_are_preserved_before_mutating_matcher(self):
        cv=CvDouble();out=self.compare(cv)
        self.assertEqual(cv.features[0].values[0],1.0)
        self.assertEqual(out['comparison']['value'],0.1)

    def test_reported_roundoff_uses_real_float64_cosine_not_clamping(self):
        vector=[1.0]+[0.0]*127
        self.assertEqual(w.stable_cosine(vector,vector,1.0000000583581823),1.0)
        a=[1.0,0.0]+[0.0]*126;b=[.5,math.sqrt(.75)]+[0.0]*126
        self.assertAlmostEqual(w.stable_cosine(a,b,.50000002),.5)

    def test_zero_invalid_and_unsupported_embeddings_fail(self):
        valid=[1.0]+[0.0]*127
        for value in ([],[1.0]*127,[0.0]*128,[float('nan')]+[0.0]*127,[float('inf')]+[0.0]*127,[1e308]*128):
            with self.subTest(length=len(value)),self.assertRaises(w.Refusal):w.stable_cosine(value,valid,1.0)

    def test_finite_but_inconsistent_matcher_fails(self):
        with self.assertRaisesRegex(w.Refusal,'REFERENCE_INVALID'):
            w.stable_cosine([1.0]+[0.0]*127,[0.0,1.0]+[0.0]*126,.8)

    def test_extreme_representable_scales_still_compute(self):
        for value in (1e-300,1e300):
            with self.subTest(value=value):self.assertAlmostEqual(w.stable_cosine([value]+[0.0]*127,[value]+[0.0]*127,1),1)


if __name__ == '__main__': unittest.main()
