"""Read-only source admission. Preserve the original accepted manifest unchanged."""
from pathlib import Path,PurePosixPath
import hashlib,re,stat
BASELINE_MANIFEST_PIN='acd6b5f3f5a40bbfb38530a62159473b4e2c48d32dd9486e06b3ee11f6d3a37f'
REVIEW_NAME='docs/verification/local-app-wiring-20261207-r1/CURRENT-SOURCE-SHA256SUMS.txt'
REQUIRED={'tools/registration-native.php','tools/registration-native-lab.py','tools/registration_http_scenario.py','tools/unified-services-native.php','tools/application_manifest.py'}
REQUIRED.update({
    'backend/services/local/'+name+'.php' for name in (
        'LocalApplicationComposition','LocalKycCaptureOperations','LocalKycAssessment',
        'LocalOwnedEvidence','LocalVisionProcess','LocalAiJobGuard','LocalStaffApproval',
        'LocalLlamaOroBot','LocalOroBot')
})
REQUIRED.update({
    'local-ai/vision_worker.py','local-ai/native_job_guard.py',
    'local-ai/native_workload.py','local-ai/native_unit_spec.py',
    'mobile/src/features/kycFoundation/localCaptureFlow.ts',
    'mobile/src/features/kycFoundation/localGuidedCapture.ts',
    'mobile/modules/oroconnect-kyc/android/src/main/java/expo/modules/oroconnectkyc/LocalCaptureFiles.kt'
})
def digest(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def entries(path):
    if path.is_symlink()or not path.is_file()or path.stat().st_nlink!=1 or path.stat().st_size>1048576:raise RuntimeError('SOURCE_MANIFEST_CUSTODY_REQUIRED')
    values={}
    for line in path.read_text(encoding='utf-8').splitlines():
        if not re.fullmatch('[a-f0-9]{64}  .+',line):raise RuntimeError('SOURCE_MANIFEST_FORMAT')
        pin,name=line.split('  ',1);relative=PurePosixPath(name)
        if (relative.is_absolute()or relative.as_posix()!=name or '..'in relative.parts or '\\'in name or ':'in name
            or name in values or '.local.'in relative.name.lower()or relative.name.lower().startswith('.env')):
            raise RuntimeError('SOURCE_MANIFEST_PATH_OR_DUPLICATE')
        values[name]=pin
    if not values:raise RuntimeError('SOURCE_MANIFEST_EMPTY')
    return values
def checked_manifest(root,review=None,pin=None):
    root=Path(root).resolve();baseline=root/'SHA256SUMS.txt'
    original=entries(baseline)
    if digest(baseline)!=BASELINE_MANIFEST_PIN:raise RuntimeError('ACCEPTED_BASELINE_MANIFEST_CHANGED')
    selected=original
    if review is not None or pin is not None:
        path=Path(review)if review else Path()
        if (not isinstance(pin,str)or not re.fullmatch('[a-f0-9]{64}',pin)
            or path.is_symlink()or path.resolve()!=root/REVIEW_NAME or not path.is_file()):raise RuntimeError('EXACT_REVIEWED_MANIFEST_REQUIRED')
        selected=entries(path)
        if digest(path)!=pin:raise RuntimeError('REVIEWED_MANIFEST_PIN_MISMATCH')
        if not original.keys()<=selected.keys():raise RuntimeError('REVIEW_CANNOT_DROP_BASELINE_FILES')
    if not REQUIRED<=selected.keys():raise RuntimeError('CURRENT_HARNESS_NOT_CHECKSUM_PINNED')
    for name,expected in selected.items():
        p=root/name
        if p.is_symlink()or not p.resolve().is_relative_to(root)or not p.is_file()or not stat.S_ISREG(p.stat().st_mode)or digest(p)!=expected:
            raise RuntimeError('SOURCE_MANIFEST_MISMATCH')
    return len(selected)
