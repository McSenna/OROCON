"""Local synthetic-only YuNet/SFace worker. Never approves or claims PAD success.
Trusted executable/manifest arguments; image bytes only on bounded stdin. No server,
download, subprocess, database, model URLs or pickle loading. Real dependencies are
optional and are never replaced by synthetic scores when absent.
"""
import base64
import ctypes
import hashlib
import importlib.util
import json
import math
import os
from pathlib import Path
import struct
import sys
import time


class Refusal(Exception):
    pass


def strict_json(raw):
    def unique(pairs):
        out = {}
        for key, value in pairs:
            if key in out:
                raise Refusal('LOCAL_DUPLICATE_JSON_KEY')
            out[key] = value
        return out
    return json.loads(raw, object_pairs_hook=unique,
                      parse_constant=lambda _: (_ for _ in ()).throw(Refusal('LOCAL_INVALID_NUMBER')))


def available_mib():
    if sys.platform == 'win32':
        class Memory(ctypes.Structure):
            _fields_ = [('length', ctypes.c_ulong), ('load', ctypes.c_ulong)] + [
                (k, ctypes.c_ulonglong) for k in ['total', 'available', 'page_total',
                'page_available', 'virtual_total', 'virtual_available', 'extended']]
        m = Memory(); m.length = ctypes.sizeof(m)
        return m.available // 1048576 if ctypes.windll.kernel32.GlobalMemoryStatusEx(ctypes.byref(m)) else 0
    try:
        for line in Path('/proc/meminfo').read_text().splitlines():
            if line.startswith('MemAvailable:'):
                return int(line.split()[1]) // 1024
    except (OSError, ValueError):
        pass
    return 0


def hex_id(value, size):
    return isinstance(value, str) and len(value) == size and all(c in '0123456789abcdef' for c in value)


def model(path, pin):
    p = Path(path)
    if not p.is_absolute() or p.is_symlink() or not p.is_file() or p.resolve() != p:
        raise Refusal('LOCAL_MODEL_CUSTODY')
    if any(parent.is_symlink() for parent in p.parents) or p.stat().st_nlink != 1 or not hex_id(pin, 64):
        raise Refusal('LOCAL_MODEL_CUSTODY')
    if p.suffix.lower() != '.onnx' or not 0 < p.stat().st_size <= 64 * 1024 * 1024:
        raise Refusal('LOCAL_MODEL_BOUND')
    digest = hashlib.sha256()
    with p.open('rb') as f:
        for block in iter(lambda: f.read(1048576), b''):
            digest.update(block)
    if digest.hexdigest() != pin:
        raise Refusal('LOCAL_MODEL_HASH')
    return str(p)


def configuration(path, pin):
    p = Path(path)
    if p.is_symlink() or not p.is_file() or p.stat().st_size > 65536:
        raise Refusal('LOCAL_MANIFEST_REQUIRED')
    raw = p.read_bytes()
    if not hex_id(pin, 64) or hashlib.sha256(raw).hexdigest() != pin:
        raise Refusal('LOCAL_MANIFEST_HASH')
    c = strict_json(raw)
    if c.get('schema') != 'oroconnect.local-vision.v1' or c.get('enabled') is not True or type(c.get('synthetic_only')) is not bool:
        raise Refusal('LOCAL_VISION_DISABLED')
    if not c['synthetic_only']:
        authorization = c.get('processing_authorization', {})
        if (authorization.get('mode') != 'local-advisory-staff-review'
                or authorization.get('automatic_activation') is not False
                or type(authorization.get('issued_at')) is not int
                or type(authorization.get('expires_at')) is not int
                or not authorization['issued_at'] <= time.time() < authorization['expires_at']):
            raise Refusal('LOCAL_PROCESSING_AUTHORIZATION_REQUIRED')
        for field in ('institution_approval_sha256', 'privacy_sha256', 'retention_sha256', 'profiles_sha256'):
            if not hex_id(authorization.get(field), 64):
                raise Refusal('LOCAL_PROCESSING_AUTHORIZATION_REQUIRED')
    for name in ('yunet', 'sface'):
        entry = c.get(name, {})
        if entry.get('license_reviewed') is not True:
            raise Refusal('LOCAL_MODEL_LICENSE_REQUIRED')
        model(entry.get('path', ''), entry.get('sha256'))
    return c


