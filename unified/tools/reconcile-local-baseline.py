"""Inventory code, not operational data; compare legacy trees without copying them."""
from pathlib import Path
import collections, hashlib, json, os, re

BASE = Path(__file__).resolve().parents[1]
REPO = BASE.parents[2]
OUT = BASE / 'docs/verification/local-baseline-20261209'
OUT.mkdir(parents=True, exist_ok=True)
SKIP = {'node_modules', 'vendor', '.git', '.gradle', '.cxx', '.expo', 'build', 'dist',
        '.build-private', 'uploads', 'storage', 'backups', 'logs', 'private', 'captures',
        'evidence', '.idea', 'screenshots', 'models', '__pycache__', 'data'}
SUFFIXES = {'.php', '.sql', '.js', '.jsx', '.ts', '.tsx', '.cjs', '.mjs', '.css', '.html',
            '.kt', '.java', '.xml', '.gradle', '.kts', '.json', '.lock', '.properties',
            '.png', '.jpg', '.jpeg', '.svg', '.webp', '.ttf', '.otf', '.pro', '.sh', '.bat',
            '.py', '.ps1', '.cmake', '.in', '.template'}
DENY = re.compile(r'(?:^\.env(?:\.|$)|\.local\.|credentials|keystore|signing|google-services|local\.properties|runtime\.json|database\.ini|production\.env)', re.I)

def code_files(root):
    values = {}
    if not root.is_dir():
        return values
    for directory, dirs, names in os.walk(root, followlinks=False):
        dirs[:] = sorted(d for d in dirs if d not in SKIP and not d.lower().startswith(('.', 'uploads', 'private-', 'backup', 'resident-data'))
                         and not (Path(directory) / d).is_symlink()
                         and not os.path.isjunction(Path(directory) / d))
        for name in sorted(names):
            path = Path(directory) / name
            if DENY.search(name) or (path.suffix.lower() not in SUFFIXES and name not in {'gradlew','CMakeLists.txt'}) or path.is_symlink():
                continue
            if path.stat().st_size > 8 * 1024 * 1024:
                continue
            raw = path.read_bytes()
            values[path.relative_to(root).as_posix()] = {
                'bytes': len(raw), 'sha256': hashlib.sha256(raw).hexdigest()}
    return values

trees = {name: code_files(BASE / name) for name in ('frontend', 'backend', 'mobile', 'local-ai', 'tools/official-release-config')}
inventory = [{'path': component + '/' + name, **value}
             for component, files in trees.items() for name, value in sorted(files.items())]
comparison = {}
for component, files in trees.items():
    legacy = code_files(REPO / component)
    comparison[component] = {
        'legacy_only': sorted(legacy.keys() - files.keys()),
        'unified_only': sorted(files.keys() - legacy.keys()),
        'different': sorted(k for k in files.keys() & legacy.keys()
                            if files[k]['sha256'] != legacy[k]['sha256']),
        'identical': sum(files[k]['sha256'] == legacy[k]['sha256'] for k in files.keys() & legacy.keys()),
        'legacy_copied_into_working_tree': False,
        'interpretation': 'Differences are review candidates, not evidence of missing functionality.'}

route_text = (BASE / 'backend/routes/api.php').read_text(encoding='utf-8')
method = None
routes = []
for number, line in enumerate(route_text.splitlines(), 1):
    header = re.match(r"\s*'(GET|POST|PUT|PATCH|DELETE)'\s*=>\s*\[", line)
    if header:
        method = header[1]
    match = re.match(r"\s*'([^']+)'\s*=>\s*\[\s*'([^']+)'\s*,\s*'([^']+)'\s*\]", line)
    if not match:
        continue
    route, controller, action = match.groups()
    file = BASE / 'backend/controllers' / (controller + '.php')
    source = file.read_text(encoding='utf-8') if file.exists() else ''
    routes.append({'method': method, 'path': route, 'controller': controller, 'action': action,
        'line': number, 'controller_file_present': file.exists(),
        'declared_action_present': bool(re.search(r'\bfunction\s+' + re.escape(action) + r'\s*\(', source)),
        'functional_tested_by_inventory': False})
router = (BASE / 'frontend/src/router/Router.jsx').read_text(encoding='utf-8')
pages = [{'path': '/' + path.lstrip('/'), 'component': component}
         for path, component in re.findall(r'<Route\s+path="([^"]+)"\s+element=\{<([A-Za-z][\w]*)', router)
         if path != '*']
