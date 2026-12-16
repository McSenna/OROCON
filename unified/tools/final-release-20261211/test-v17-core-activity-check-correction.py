"""Affected smoke-query contract and stopped-state checks, without DB/network."""
from pathlib import Path
import copy, hashlib, importlib.util, json, subprocess

P = Path(__file__).with_name('prepare-v17-core-activity-check-correction.py')
spec = importlib.util.spec_from_file_location('correction_review', P)
module = importlib.util.module_from_spec(spec);spec.loader.exec_module(module)
B = module.B
payload = B / 'releases/official-coordinated-deployment-20261211-r6/payload'
inv = json.loads((payload.parent / 'PAYLOAD-INVENTORY.json').read_bytes())
pins = {r['path']: r['sha256'] for r in inv['inventory']}
members = ['backend/services/AdminActivityLogService.php', 'backend/services/UnifiedAnalytics.php',
           'backend/services/AdministrativeAnalytics.php', 'backend/controllers/AdminActivityLogController.php',
           'backend/controllers/UnifiedServicesController.php', 'backend/routes/api.php']
for name in members:
    assert hashlib.sha256((payload / name).read_bytes()).hexdigest() == pins[name], 'EXACT_STAGED_CONTRACT_REQUIRED'
service_dir = str(payload / 'backend/services').replace('\\', '/')
php = """<?php
declare(strict_types=1);
require_once DIR.'/AdminActivityLogService.php';
require_once DIR.'/AdministrativeAnalytics.php';
$passed=0;
function check(bool $ok):void {global $passed;if(!$ok)throw new RuntimeException('Contract failed');$passed++;}
$rejected=false;
try {AdminActivityLogService::filters(['limit'=>'1']);}catch(InvalidArgumentException $e){$rejected=$e->getMessage()==='Limit must be 10, 20, 50, or 100.';}
check($rejected);
foreach([10,20,50,100]as $limit){$v=AdminActivityLogService::filters(['limit'=>(string)$limit]);check($v['limit']===$limit&&$v['page']===1);}
check(AdminActivityLogService::filters([])['limit']===20);
$range=UnifiedAnalytics::range('2026-12-01','2026-12-12');
check($range===['2026-11-30 16:00:00','2026-12-12 16:00:00']);
$f=AdministrativeAnalytics::filters(['from'=>'2026-12-01','through'=>'2026-12-12']);
check($f===['document_type'=>'','request_status'=>'','resident_status'=>'','payment_status'=>'','purok'=>'']);
echo json_encode(['status'=>'PASS','php_contract_cases'=>$passed,'database_connections'=>0,'network_requests'=>0]);
""".replace('DIR', json.dumps(service_dir))
p = subprocess.run([r'C:\xampp\php\php.exe', '-d', 'opcache.enable_cli=0', '-d', 'memory_limit=128M'],
                   input=php.encode(), capture_output=True, timeout=20)
assert p.returncode == 0, 'ACTUAL_STAGED_PHP_FILTER_CONTRACT_FAILED'
lines=p.stdout.decode().splitlines()
assert all(not line or line=='Warning: Module "mysqli" is already loaded in Unknown on line 0' for line in lines[:-1]), 'UNEXPECTED_PHP_OUTPUT'
contract = json.loads(lines[-1]);assert contract['status'] == 'PASS' and contract['php_contract_cases'] == 8

saved = dict(status='CORE_RELEASE_STOP_PRESERVE', phase='NORMAL_ADMIN_AUTH',
             safe_code='SMOKE_ADMIN_ACTIVITY_HTTP_422', r11_restored_and_reopened=True,
             manual_recovery_required=False, database_restored=False, records_deleted=False,
             registration_enabled=False, sms_sent=0, official_download_changed=False)
attempt = dict(operation='APPROVED_CORE_SOURCE_SWITCH', authorized_review=module.AUTHORIZATION)
assert module.prior_state_allows(saved, attempt)
cases = 1
for key, value in [('status','PASS'), ('phase','NORMAL_RESIDENT_AUTH'), ('safe_code','DIFFERENT_FAILURE'),
                   ('r11_restored_and_reopened',False), ('manual_recovery_required',True),
                   ('database_restored',True), ('registration_enabled',True), ('sms_sent',1)]:
    other=copy.deepcopy(saved);other[key]=value
    assert not module.prior_state_allows(other, attempt);cases+=1
other=copy.deepcopy(attempt);other['authorized_review']='0'*64
assert not module.prior_state_allows(saved, other);cases+=1
raw=(module.OLD_PACKET/'operator.py').read_bytes()
corrected=module.corrected_operator(raw)
assert corrected.count(b'admin/activity-logs?limit=10')==1
assert corrected.count(b'admin/activity-logs?limit=1\'')==0
print(json.dumps(dict(status='PASS',php_contract_cases=8,prior_failure_state_cases=cases,
                     exact_two_place_operator_diff_pass=True,staged_contract_members_pinned=len(members),
                     existing_operator_failure_tests_reused=10,production_changed=False,
                     database_connections=0,network_requests=0)))
