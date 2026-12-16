"""One read-only process-generation observation, not a RAM poll/DB connection."""
from pathlib import Path
import datetime,json,sys
r=Path(__file__).resolve().parents[1]
sys.path.insert(0,str(r.parent/'tools'))
from WindowsOwnedProcess import identity
expected=json.loads((r/'docs/verification/NATIVE-RESOURCE-SESSION-20261203-2305.json').read_text())['main_xampp_database']
v=identity(expected['process_id_before_and_after'])
out={'status':'UNVERIFIED','production_operations':False,'database_connections':0,'database_contents':'NOT INSPECTED','services_started_or_stopped':0}
if v:
    line=v.get('CommandLine','').replace('\\','/').lower()
    d=datetime.datetime.fromisoformat(expected['creation_date_utc_before_and_after']);ticks=((d.toordinal()-1)*86400+d.hour*3600+d.minute*60+d.second)*10000000+d.microsecond*10
    out.update({'process_id':v['ProcessId'],'executable':v.get('ExecutablePath'),'creation_ticks':v.get('CreationTicks'),'expected_creation_ticks':ticks,
        'main_defaults_configuration_present':'c:/xampp/mysql/bin/my.ini'in line,
        'disposable_configuration_present':'oroconnect-unified-'in line})
    same=v.get('ExecutablePath')==expected['executable']and v.get('CreationTicks')==ticks
    out['observed_same_generation']=same
    if same and out['main_defaults_configuration_present']and not out['disposable_configuration_present']:out['status']='PASS'
p=r/'docs/verification/ENGINEERING-PROCESS-IDENTITY.json'
with p.open('x',encoding='utf-8')as f:json.dump(out,f,indent=2);f.write('\n')
print(json.dumps(out));raise SystemExit(0 if out['status']=='PASS'else 1)