pages.append({'path': '/demo-accounts', 'component': 'DemoAccounts', 'private_testing_gate': True,
              'production_navigation_enabled': False})
reconciliation = []
# Read immutable packets in deployment order. Last patch for each source file wins.
latest = {}
for name in ('production-read-fixes-20261209-r1', 'production-finance-access-20261209-r1',
             'production-orobot-wire-20261209-r1', 'production-admin-ui-20261209-r1',
             'production-admin-integration-20261209-r2', 'production-operational-ui-20261209-r1',
             'production-chart-schedule-20261209-r1', 'production-admin-complete-20261209-r1',
             'production-release-repairs-20261209-r1'):
    packet = BASE / 'releases' / name / 'PATCH-INVENTORY.json'
    if not packet.exists():
        continue
    entries = json.loads(packet.read_text(encoding='utf-8'))
    if not isinstance(entries, list):
        raise RuntimeError('UNEXPECTED_PACKET_INVENTORY_SHAPE')
    for entry in entries:
        if entry['path'].startswith('backend/'):
            latest[entry['path']] = {**entry, 'packet': name}
for name, entry in sorted(latest.items()):
    local = BASE / name
    reconciliation.append({'path': name, 'last_packet': entry['packet'],
        'local_matches_last_accepted_patch': local.exists() and hashlib.sha256(local.read_bytes()).hexdigest() == entry['sha256'],
        'documented_unshipped_correction': name=='backend/controllers/NotificationController.php',
        'unshipped_reason': 'Strict recipient and payload validation; local only.' if name=='backend/controllers/NotificationController.php' else None})

effective={entry['path']:entry for entry in json.loads((BASE/'releases/production-release-repairs-20261209-r1/BASE-SOURCE-INVENTORY.json').read_text(encoding='utf-8'))}
for entry in json.loads((BASE/'releases/production-release-repairs-20261209-r1/PATCH-INVENTORY.json').read_text(encoding='utf-8')):
    effective[entry['path']]=entry
full_backend=[]
for name,entry in sorted(effective.items()):
    if not name.startswith('backend/') or name.startswith('backend/vendor/'):
        continue
    local=BASE/name
    full_backend.append({'path':name,'local_present':local.is_file(),
        'matches_effective_r11':local.is_file() and hashlib.sha256(local.read_bytes()).hexdigest()==entry['sha256'],
        'documented_unshipped_correction':name in {'backend/controllers/NotificationController.php','backend/services/MailService.php','backend/routes/api.php','backend/config/RegistrationHttpAdmission.php','backend/helpers/security.php','backend/integration/router.php','backend/controllers/PasswordRecoveryController.php','backend/services/PasswordRecoveryService.php'}})

def write(name, value):
    (OUT / name).write_text(json.dumps(value, indent=2) + '\n', encoding='utf-8')
write('SOURCE-INVENTORY.json', inventory)
write('LEGACY-COMPARISON.json', comparison)
write('IMPLEMENTED-SURFACES.json', {'web_routes': pages, 'api_routes': routes,
    'mobile_screens': sorted(k for k in trees['mobile'] if k.startswith('src/') and k.endswith(('Screen.tsx', 'Screens.tsx'))),
    'source_inventory_is_not_runtime_acceptance': True})
