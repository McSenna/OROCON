"""One bounded read-only existing SSH diagnostic; never prints journal messages."""
from pathlib import Path
import json,subprocess
remote=r'''
import json,subprocess
p=subprocess.run(['/usr/bin/journalctl','-u','oroconnect-orobot.service','-n','100','--no-pager','-o','json'],capture_output=True,text=True,timeout=8)
categories={k:False for k in ['memory_or_oom','native_guard','cpu_limit','deadline','permission','address_in_use','model_load','signal','segmentation','disk_full','exit_failure']}
patterns={'memory_or_oom':['out of memory','oom','memory budget','memory limit'],'native_guard':['native guard','native_guard','safety guard','guard_stop','resource_guard'],'cpu_limit':['cpu limit','cpu budget','cpu quota'],'deadline':['deadline','timed out','timeout'],'permission':['permission denied'],'address_in_use':['address already in use'],'model_load':['failed to load model','error loading model'],'signal':['signal','sigterm','sigkill'],'segmentation':['segmentation','sigsegv'],'disk_full':['no space left'],'exit_failure':['status=1/failure','failed with result']}
timestamps=[];records=0
for line in p.stdout.splitlines():
 try:d=json.loads(line)
 except ValueError:continue
 if not isinstance(d,dict):continue
 records+=1;msg=str(d.get('MESSAGE','')).lower()
 for k,needles in patterns.items():categories[k]|=any(x in msg for x in needles)
 if '__REALTIME_TIMESTAMP'in d:timestamps.append(d['__REALTIME_TIMESTAMP'])
print(json.dumps({'status':'QWEN_STOP_JOURNAL_FIXED_CATEGORIES_ONLY','journal_exit_code':p.returncode,'entries_inspected':records,'latest_timestamp':max(timestamps)if timestamps else None,'categories':categories,'raw_messages_printed':False,'new_model_request':False,'services_started':False}))
'''
args=['C:/Windows/System32/OpenSSH/ssh.exe','-T','-F','NUL','-i','C:/Users/USER/.ssh/id_ed25519','-o','UserKnownHostsFile=C:/Users/USER/.ssh/known_hosts','-o','IdentitiesOnly=yes','-o','BatchMode=yes','-o','StrictHostKeyChecking=yes','-o','UpdateHostKeys=no','-o','ConnectTimeout=10','-o','ConnectionAttempts=1','-o','ClearAllForwardings=yes','-o','ForwardAgent=no','oroconnect@76.13.183.204',"/usr/bin/timeout 12s /usr/bin/python3 -I -S -B -c '"+remote.replace("'","'\"'\"'")+"'"]
p=subprocess.run(args,capture_output=True,text=True,timeout=25)
assert p.returncode==0,'READ_ONLY_SSH_DIAGNOSTIC_UNCONFIRMED'
d=json.loads(p.stdout)
root=Path(__file__).resolve().parents[1]/'docs/verification/official-local-integration-20261208-r1'
with (root/'OROBOT-SERVICE-STOP-DIAGNOSTIC.json').open('x',encoding='utf-8')as f:json.dump(d,f,indent=2);f.write('\n')
print(json.dumps(d))
