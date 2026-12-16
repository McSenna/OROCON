"""Run actual workflow services against existing in-memory fictional fixtures only."""
from pathlib import Path
import hashlib, json, subprocess, time

BASE = Path(__file__).resolve().parents[1]
OUT = BASE / 'docs/verification/local-baseline-20261209/service-automation'
PHP = Path('C:/xampp/php/php.exe')
OUT.mkdir(parents=True, exist_ok=True)
result = OUT / 'RESULT.json'
if result.exists():
    raise SystemExit('PRESERVE_EXISTING_AUTOMATION_RESULT_NO_IMPLICIT_REPEAT')
command = [str(PHP), '-n', '-d', 'extension_dir=C:/xampp/php/ext']
for extension in ('pdo_sqlite', 'mbstring', 'gd', 'fileinfo'):
    command += ['-d', 'extension=' + extension]
admission = subprocess.run(command + ['-r',
    'echo json_encode([PDO::getAvailableDrivers(),extension_loaded("gd"),extension_loaded("fileinfo")]);'],
    capture_output=True, text=True, timeout=15, check=True)
if json.loads(admission.stdout) != [['sqlite'], True, True]:
    raise SystemExit('ISOLATED_PHP_EXTENSION_ADMISSION_REQUIRED')
reports = []
for name in ('AppointmentAutomationTest.php', 'ComplaintAutomationTest.php', 'DocumentEligibilityCompletionTest.php'):
    source = BASE / 'backend/tests' / name
    started = time.monotonic()
    run = subprocess.run(command + [str(source)], cwd=BASE, capture_output=True,
                         text=True, timeout=120)
    (OUT / (name + '.log')).write_text(run.stdout + run.stderr, encoding='utf-8')
    receipts = []
    for line in run.stdout.splitlines():
        try:
            value = json.loads(line)
        except ValueError:
            continue
        if isinstance(value, dict):
            receipts.append(value)
    passed = run.returncode == 0 and bool(receipts) and all(v.get('status') == 'PASS' for v in receipts)
    reports.append({'test': name, 'source_sha256': hashlib.sha256(source.read_bytes()).hexdigest(),
        'exit_code': run.returncode, 'status': 'PASS' if passed else 'FAIL',
        'seconds': round(time.monotonic() - started, 2), 'receipts': receipts})
    print(json.dumps(reports[-1]), flush=True)
report = {'status': 'PASS' if all(v['status'] == 'PASS' for v in reports) else 'FAIL',
    'scope': 'ISOLATED_SQLITE_IN_MEMORY_FICTIONAL_WORKFLOW_SERVICES', 'tests': reports,
    'production_connections': 0, 'production_writes': 0, 'provider_calls': 0,
    'real_resident_data': False, 'mariadb_concurrency_tested': False,
    'mobile_end_to_end_tested': False, 'physical_device_tested': False}
result.write_text(json.dumps(report, indent=2) + '\n', encoding='utf-8')
raise SystemExit(0 if report['status'] == 'PASS' else 1)