write('DEPLOYED-SOURCE-RECONCILIATION.json', reconciliation)
write('FULL-R11-BACKEND-RECONCILIATION.json',full_backend)
baseline = {'status': 'AUTHORITATIVE_ENGINEERING_WORKTREE_NOT_RELEASE_CANDIDATE',
    'source_root': 'development/defense2/unified', 'components': {k: k for k in trees},
    'production': {'release': 'R11', 'changes_paused_for_consolidated_local_verification': True,
        'owner_apply_exit_code': 0,
        'public_readback': 'docs/verification/android-availability-20261209-r1/PUBLIC-R11-EXACT-READBACK.json'},
    'inventory': 'docs/verification/local-baseline-20261209/SOURCE-INVENTORY.json',
    'unshipped_changes': ['Mobile native/configuration/navigation corrections; no verified v12 APK.',
        '37 actual mobile screen/Axios/CSRF/PHP/MariaDB checks passed for appointments,complaints and all three document forms. Canonical policies/fee acknowledgements,synthetic auto-approval,admin visibility and duplicate24h409 verified;native widgets substituted,not native startup acceptance. Separate labeled automation fixture preserves personal accounts and duplicate rules.',
        'Owner confirms production deployment is correct;local coherent navy/gold KPI/filter/finance UI redesign,batched analytics loading,snapshot-bound reporting and nested print scoping.314 distinct frontend assertions,38 populated route views,8 tone rechecks,3 empty views and4 print-media views accepted;one empty mobile view memory-blocked. Actual r2 compiled frontend served on localhost only.',
        'Password recovery rate-limit DATE_SUB syntax corrected after actual isolated MariaDB1064;development-only fictional email capture added. Dedicated accounts and ACL-validated private Notepad access helper prepared;normal password,OTP,CSRF,session and pending-status controls retained.',
        'Synthetic registration/KYC client transport and inner intake origin gate aligned to the explicit local profile;private upload deny-marker setup corrected. Actual mobile TypeScript client upload/Tesseract/review/captured OTP/pending submission and administrator visibility passed locally;no native or real identity activation inferred.',
        'Lightweight localhost-only continuation preserves fictional records without Metro or LAN listeners;Expo Go is optional and not a release-engineering blocker.',
        'Frontend schedule-record wall-time handling in Asia/Manila.',
        'Appointment settings saved-hours summary, explicit weekly-response validation and Manila calendar defaults; local mounted and desktop/mobile visual checks passed.',
        'Strict backend schedule recipient/payload validation.',
        'Correct placement of the existing SMTP command deadline on the SMTP object.',
        'Local scheduled-email queue, Gmail adapter, protected HTTP/CLI composition and existing administrator UI implemented and tested with inert providers; not enabled. REVIEW table DDL and reviewed private policy/unit activation remain unapplied.',
        'Selected-report printing scopes the current database report and excludes unrelated dashboard records and navigation; local mounted and browser print-media checks passed.',
        'Explicit expiring isolated RFC1918 LAN/Expo Go profile with real screen-capture protection for fictional development only; native camera implementation retained. New private local MariaDB and actual local API workflows accepted; no production connection.',
        'Runtime renderer reconciled to accepted protected credentials placement and pressure-safe Qwen runner, with explicit receipt-bound future targets.'],
    'current_runtime_renderer':'tools/official-release-config/OfficialCoreRuntimeConfiguration.php',
    'historical_operators':['tools/production-cutover-r1','tools/production-runtime-placement-r1','releases/production-*'],
    'historical_operator_rule':'Preserve as evidence. Do not execute old admission/switch operators against the current release or treat their source-bound rehearsal tests as the current regression suite.',
    'release_gates': ['Owner revised priority:version12 compatibility candidate from corrected current source may proceed through available prebuild checks without an exact version11 crash trace. No runtime success inferred.',
        'Available local workflow and rendered UI acceptance.',
        'One explicitly approved free-plan APK build after adequate verification.',
        'Original signer/package/API verification; physical-device acceptance remains separate.'],
    'excluded_from_inventory': ['Credentials, keys, dependencies, build output, resident data, uploads, private evidence, model binaries'],
    'legacy_trees': 'Reference only; never automatically overwrite this worktree or production.',
    'production_migration_repeated': False, 'new_eas_builds': 0}
(BASE / 'AUTHORITATIVE-BASELINE.json').write_text(json.dumps(baseline, indent=2) + '\n', encoding='utf-8')
summary = {'status': 'LOCAL_BASELINE_INVENTORIED', 'source_files': len(inventory),
    'components': {k: len(v) for k, v in trees.items()}, 'web_routes': len(pages), 'api_routes': len(routes),
    'missing_route_declarations': [v for v in routes if not v['controller_file_present'] or not v['declared_action_present']],
    'deployed_backend_patch_files_checked': len(reconciliation),
    'deployed_backend_mismatches': [v['path'] for v in reconciliation if not v['local_matches_last_accepted_patch']],
    'unexpected_deployed_backend_differences': [v['path'] for v in reconciliation if not v['local_matches_last_accepted_patch'] and not v['documented_unshipped_correction']],
    'effective_r11_backend_files_checked':len(full_backend),
    'effective_r11_backend_unexpected_differences':[v['path']for v in full_backend if not v['matches_effective_r11'] and not v['documented_unshipped_correction']],
    'production_changed': False}
write('BASELINE-RESULT.json', summary)
print(json.dumps(summary))