def image_size(raw):
    if not 0 < len(raw) <= 4000000:
        raise Refusal('LOCAL_IMAGE_BOUND')
    if raw[:8] == b'\x89PNG\r\n\x1a\n' and len(raw) >= 33 and raw[12:16] == b'IHDR':
        width, height = struct.unpack('>II', raw[16:24])
    elif raw[:2] == b'\xff\xd8':
        i = 2; width = height = 0
        for _ in range(512):
            if i + 4 > len(raw) or raw[i] != 255:
                raise Refusal('LOCAL_IMAGE_INVALID')
            while i < len(raw) and raw[i] == 255:
                i += 1
            if i + 2 >= len(raw):
                raise Refusal('LOCAL_IMAGE_INVALID')
            marker = raw[i]; i += 1
            length = int.from_bytes(raw[i:i+2], 'big')
            if length < 2 or i + length > len(raw):
                raise Refusal('LOCAL_IMAGE_INVALID')
            if marker in (192, 193, 194, 195, 197, 198, 199, 201, 202, 203, 205, 206, 207):
                if length < 8:
                    raise Refusal('LOCAL_IMAGE_INVALID')
                height = int.from_bytes(raw[i+3:i+5], 'big'); width = int.from_bytes(raw[i+5:i+7], 'big')
                break
            i += length
    else:
        raise Refusal('LOCAL_IMAGE_FORMAT')
    if not 16 <= width <= 2400 or not 16 <= height <= 2400:
        raise Refusal('LOCAL_IMAGE_DIMENSIONS')
    return width, height


def decode_image(encoded, pin):
    if not isinstance(encoded, str) or len(encoded) > 5333336:
        raise Refusal('LOCAL_IMAGE_BOUND')
    try:
        raw = base64.b64decode(encoded, validate=True)
    except (ValueError, TypeError):
        raise Refusal('LOCAL_IMAGE_INVALID')
    if not hex_id(pin, 64) or hashlib.sha256(raw).hexdigest() != pin:
        raise Refusal('LOCAL_EVIDENCE_HASH')
    image_size(raw)
    return raw


def request(raw, synthetic_only=True):
    if len(raw) > 11000000:
        raise Refusal('LOCAL_INPUT_BOUND')
    r = strict_json(raw)
    keys = {'job_id', 'context_sha256', 'document_sha256', 'selfie_sha256',
            'document_b64', 'selfie_b64', 'portrait_box', 'synthetic_only'}
    if type(synthetic_only) is not bool or not isinstance(r, dict) or set(r) != keys or r['synthetic_only'] is not synthetic_only:
        raise Refusal('LOCAL_SYNTHETIC_REQUEST_REQUIRED')
    if not hex_id(r['job_id'], 32) or not hex_id(r['context_sha256'], 64):
        raise Refusal('LOCAL_CONTEXT_INVALID')
    box = r['portrait_box']
    if not isinstance(box, list) or len(box) != 4 or any(type(v) not in (int, float) or not math.isfinite(v) or v < 0 or v > 1 for v in box):
        raise Refusal('LOCAL_PORTRAIT_BOX')
    x, y, w, h = box
    if w <= 0 or h <= 0 or x + w > 1 or y + h > 1:
        raise Refusal('LOCAL_PORTRAIT_BOX')
    return r, decode_image(r['document_b64'], r['document_sha256']), decode_image(r['selfie_b64'], r['selfie_sha256'])


def stable_cosine(left, right, raw_score):
    """Genuine float64 cosine of SFace embeddings, not an approval/confidence.

    OpenCV's float32 matcher is cross-checked, never clamped or substituted with
    a manufactured score. The tolerance is numerical error only, not a KYC
    decision threshold. Missing/zero/nonfinite/inconsistent features fail closed.
    """
    raw = float(raw_score)
    if not math.isfinite(raw) or abs(raw) > 1 + 1e-5:
        raise Refusal('LOCAL_SCORE_INVALID')
    normalized = []
    for values in (left, right):
        if len(values) != 128:
            raise Refusal('LOCAL_FEATURE_DIMENSION')
        vector = [float(v) for v in values]
        if not all(math.isfinite(v) for v in vector):
            raise Refusal('LOCAL_FEATURE_NONFINITE')
        scale = max(abs(v) for v in vector)
        if scale == 0:
            raise Refusal('LOCAL_FEATURE_ZERO_NORM')
        scaled = [v / scale for v in vector]
        norm = math.sqrt(math.fsum(v * v for v in scaled))
        if not math.isfinite(scale * norm) or norm == 0:
            raise Refusal('LOCAL_FEATURE_NORM_INVALID')
        normalized.append([v / norm for v in scaled])
    score = math.fsum(a * b for a, b in zip(*normalized))
    if not math.isfinite(score) or not -1 <= score <= 1 or abs(raw - score) > 1e-5:
        raise Refusal('LOCAL_SCORE_REFERENCE_INVALID')
    return score


