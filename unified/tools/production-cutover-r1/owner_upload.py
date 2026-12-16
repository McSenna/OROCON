"""ONLY after final approval: one exclusive private upload via existing SSH.
Does not execute the staged archive, install dependencies or start benchmark units.
"""
from pathlib import Path
import hashlib
import json
import subprocess
import sys
ROOT=Path(__file__).resolve().parent


def main():
    if len(sys.argv)!=2:raise RuntimeError('APPROVED_MANIFEST_SHA256_ARGUMENT_REQUIRED')
    manifest=ROOT/'TRANSFER-SHA256SUMS.txt'
    if hashlib.sha256(manifest.read_bytes()).hexdigest()!=sys.argv[1]:raise RuntimeError('REVIEW_MANIFEST_MISMATCH')
    expected={}
    for line in manifest.read_text().splitlines():
        pin,name=line.split('  ',1);expected[name]=pin
        if hashlib.sha256((ROOT/name).read_bytes()).hexdigest()!=pin:raise RuntimeError('REVIEW_FILE_CHANGED')
    archive=ROOT/'cutover.tar';body=archive.read_bytes();pin=expected['cutover.tar']
    receipt=ROOT/'OWNER-UPLOAD-RESULT.json'
    if receipt.exists():raise RuntimeError('UPLOAD_ALREADY_ATTEMPTED_NO_RETRY')
    # Create local attempt before SSH; preserve uncertainty on connection loss.
    with (ROOT/'OWNER-UPLOAD-ATTEMPT.json').open('x') as f:json.dump({'archive_sha256':pin,'no_retry':True},f)
    remote="import os,sys,socket,hashlib; assert socket.gethostname().split('.')[0]=='srv2145834' and os.getuid()==1000; p='/home/oroconnect/oroconnect-official-cutover-20261209-r1.tar'; assert os.path.realpath(os.path.dirname(p))=='/home/oroconnect' and os.stat('/home/oroconnect').st_uid==1000; fd=os.open(p,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o600); b=sys.stdin.buffer.read(337921); assert len(b)<337921; f=os.fdopen(fd,'wb'); f.write(b); f.flush(); os.fsync(f.fileno()); f.close(); assert hashlib.sha256(b).hexdigest()=='"+pin+"'; print('EXCLUSIVE_CUTOVER_OPERATOR_UPLOAD_VERIFIED_NOT_EXECUTED')"
    args=['C:/Windows/System32/OpenSSH/ssh.exe','-T','-F','NUL','-i','C:/Users/USER/.ssh/id_ed25519','-o','UserKnownHostsFile=C:/Users/USER/.ssh/known_hosts',
          '-o','IdentitiesOnly=yes','-o','BatchMode=yes','-o','StrictHostKeyChecking=yes','-o','UpdateHostKeys=no','-o','ConnectTimeout=10','-o','ConnectionAttempts=1',
          '-o','ClearAllForwardings=yes','-o','ForwardAgent=no','oroconnect@76.13.183.204',"/usr/bin/timeout 30s /usr/bin/python3 -I -S -B -c '"+remote.replace("'","'\"'\"'")+"'"]
    try:
        r=subprocess.run(args,input=body,capture_output=True,timeout=45)
        value={'exit_code':r.returncode,'stdout':r.stdout.decode(errors='replace')[:8192],'stderr':r.stderr.decode(errors='replace')[:8192],'no_retry':True}
    except subprocess.TimeoutExpired:value={'exit_code':124,'status':'UPLOAD_UNCERTAIN_PRESERVE_NO_RETRY'}
    with receipt.open('x') as f:json.dump(value,f,indent=2)
    print(json.dumps(value))
    return 0 if value['exit_code']==0 and 'EXCLUSIVE_CUTOVER_OPERATOR_UPLOAD_VERIFIED_NOT_EXECUTED' in value['stdout'] else 1


if __name__=='__main__':
    try:code=main()
    except Exception as e:print(json.dumps({'status':'UPLOAD_STOP_PRESERVE_NO_RETRY','error_class':type(e).__name__}));code=1
    sys.exit(code)
