"""Read protected baselines only; write a new report solely inside unified."""
from pathlib import Path
import csv, hashlib, io, json, subprocess, sys, zipfile

r = Path(__file__).resolve().parents[1]
out = r / 'docs/verification/physical-payment-20261204-r1/CUSTODY.json'
if out.exists():
    raise SystemExit('CUSTODY_REPORT_ALREADY_EXISTS')

def sha(path):
    h = hashlib.sha256()
    with path.open('rb') as source:
        for block in iter(lambda: source.read(1048576), b''):
            h.update(block)
    return h.hexdigest()

sys.path.insert(0, str(r.parent / 'tools'))
from NativeAcceptanceCheckpoint import protected
safety = protected()  # reviewed function: hashes only; never calls its main()
repo = r.parents[2]
packages = []
for name, pin, count in [
    ('automatic-approval-20261202-r1', 'a75bde48173fff862d4e586653e21165292c8e971f75b079236816f828148990', 70),
    ('registration-completion-20261202-r1', 'a6fee95cace4cbf29d1e8241b3abc4e5159ec24bcc8c7c3193a41a47d25c6e82', 267),
    ('eas-module01b-existing-project-20261202-r1', '7d727d9800f39e60c54bb954eba9d84a2b6b1e8004e627134143bb5cef56a416', 442),
]:
    manifest = r.parent / name / 'SHA256SUMS.txt'
    assert sha(manifest) == pin, name
    rows = manifest.read_text().splitlines()
    assert len(rows) == count
    for line in rows:
        digest, relative = line.split('  ', 1)
        assert (repo / relative).resolve().is_relative_to(repo)
        assert sha(repo / relative) == digest, relative
    packages.append({'name': name, 'entries': count, 'status': 'PASS'})
status = subprocess.run(['git', '-c', 'core.fsmonitor=false', 'status', '--porcelain=v1', '--untracked-files=no'],
    cwd=repo, capture_output=True, text=True, timeout=60, check=True)
assert status.stdout == (r.parent / 'automatic-approval-20261202-r1/GIT-AFTER.txt').read_text(), 'Tracked original files changed'
with zipfile.ZipFile(r / 'docs/checkpoints/physical-payment-before-20261204.zip') as z:
    old = list(csv.DictReader(io.StringIO(z.read('docs/ORIGINAL-PLAN-DECISIONS.csv').decode('utf-8-sig'))))
new = list(csv.DictReader((r / 'docs/ORIGINAL-PLAN-DECISIONS.csv').open(encoding='utf-8')))
assert [v for v in old if v['identifier'].startswith(('D02', 'D04'))] == [v for v in new if v['identifier'].startswith(('D02', 'D04'))]
report = {'status': 'PASS', 'packages': packages, 'protected': safety, 'tracked_original_git_status_unchanged': True,
    'D02_D04_decisions_unchanged': True, 'services_started': 0, 'production_operations': 0, 'main_XAMPP_database_operations': 0}
out.open('x', encoding='utf-8').write(json.dumps(report, indent=2) + '\n')
print(json.dumps(report))
