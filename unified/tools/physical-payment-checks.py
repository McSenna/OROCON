"""Focused offline checks. No MariaDB, HTTP server, APK, provider or production."""
from pathlib import Path
import json, os, subprocess, sys
import re

root = Path(__file__).resolve().parents[1]
out = root / 'docs/verification/physical-payment-20261204-r1'
group = sys.argv[1]
suffix = sys.argv[2] if len(sys.argv) == 3 else ''
if suffix and not re.fullmatch('r[2-9][0-9]*', suffix):
    raise SystemExit('EXPLICIT_REPORT_SUFFIX_REQUIRED')
report = out / (group + suffix + '-final.json')
if report.exists():
    raise SystemExit('RESULT_ALREADY_EXISTS_USE_NEW_EXPLICIT_REPORT_NAME')
node = 'C:/Program Files/nodejs/node.exe'
php = ['C:/xampp/php/php.exe', '-n', '-d', 'extension_dir=C:/xampp/php/ext']
sql = php + sum((['-d', 'extension=' + name] for name in ['pdo_sqlite', 'mbstring', 'gd', 'fileinfo', 'openssl', 'curl']), [])
env = {k: v for k, v in os.environ.items() if not k.startswith('OROCONNECT_')}
jobs = []
if group == 'php':
    for name in ['DocumentPhysicalPaymentTest', 'DocumentCashierWorkflowTest', 'DocumentCashierExportTest',
                 'UnifiedServicesCompletionTest', 'DocumentCatalogPdfTest', 'ServiceAnalyticsCompletionTest',
                 'TrustedExchangeGapTest', 'RegistrationIntakeJsonTest']:
        command = php if name == 'RegistrationIntakeJsonTest' else sql
        jobs.append((name, command + ['backend/tests/' + name + '.php'], root))
    for name in ['DocumentFinanceService', 'UnifiedServerAuthority', 'RegistrationIntakeJson', 'DocumentServiceCatalog', 'PaymentRecordPdf']:
        jobs.append(('syntax-' + name, php + ['-l', 'backend/services/' + name + '.php'], root))
    for path in ['backend/controllers/UnifiedServicesController.php', 'backend/routes/api.php', 'backend/tests/DocumentPhysicalPaymentTest.php']:
        jobs.append(('syntax-' + Path(path).stem, php + ['-l', path], root))
elif group == 'admin':
    jobs.append(('mounted-admin', [node, 'node_modules/vitest/vitest.mjs', 'run',
        'src/pages/DocumentFinance.race.test.jsx', 'src/pages/DocumentPhysicalPayment.race.test.jsx',
        'src/admin/documents/DocumentQueue.race.test.jsx', '--maxWorkers=1'], root / 'frontend'))
    jobs.append(('admin-lint', [node, 'node_modules/eslint/bin/eslint.js',
        'src/pages/DocumentFinance.jsx', 'src/pages/DocumentFinance.race.test.jsx', 'src/pages/DocumentPhysicalPayment.race.test.jsx',
        'src/admin/documents/DocumentPriceManagement.jsx', 'src/admin/documents/documentMoney.js',
        'src/admin/documents/DocumentQueue.jsx', 'src/admin/documents/DocumentQueue.race.test.jsx'], root / 'frontend'))
elif group == 'mobile':
    jobs.append(('mobile-regression', [node, '--test', '--test-concurrency=1', 'tests/documentNavigation.test.cjs',
        'tests/documentWorkflow.test.cjs', 'tests/documentPurposeWorkflow.test.cjs', 'tests/unifiedSecurity.test.cjs',
        'tests/releaseBuildConfig.test.cjs', 'tests/documentStatusHistory.test.cjs'], root / 'mobile'))
    jobs.append(('mobile-typescript', [node, 'node_modules/typescript/bin/tsc', '--noEmit'], root / 'mobile'))
    jobs.append(('mobile-lint', [node, 'node_modules/eslint/bin/eslint.js', 'src/screens/RequestDocumentScreen.tsx',
        'tests/documentNavigation.test.cjs'], root / 'mobile'))
elif group == 'repair':
    jobs.append(('UnifiedServicesCompletionTest', sql + ['backend/tests/UnifiedServicesCompletionTest.php'], root))
    jobs.append(('RegistrationIntakeJsonTest', php + ['backend/tests/RegistrationIntakeJsonTest.php'], root))
elif group == 'collection':
    jobs.append(('DocumentPhysicalPaymentTest', sql + ['backend/tests/DocumentPhysicalPaymentTest.php'], root))
    jobs.append(('syntax-DocumentFinanceService', php + ['-l', 'backend/services/DocumentFinanceService.php'], root))
    jobs.append(('syntax-DocumentPhysicalPaymentTest', php + ['-l', 'backend/tests/DocumentPhysicalPaymentTest.php'], root))
else:
    raise SystemExit('UNKNOWN_OFFLINE_GROUP')
results = []
for name, args, cwd in jobs:
    filename = group + suffix + '-' + name + '.txt'
    with (out / filename).open('x', encoding='utf-8') as log:
        try:
            code = subprocess.run(args, cwd=cwd, env=env, stdout=log, stderr=subprocess.STDOUT, timeout=150).returncode
        except subprocess.TimeoutExpired:
            code = 'TIMEOUT'
    results.append({'name': name, 'exit_code': code, 'output': filename})
    print(json.dumps(results[-1]), flush=True)
    report.write_text(json.dumps(results, indent=2) + '\n', encoding='utf-8')
raise SystemExit(any(row['exit_code'] != 0 for row in results))
