"""Verify the held packet and update the editable review inventory only."""
from pathlib import Path, PurePosixPath
import csv, hashlib, json
B = Path(__file__).resolve().parents[2]
D = B / 'docs'
R = B / 'releases/final-runtime-integration-20261211-r1'
receipt = json.loads((D / 'verification/FINAL-RUNTIME-INTEGRATION-REVIEW-20261211-r1.json').read_bytes())
def digest(p):
    h = hashlib.sha256()
    with p.open('rb') as f:
        for raw in iter(lambda: f.read(1024 * 1024), b''):
            h.update(raw)
    return h.hexdigest()
assert digest(R / 'REVIEW-SHA256SUMS.txt') == receipt['manifest_sha256']
for line in (R / 'REVIEW-SHA256SUMS.txt').read_text(encoding='utf-8').splitlines():
    expected, name = line.split('  ', 1)
    p = PurePosixPath(name)
    assert not p.is_absolute() and '..' not in p.parts
    assert digest(R / name) == expected, 'SNAPSHOT_CHANGED'

for name in ['FINAL-RELEASE-COMPOSITION.json', 'FINAL-MODULE-ACCEPTANCE.json', 'PRODUCTION-ISSUE-TRACKER.json']:
    p = D / name
    v = json.loads(p.read_bytes())
    v['final_runtime_review_manifest_sha256'] = receipt['manifest_sha256']
    v['final_runtime_review_receipt'] = 'docs/verification/FINAL-RUNTIME-INTEGRATION-REVIEW-20261211-r1.json'
    if name == 'FINAL-RELEASE-COMPOSITION.json':
        v['current_followup_manifest_sha256'] = receipt['manifest_sha256']
    p.write_text(json.dumps(v, indent=2, ensure_ascii=False) + '\n', encoding='utf-8')

matrix = [
    ['Android startup/login/session', 'PASS', 'PASS_V14', 'PASS_PRESERVED', 'PASS_PRESERVED', 'PASS_V14', 'PRESERVED_V14_NOT_NEW_V15'],
    ['Camera/gallery/preview/upload/admin', 'PASS', 'PASS_V14', 'PASS_LOCAL_AND_OWNER', 'PASS_LOCAL_AND_OWNER', 'PASS_V14_OWNER', 'V14_ACCEPTANCE_PRESERVED'],
    ['Appointments/automatic approval', 'PASS', 'PASS_V14', 'PASS', 'PASS_EXISTING_APT11', 'PASS_OWNER', 'PASS_EXISTING_PRODUCTION_APT11'],
    ['Genuine OroBot', 'PASS', 'PASS_OWNER', 'PASS_PRIOR_GENUINE', 'NOT_APPLICABLE', 'PASS_OWNER', 'PASS_PRIOR_PRESERVED_NO_NEW_INFERENCE'],
    ['Basic registration/manual activation', 'PASS_LOCAL_CONDITIONAL_SOURCE', 'NOT_TESTED_V15', 'PASS_LOCAL_NATIVE_APPROVED_NOT_TESTED', 'PASS_LOCAL', 'NOT_TESTED_V15', 'POLICY_RESTRICTED'],
    ['Tesseract OCR', 'PASS_LOCAL_GENUINE', 'NOT_TESTED_BASIC_V15', 'PASS_LOCAL_NATIVE_APPROVED_NOT_TESTED', 'PASS_LOCAL_ENCRYPTED_FIXTURE', 'NOT_TESTED_BASIC_V15', 'POLICY_RESTRICTED'],
    ['Gmail registration OTP', 'PASS_PRIOR_GENUINE_LOCAL', 'NOT_TESTED_BASIC_V15', 'PASS_PRIOR_LOCAL_NATIVE_APPROVED_NOT_TESTED', 'PASS_LOCAL_BOUND_OTP', 'NOT_TESTED_BASIC_V15', 'PRIVATE_NATIVE_ACCEPTANCE_HELD'],
    ['Resident Masterlist/manual staff review', 'PASS_LOCAL', 'NOT_TESTED_V15', 'PASS_LOCAL', 'PASS_LOCAL', 'NOT_TESTED_V15', 'POLICY_RESTRICTED'],
    ['Document requests/authorized processing', 'PASS_THREE_LOCAL_TYPES', 'V14_FORMS_ONLY', 'PASS_FICTIONAL_POLICIES', 'PASS_LOCAL', 'NOT_TESTED_CONFIGURED_DOCUMENT_FLOW', 'BLOCKED_APPROVED_DOCUMENT_POLICIES'],
    ['PDF review/download/reprint/pickup', 'PASS_THREE_LOCAL_TYPES', 'NOT_APPLICABLE', 'PASS_LOCAL', 'PASS_LOCAL_RETAINED_BYTES', 'NOT_TESTED_PAPER_PRINT', 'BLOCKED_TEMPLATES_POLICIES_MIGRATION'],
    ['SMS five service scopes', 'PASS_SOURCE_INERT', 'NOT_APPLICABLE', 'PASS_INERT_NATIVE_PRIVATE_NOT_TESTED', 'PASS_OUTBOX_LEDGER', 'PASS_GENERIC_ONE_SMS_ONLY', 'DISABLED_PENDING_NATIVE_SCOPE_ACCEPTANCE'],
    ['Resident service history/exact links', 'PASS', 'NOT_APPLICABLE', 'PASS_ACTUAL_LOCAL_API', 'PASS_ACTUAL_LOCAL_MARIADB', 'NOT_APPLICABLE', 'NOT_DEPLOYED'],
    ['Administrator basic review', 'PASS_COMPILED_1440_390', 'NOT_APPLICABLE', 'PASS_LOCAL_NATIVE_APPROVED_NOT_TESTED', 'PASS_LOCAL', 'NOT_APPLICABLE', 'CONDITIONAL_SOURCE_ONLY_NOT_DEPLOYED'],
    ['Enhanced facial verification', 'PRESERVED_OPTIONAL', 'NOT_TESTED_CURRENT', 'RESTRICTED', 'NOT_TESTED_CURRENT', 'NOT_TESTED', 'POLICY_RESTRICTED_NOT_BASIC_PREREQUISITE'],
    ['Overall administrator UI/reports/finance', 'PARTIAL_PRIOR_LOCAL_ACCEPTANCE_PRESERVED', 'NOT_APPLICABLE', 'AFFECTED_REGRESSIONS_PASS', 'PASS_PRIOR_LOCAL', 'NOT_APPLICABLE', 'FINAL_COMPILED_PROFILE_ACCEPTANCE_PENDING'],
    ['Database integrity', 'NOT_APPLICABLE', 'NOT_APPLICABLE', 'PASS_REUSED', 'PASS_71FK_77UNIQUE', 'NOT_APPLICABLE', 'PRESERVED_NO_REPAIR'],
    ['Final signed basic APK/download', 'FROZEN_V15_UNCHANGED', 'NOT_BUILT', 'NOT_TESTED_V15', 'NOT_APPLICABLE', 'NOT_TESTED_V15', 'HELD_BUILD_DEVICE_PUBLICATION_AUTHORIZATION'],
]
mp = D / 'FINAL-INTEGRATION-ACCEPTANCE-MATRIX-20261211.csv'
with mp.open('w', newline='', encoding='utf-8') as f:
    w = csv.writer(f)
    w.writerow(['Feature', 'Source_UI', 'Native_runtime', 'Backend', 'Database_Admin', 'Physical_acceptance', 'Production_readiness', 'Evidence_scope'])
    for row in matrix:
        normalized = []
        for value in row[1:]:
            if value.startswith('POLICY_RESTRICTED'):
                normalized.append('POLICY RESTRICTED')
            elif value.startswith('BLOCKED'):
                normalized.append('BLOCKED')
            elif value.startswith(('NOT_TESTED', 'NOT_BUILT', 'NOT_APPLICABLE', 'FROZEN_')):
                normalized.append('NOT TESTED')
            elif value.startswith('PASS') and 'NOT_TESTED' not in value:
                normalized.append('PASS')
            else:
                normalized.append('PARTIAL')
        w.writerow([row[0], *normalized, '; '.join(row[1:])])