def compare(c, r, doc_raw, selfie_raw, cv, np):
    """Real OpenCV APIs. Tests may inject doubles; CLI never does."""
    cv.setNumThreads(1)
    images = []
    for raw in (doc_raw, selfie_raw):
        im = cv.imdecode(np.frombuffer(raw, dtype=np.uint8), cv.IMREAD_COLOR)
        if im is None or (im.shape[1], im.shape[0]) != image_size(raw):
            raise Refusal('LOCAL_IMAGE_DECODE_FAILED')
        images.append(im)
    im = images[0]; x, y, w, h = r['portrait_box']; height, width = im.shape[:2]
    left, top = int(x * width), int(y * height)
    right, bottom = int((x + w) * width), int((y + h) * height)
    if right - left < 16 or bottom - top < 16:
        raise Refusal('LOCAL_PORTRAIT_BOX')
    images[0] = im[top:bottom, left:right]
    detector = cv.FaceDetectorYN.create(c['yunet']['path'], '', (320, 320), 0.9, 0.3, 5)
    recognizer = cv.FaceRecognizerSF.create(c['sface']['path'], '')
    features = []
    for im in images:
        detector.setInputSize((im.shape[1], im.shape[0]))
        _, faces = detector.detect(im)
        if faces is None or len(faces) != 1:
            raise Refusal('LOCAL_SINGLE_FACE_REQUIRED')
        features.append(recognizer.feature(recognizer.alignCrop(im, faces[0])).copy())
    # OpenCV may normalize its Mat arguments in place. Preserve original vectors
    # before matching and compute the declared metric from those actual vectors.
    vectors = [feature.reshape(-1).tolist() for feature in features]
    raw = float(recognizer.match(features[0].copy(), features[1].copy(), cv.FaceRecognizerSF_FR_COSINE))
    score = stable_cosine(vectors[0], vectors[1], raw)
    return {'schema': 'oroconnect.local-assessment.v1', 'job_id': r['job_id'],
            'context_sha256': r['context_sha256'], 'document_sha256': r['document_sha256'],
            'selfie_sha256': r['selfie_sha256'], 'engine': 'opencv-yunet-sface',
            'model_hashes': {k: c[k]['sha256'] for k in ('yunet', 'sface')},
            'comparison': {'metric': 'cosine_similarity', 'value': score, 'calibrated': False},
            'pad': {'status': 'not_performed', 'reason': 'validated_pad_model_not_configured'},
            'biometric_verified': False, 'automatic_activation': False,
            'registration_status': 'pending', 'synthetic_only': r['synthetic_only']}


def main():
    try:
        if len(sys.argv) != 4 or sys.argv[1] not in ('--check-only', '--stdin'):
            raise Refusal('LOCAL_ARGUMENTS')
        c = configuration(sys.argv[2], sys.argv[3])
        free = available_mib()
        deps = all(importlib.util.find_spec(name) is not None for name in ('cv2', 'numpy'))
        required = 512 if c['synthetic_only'] else 4096
        if sys.argv[1] == '--check-only':
            ready = 'READY_FOR_SYNTHETIC_INFERENCE' if c['synthetic_only'] else 'READY_FOR_AUTHORIZED_LOCAL_ADVISORY'
            print(json.dumps({'status': ready if free >= required and deps else 'BLOCKED_NOT_STARTED',
                              'available_mib': free, 'required_mib': required, 'opencv_numpy_available': deps,
                              'inference_started': False, 'network_calls': 0}))
            return 0 if free >= required and deps else 78
        if free < required:
            raise Refusal('LOCAL_INSUFFICIENT_MEMORY')
        if not deps:
            raise Refusal('LOCAL_OPENCV_UNAVAILABLE')
        r, doc, selfie = request(sys.stdin.buffer.read(11000001), c['synthetic_only'])
        import cv2
        import numpy
        start = time.monotonic()
        out = compare(c, r, doc, selfie, cv2, numpy)
        if time.monotonic() - start > 25:
            raise Refusal('LOCAL_INFERENCE_DEADLINE')
        print(json.dumps(out, allow_nan=False, separators=(',', ':')))
        return 0
    except Refusal as e:
        print(json.dumps({'status': 'BLOCKED_NOT_STARTED_OR_MANUAL_REVIEW', 'code': str(e),
                          'biometric_verified': False, 'automatic_activation': False}))
        return 78
    except Exception:
        print(json.dumps({'status': 'MANUAL_REVIEW_REQUIRED', 'code': 'LOCAL_WORKER_FAILURE',
                          'biometric_verified': False, 'automatic_activation': False}))
        return 1


if __name__ == '__main__':
    sys.exit(main())
