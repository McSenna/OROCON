"""Review exact R11/candidate differences and only the affected core semantics."""
from pathlib import Path
import difflib,hashlib,json,os,subprocess,tarfile,tempfile
B=Path(__file__).resolve().parents[2]
O=B/'docs/verification/v17-core-source-review-20261211-r3'
assert not O.exists(),'PRESERVE_CORE_SOURCE_REVIEW'
pins={'backend/helpers/security.php':'0147b80154185709c64250c8a653967a6522cd6be5c757c2172776f48ae152fd',
 'backend/controllers/AppointmentController.php':'d3b48141a9cb092415d9a2c35b33be8330eeeae666cc142d346faea3a8c0bbe6',
 'backend/services/local/LocalApplicationComposition.php':'c4085c6ffcec2b01f3a28b627c554ed068ac40e88b533a7518ed39ff3a4217c4'}
target=B/'releases/official-coordinated-deployment-20261211-r6/payload'
old={}
with tarfile.open(B/'releases/production-source-20261209-r1/source.tar')as tf:
 for name,pin in pins.items():
  raw=tf.extractfile(name).read();assert hashlib.sha256(raw).hexdigest()==pin
  old[name]=raw
O.mkdir();diffs={}
for name,raw in old.items():
 new=(target/name).read_bytes();diffs[name]=''.join(difflib.unified_diff(raw.decode().splitlines(True),new.decode().splitlines(True),fromfile='exact-R11/'+name,tofile='candidate/'+name))
 (O/(Path(name).stem+'.diff')).write_text(diffs[name],encoding='utf-8')
def inverse_local(raw):
 s=raw.decode().replace("require_once __DIR__.'/../BasicRegistrationProductionPolicy.php';\n",'')
 s=s.replace('CoreReleasePolicy::active($c)||BasicRegistrationProductionPolicy::active($c)','CoreReleasePolicy::active($c)')
 s=s.replace('if($official&&(CoreReleasePolicy::active($c))&&', 'if($official&&CoreReleasePolicy::active($c)&&')
 return s.encode()
assert inverse_local((target/'backend/services/local/LocalApplicationComposition.php').read_bytes())==old['backend/services/local/LocalApplicationComposition.php']
appointment=(target/'backend/controllers/AppointmentController.php').read_bytes()
appointment_inverse=b''.join(line for line in appointment.splitlines(keepends=True)if line.rstrip(b'\r\n')!=b"require_once __DIR__ . '/../services/AppointmentCalendarDay.php';")
assert appointment_inverse.replace(
 b"$days[]=AppointmentCalendarDay::present($v);",
 b"$days[]=['date'=>$date,'available'=>!$v['settings']['is_unavailable']&&$v['available_count']>0];")==old['backend/controllers/AppointmentController.php']
php=['C:/xampp/php/php.exe','-n','-d','memory_limit=96M','-d','zend.exception_ignore_args=1']
env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','EXPO_','AWS_'))}
fixture=r'''<?php
final class UnifiedDevelopment {public static function configuration():array{return ['environment'=>'genuine-development'];}}
final class CoreReleasePolicy {const ORIGIN='https://oroconnect.tech';public static function active(array $c):bool{return true;}}
final class BasicRegistrationProductionPolicy {public static function active(array $c):bool{throw new RuntimeException('Inactive basic branch evaluated');}}
define('OROCONNECT_UNIFIED_ACTIVE',true);require $argv[1];
$c=oroconnect_security_config();$cookie=oroconnect_cookie_options(['HTTPS'=>'on'],$c);
echo json_encode(['config'=>$c,'cookie'=>$cookie,'tls'=>oroconnect_request_https(['HTTPS'=>'on'],$c),
 'spoofed_tls'=>oroconnect_request_https(['HTTPS'=>'off','REMOTE_ADDR'=>'127.0.0.1','HTTP_X_FORWARDED_PROTO'=>'https'],$c)]);
'''
f=O/'fictional-core-security.php';f.write_text(fixture,encoding='utf-8')
oldfile=O/'R11-security.php';oldfile.write_bytes(old['backend/helpers/security.php'])
values=[]
for path in (oldfile,target/'backend/helpers/security.php'):
 p=subprocess.run(php+[str(f),str(path.resolve())],env=env,capture_output=True,timeout=12,creationflags=subprocess.CREATE_NO_WINDOW)
 assert p.returncode==0,'CORE_SECURITY_FIXTURE_FAILED'
 values.append(json.loads(p.stdout))
assert values[0]==values[1] and values[1]['cookie']['secure']and values[1]['cookie']['path']=='/api'and not values[1]['spoofed_tls']
helper=target/'backend/services/AppointmentCalendarDay.php'
assert helper.read_bytes()==(B/'backend/services/AppointmentCalendarDay.php').read_bytes()
p=subprocess.run(php+[str(B/'backend/tests/AppointmentCalendarDayTest.php')],env=env,capture_output=True,timeout=12,creationflags=subprocess.CREATE_NO_WINDOW)
(O/'calendar-test.log').write_bytes(p.stdout+p.stderr)
assert p.returncode==0,'AFFECTED_CALENDAR_PRESENTATION_TEST_FAILED'
result=dict(status='EXACT_R11_CORE_SOURCE_DIFFERENCES_REVIEWED_PASS',
 exact_old_source_hashes_match_owner_readback=True,changed_critical_files=list(pins),
 security_core_cookie_tls_and_origin_behavior_identical=True,basic_branch_not_evaluated_under_core=True,
 local_orobot_only_adds_basic_scope_support=True,appointment_change_only_calendar_presentation=True,
 affected_calendar_test=p.stdout.decode().strip(),booking_and_concurrency_source_unchanged=True,
 source_changed=False,production_changed=False,providers_called=False)
(O/'RESULT.json').write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8');print(json.dumps(result))
