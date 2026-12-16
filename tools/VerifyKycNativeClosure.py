"""Read-only private daemon/launcher observation; creates only a local report."""
import json,re,time
from pathlib import Path
from WindowsOwnedProcess import identity
ROOT=Path(__file__).resolve().parents[1];REPORT=ROOT/'reports/module01b-build-recovery';CACHE=ROOT/'.build/kyc-recovery-gradle'
outcomes=[p for p in REPORT.glob('NATIVE-*.json') if ('COMPILE' in p.name or p.name.startswith('NATIVE-DEBUG')) and not p.name.endswith('-PROCESS.json')]
outcomes=[p for p in outcomes if 'owned_launcher_exit_confirmed' in json.loads(p.read_text())]
latest_file=max(outcomes,key=lambda p:p.stat().st_mtime_ns);latest=json.loads(latest_file.read_text())
if not latest.get('owned_launcher_exit_confirmed') or latest.get('timed_out') and latest.get('timeout_graceful_stop_exit_code')!=0:raise RuntimeError('NATIVE_LAUNCHER_OUTCOME_UNCONFIRMED')
observations=[]
for log in (CACHE/'daemon/8.14.3').glob('daemon-*.out.log'):
    match=re.fullmatch(r'daemon-(\d+)\.out\.log',log.name);pid=int(match[1]);p=identity(pid)
    active=bool(p and 'GradleDaemon' in p['CommandLine'] and CACHE.as_posix().lower() in p['CommandLine'].replace('\\','/').lower())
    observations.append({'pid':pid,'private_registered_daemon_active':active})
if any(x['private_registered_daemon_active'] for x in observations):raise RuntimeError('PRIVATE_DAEMON_STILL_ACTIVE_NO_EXPORT')
r={'scope':'private Gradle registry daemon PIDs and latest owned launcher; not global process enumeration','latest_task_record':latest_file.name,'observations':observations,'owned_registered_daemons_active':0,'latest_launcher_exit_confirmed':True,'stop_commands_run':False,'production_operations':False}
with (REPORT/'NATIVE-FINAL-CLOSURE.json').open('x') as f:json.dump(r,f,indent=2)
print(json.dumps(r))