# Editable aggregate inventory is distinct from every sealed release manifest.
index = D / 'PRODUCTION-DEPLOYMENT-REVIEW-SHA256SUMS.txt'
existing = {}
for line in index.read_text(encoding='utf-8-sig').splitlines():
    expected, name = line.split('  ', 1)
    rel = PurePosixPath(name)
    assert not rel.is_absolute() and '..' not in rel.parts
    p = B / name
    assert p.is_file() and not p.is_symlink(), 'EXISTING_REVIEW_FILE_MISSING'
    existing[name] = digest(p)
for p in R.rglob('*'):
    if p.is_file():
        existing[p.relative_to(B).as_posix()] = digest(p)
for name in [
    'docs/FINAL-INTEGRATION-RELEASE-READINESS-20261211.txt',
    'docs/FINAL-INTEGRATION-RELEASE-READINESS-20261211.json',
    'docs/FINAL-INTEGRATION-ACCEPTANCE-MATRIX-20261211.csv',
    'docs/verification/FINAL-RUNTIME-INTEGRATION-REVIEW-20261211-r1.json',
    'tools/final-release-20261211/finalize-review-index.py',
]:
    existing[name] = digest(B / name)
for row in json.loads((R / 'SOURCE-INVENTORY.json').read_bytes()):
    existing[row['source']] = digest(B / row['source'])
assert index.relative_to(B).as_posix() not in existing, 'MANIFEST_SELF_REFERENCE'
index.write_text(''.join(h + '  ' + name + '\n' for name, h in sorted(existing.items())), encoding='utf-8', newline='\n')
print(json.dumps({'status': 'HELD_PACKET_VERIFIED_EDITABLE_INDEX_UPDATED',
                  'packet_manifest_sha256': receipt['manifest_sha256'],
                  'indexed_files': len(existing), 'acceptance_matrix_rows': len(matrix),
                  'production_changed': False, 'new_builds': 0, 'new_sms': 0}))
