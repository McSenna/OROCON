"""One ordinary SFTP upload in a new private directory; preserve all old attempts."""
from pathlib import Path
import hashlib,json,subprocess
B=Path(__file__).resolve().parents[1];R=B/'releases/android-20261209-r6';OUT=B/'releases/android-publication-v11-sftp'
REMOTE='/home/oroconnect/oroconnect-apk-sftp-20261209-r1'
def main():
    assert not OUT.exists(),'PRESERVE_EXISTING_SFTP_ATTEMPT'
    v=json.loads((R/'APK-VERIFICATION.json').read_bytes());apk=R/v['filename']
    with apk.open('rb')as f:assert hashlib.file_digest(f,'sha256').hexdigest()==v['sha256']
    OUT.mkdir();(OUT/'ATTEMPT.json').write_text(json.dumps({'verified_apk_sha256':v['sha256'],'remote_private_directory':REMOTE,'automatic_retry':False})+'\n')
    options=['-F','NUL','-i','C:/Users/USER/.ssh/id_ed25519','-o','UserKnownHostsFile=C:/Users/USER/.ssh/known_hosts','-o','IdentitiesOnly=yes','-o','BatchMode=yes','-o','StrictHostKeyChecking=yes','-o','UpdateHostKeys=no','-o','ConnectTimeout=10','-o','ConnectionAttempts=1','-o','ClearAllForwardings=yes','-o','ForwardAgent=no']
    def ssh(source):
        cmd="/usr/bin/timeout 15s /usr/bin/python3 -I -S -B -c '"+source.replace("'","'\"'\"'")+"'"
        p=subprocess.run(['C:/Windows/System32/OpenSSH/ssh.exe','-T',*options,'oroconnect@76.13.183.204',cmd],capture_output=True,text=True,timeout=25)
        assert p.returncode==0,'SFTP_CUSTODY_STEP_FAILED';return p.stdout
    ssh("import os,socket; assert os.getuid()==1000 and socket.gethostname().split('.')[0]=='srv2145834'; os.mkdir('"+REMOTE+"',0o700); os.chmod('"+REMOTE+"',0o700); print('PRIVATE_SFTP_DIRECTORY_CREATED')")
    try:
        p=subprocess.run(['C:/Windows/System32/OpenSSH/scp.exe','-B','-q',*options,apk.name,'oroconnect@76.13.183.204:'+REMOTE+'/OroConnect.apk'],cwd=R,capture_output=True,timeout=900)
        result={'scp_exit_code':p.returncode,'automatic_retry':False}
    except subprocess.TimeoutExpired:result={'scp_exit_code':124,'automatic_retry':False}
    if result['scp_exit_code']==0:
        code="from pathlib import Path; import os,stat,hashlib,json; p=Path('"+REMOTE+"/OroConnect.apk'); s=p.lstat(); assert p.resolve()==p and stat.S_ISREG(s.st_mode)and s.st_uid==1000 and s.st_nlink==1 and s.st_size=="+str(v['bytes'])+"; p.chmod(0o600); f=p.open('rb'); h=hashlib.file_digest(f,'sha256').hexdigest(); f.close(); assert h=='"+v['sha256']+"'; print(json.dumps({'status':'ACTUAL_VERIFIED_APK_SFTP_UPLOAD_PASS_NOT_PUBLISHED','bytes':s.st_size,'sha256':h,'production_changed':False}))"
        result.update(json.loads(ssh(code)))
    else:result['status']='SFTP_STOP_PRESERVE_NO_RETRY'
    (OUT/'RESULT.json').write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8');print(json.dumps(result),flush=True)
    return 0 if result['scp_exit_code']==0 else 1
if __name__=='__main__':raise SystemExit(main())
