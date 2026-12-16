"""Prepare one allowlisted public scheduling-config read, no resident records."""
from pathlib import Path
import hashlib
B=Path(__file__).resolve().parents[1]
source=r'''from pathlib import Path
import hashlib,json,os,re,stat,subprocess
assert os.geteuid()==0 and os.uname().nodename.split('.')[0]=='srv2145834','EXPECTED_ROOT_HOST_REQUIRED'
def generations():
 out={}
 for name,pin in {'apache2.service':'a7a00f0da0a447f0a5d4ed5f02bc6663','mariadb.service':'7c8c6540be9f48a3a8b59f347c1eceb6'}.items():
  p=subprocess.run(['/usr/bin/systemctl','show',name,'--property=ActiveState,InvocationID','--no-pager'],capture_output=True,text=True,timeout=3,check=True);v=dict(x.split('=',1)for x in p.stdout.splitlines()if '='in x);assert v.get('ActiveState')=='active'and v.get('InvocationID')==pin,'CORE_GENERATION_CHANGED';out[name]=pin
 return out
before=generations();files=[]
for name in ('/var/www/oroconnect/backend-next/services/AppointmentWorkflowService.php','/var/www/oroconnect/backend-next/controllers/AppointmentController.php'):
 p=Path(name)
 if not p.exists():files.append({'path':name,'present':False});continue
 s=p.lstat();assert p.resolve()==p and stat.S_ISREG(s.st_mode)and s.st_uid==0 and s.st_nlink==1 and not s.st_mode&0o022 and s.st_size<=1048576,'LEGACY_SOURCE_CUSTODY_STOP'
 raw=p.read_bytes();text=raw.decode('utf-8');files.append({'path':name,'present':True,'sha256':hashlib.sha256(raw).hexdigest(),'legacy_opening_0800_literal':"'08:00:00'"in text,'legacy_closing_1700_literal':"'17:00:00'"in text,'legacy_30_minute_slots':'+30 minutes'in text,'sunday_only_closure_logic':'Sunday is closed.'in text,'legacy_single_overlap_exclusion':"$slot['start']<$row['end_time'] && $row['start_time']<$slot['end']"in text,'break_policy_identifier_present':'breaks'in text,'daily_capacity_identifier_present':'daily_capacity'in text,'source_executed':False})
sql="""SET SESSION TRANSACTION READ ONLY;
START TRANSACTION WITH CONSISTENT SNAPSHOT;
SELECT 'DATABASE',DATABASE();
SELECT 'SETTINGS_COUNT',COUNT(*) FROM appointment_settings;
SELECT 'DATED_HOURS',JSON_OBJECT('date',DATE_FORMAT(date,'%Y-%m-%d'),'opening',TIME_FORMAT(start_working_time,'%H:%i:%s'),'closing',TIME_FORMAT(end_working_time,'%H:%i:%s')) FROM appointment_settings ORDER BY date LIMIT 128;
SELECT 'AUDIT_SHAPES',JSON_OBJECT('action',action_type,'records',COUNT(*),'with_policy',COALESCE(SUM(JSON_CONTAINS_PATH(metadata_json,'one','$.policy')),0)) FROM admin_action_audit_logs WHERE action_type IN ('appointment_policy_changed','appointment_settings_changed') GROUP BY action_type;
SELECT 'EXPLICIT_POLICY',JSON_OBJECT('scope',action_type,'date',JSON_EXTRACT(metadata_json,'$.date'),'working_days',JSON_EXTRACT(metadata_json,'$.policy.working_days'),'opening_time',JSON_EXTRACT(metadata_json,'$.policy.opening_time'),'closing_time',JSON_EXTRACT(metadata_json,'$.policy.closing_time'),'duration_minutes',JSON_EXTRACT(metadata_json,'$.policy.duration_minutes'),'slot_capacity',JSON_EXTRACT(metadata_json,'$.policy.slot_capacity'),'daily_capacity',JSON_EXTRACT(metadata_json,'$.policy.daily_capacity'),'breaks',JSON_EXTRACT(metadata_json,'$.policy.breaks'),'closed',JSON_EXTRACT(metadata_json,'$.policy.closed'),'holiday',JSON_EXTRACT(metadata_json,'$.policy.holiday')) FROM admin_action_audit_logs WHERE action_type IN ('appointment_policy_changed','appointment_settings_changed') AND JSON_CONTAINS_PATH(metadata_json,'one','$.policy') ORDER BY id DESC LIMIT 128;
SELECT 'BLOCKED_DATE',DATE_FORMAT(date,'%Y-%m-%d') FROM appointment_announcements WHERE type='unavailable' ORDER BY date LIMIT 128;
COMMIT;
"""
p=subprocess.run(['/usr/bin/mariadb','--no-defaults','--protocol=socket','--user=root','--batch','--raw','--skip-column-names','--database=oro_live_v2'],input=sql,capture_output=True,text=True,timeout=12)
assert p.returncode==0,'READ_ONLY_SETTINGS_QUERY_UNCONFIRMED';assert len(p.stdout)<=131072,'CONFIGURATION_READ_BOUND'
rows=[]
for line in p.stdout.splitlines():
 kind,value=line.split('\t',1);assert kind in {'DATABASE','SETTINGS_COUNT','DATED_HOURS','AUDIT_SHAPES','EXPLICIT_POLICY','BLOCKED_DATE'},'PUBLIC_CONFIG_ALLOWLIST_REQUIRED'
 rows.append({'kind':kind,'value':json.loads(value)if kind in {'DATED_HOURS','AUDIT_SHAPES','EXPLICIT_POLICY'}else value})
assert rows[0]=={'kind':'DATABASE','value':'oro_live_v2'},'DATABASE_BINDING_REQUIRED';assert generations()==before,'CORE_GENERATION_CHANGED'
print(json.dumps({'status':'LEGACY_APPOINTMENT_CONFIGURATION_READ_ONLY','preserved_source':files,'public_scheduling_configuration':rows,'resident_rows_read':0,'appointment_rows_read':0,'audit_identity_fields_read':False,'database_connections':1,'database_writes':0,'source_executed':False,'files_changed':0,'services_started':False,'backup_decrypted':False},separators=(',',':')))
'''
compile(source,'legacy_scheduling_metadata','exec')
command="(\nset +x\nset +v\nset -eu\nif /usr/bin/timeout 30s /usr/bin/python3 -I -S -B - <<'ORO_LEGACY_SCHEDULING_CONFIGURATION'\n"+source+"ORO_LEGACY_SCHEDULING_CONFIGURATION\nthen oro_schedule_exit=0; else oro_schedule_exit=$?; fi\nprintf 'LEGACY_APPOINTMENT_CONFIGURATION_EXIT_CODE=%s\\n' \"$oro_schedule_exit\"\nexit \"$oro_schedule_exit\"\n)\n"
p=B/'tools/PRODUCTION-APPOINTMENT-LEGACY.READONLY.COMMAND.txt'
assert not p.exists(),'PRESERVE_EXISTING_LEGACY_CONFIGURATION_COMMAND'
p.write_text(command,encoding='utf-8',newline='\n');print(hashlib.sha256(p.read_bytes()).hexdigest())
