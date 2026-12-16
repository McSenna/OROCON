"""One private owner upload only; no root execution or live deployment."""
from pathlib import Path
import hashlib,json,os,shlex,subprocess
B=Path(__file__).resolve().parents[2]
R=B/'releases/v17-vps-inactive-staging-20261211-r1'
O=R/'OWNER-UPLOAD-RESULT.json';attempt=R/'OWNER-UPLOAD-ATTEMPT.json'
assert not O.exists()and not attempt.exists(),'PRESERVE_UPLOAD_NO_AUTOMATIC_RETRY'
review=json.loads((R/'OFFLINE-REVIEW.json').read_bytes());archive=R/'INACTIVE-STAGING.tar'
hashstate=hashlib.sha256()
with archive.open('rb')as stream:
    for chunk in iter(lambda:stream.read(1024**2),b''):hashstate.update(chunk)
assert hashstate.hexdigest()==review['transfer_sha256']and archive.stat().st_size==review['transfer_bytes'],'EXACT_TRANSFER_REQUIRED'
remote=r'''
import hashlib,json,os,sys
assert os.geteuid()==1000 and os.uname().nodename.split('.')[0]=='srv2145834','EXPECTED_OWNER_HOST_REQUIRED'
parent='/home/oroconnect';assert os.path.realpath(parent)==parent and os.stat(parent).st_uid==1000
path=REMOTE;fd=os.open(path,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o600)
total=0;digest=hashlib.sha256()
with os.fdopen(fd,'wb')as f:
 while True:
  b=sys.stdin.buffer.read(min(1048576,SIZE-total+1))
  if not b:break
  total+=len(b);assert total<=SIZE,'TRANSFER_BOUND_EXCEEDED'
  digest.update(b);f.write(b)
 f.flush();os.fsync(f.fileno())
assert total==SIZE and digest.hexdigest()==PIN,'TRANSFER_MISMATCH_PRESERVE'
print(json.dumps(dict(status='V17_INACTIVE_SOURCE_UPLOADED_VERIFIED_NOT_EXECUTED',bytes=total,sha256=digest.hexdigest(),root_execution=False,production_changed=False)))
'''
program='REMOTE='+repr(review['remote_archive'])+'\nSIZE='+repr(review['transfer_bytes'])+'\nPIN='+repr(review['transfer_sha256'])+'\n'+remote
compile(program,'<inactive-owner-upload>','exec')
args=['C:/Windows/System32/OpenSSH/ssh.exe','-T','-F','NUL','-i','C:/Users/USER/.ssh/id_ed25519',
 '-o','UserKnownHostsFile=C:/Users/USER/.ssh/known_hosts','-o','IdentitiesOnly=yes','-o','BatchMode=yes',
 '-o','StrictHostKeyChecking=yes','-o','UpdateHostKeys=no','-o','ConnectTimeout=10','-o','ConnectionAttempts=1',
 '-o','ClearAllForwardings=yes','-o','ForwardAgent=no','oroconnect@76.13.183.204',
 '/usr/bin/timeout --foreground 120s /usr/bin/python3 -I -S -B -c '+shlex.quote(program)]
with attempt.open('x',encoding='utf-8')as f:json.dump(dict(sha256=review['transfer_sha256'],bytes=review['transfer_bytes'],automatic_retry=False),f)
try:
    with archive.open('rb')as stream:
        p=subprocess.run(args,stdin=stream,capture_output=True,timeout=140,creationflags=subprocess.CREATE_NO_WINDOW)
    result=json.loads(p.stdout)
    assert p.returncode==0 and result['sha256']==review['transfer_sha256']and result['bytes']==review['transfer_bytes']
except Exception as e:result=dict(status='INACTIVE_UPLOAD_STOP_PRESERVE',error_type=type(e).__name__,automatic_retry=False,root_execution=False,production_changed=False)
with O.open('x',encoding='utf-8')as f:json.dump(result,f,indent=2);f.write('\n')
print(json.dumps(result));raise SystemExit(0 if result['status']=='V17_INACTIVE_SOURCE_UPLOADED_VERIFIED_NOT_EXECUTED'else 1)
