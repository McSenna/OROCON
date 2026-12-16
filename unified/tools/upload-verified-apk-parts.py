"""One bounded transfer of exact verified APK chunks; no overwrite/retry/execution."""
from pathlib import Path
import concurrent.futures,hashlib,json,subprocess
B=Path(__file__).resolve().parents[1];R=B/'releases/android-20261209-r6';OUT=B/'releases/android-publication-v11-parts'
CHUNK=8*1024*1024
def sha(b):return hashlib.sha256(b).hexdigest()
def send(item,body):
    name=item['name'];pin=item['sha256'];maximum=item['bytes']+1
    code="import os,sys,socket,hashlib; assert socket.gethostname().split('.')[0]=='srv2145834' and os.getuid()==1000; p='/home/oroconnect/"+name+"'; assert os.path.realpath(os.path.dirname(p))=='/home/oroconnect' and os.stat('/home/oroconnect').st_uid==1000; fd=os.open(p,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o600); b=sys.stdin.buffer.read("+str(maximum)+"); assert len(b)=="+str(item['bytes'])+" and hashlib.sha256(b).hexdigest()=='"+pin+"'; f=os.fdopen(fd,'wb'); f.write(b); f.flush(); os.fsync(f.fileno()); f.close(); print('VERIFIED_APK_PART_UPLOAD_PASS')"
    args=['C:/Windows/System32/OpenSSH/ssh.exe','-T','-F','NUL','-i','C:/Users/USER/.ssh/id_ed25519','-o','UserKnownHostsFile=C:/Users/USER/.ssh/known_hosts','-o','IdentitiesOnly=yes','-o','BatchMode=yes','-o','StrictHostKeyChecking=yes','-o','UpdateHostKeys=no','-o','ConnectTimeout=10','-o','ConnectionAttempts=1','-o','ClearAllForwardings=yes','-o','ForwardAgent=no','oroconnect@76.13.183.204',"/usr/bin/timeout 110s /usr/bin/python3 -I -S -B -c '"+code.replace("'","'\"'\"'")+"'"]
    try:
        p=subprocess.run(args,input=body,capture_output=True,timeout=125)
        result={**item,'exit_code':p.returncode,'verified':p.returncode==0 and p.stdout.strip()==b'VERIFIED_APK_PART_UPLOAD_PASS','automatic_retry':False}
    except subprocess.TimeoutExpired:result={**item,'exit_code':124,'verified':False,'automatic_retry':False}
    with (OUT/(name+'.RESULT.json')).open('x',encoding='utf-8')as f:json.dump(result,f,indent=2);f.write('\n')
    print(json.dumps(result),flush=True);return result
def main():
    assert not OUT.exists(),'PRESERVE_EXISTING_CHUNK_TRANSFER_ATTEMPT'
    v=json.loads((R/'APK-VERIFICATION.json').read_bytes());apk=R/v['filename']
    with apk.open('rb')as f:assert hashlib.file_digest(f,'sha256').hexdigest()==v['sha256']
    OUT.mkdir();parts=[]
    with apk.open('rb')as f:
        i=0
        while body:=f.read(CHUNK):
            parts.append({'name':f'oroconnect-apk-v11-r6.part{i:02d}','bytes':len(body),'sha256':sha(body),'offset':i*CHUNK});i+=1
    manifest={'schema':'oroconnect.verified-apk-transfer-parts.v1','build_id':v['build_id'],'apk_sha256':v['sha256'],'apk_bytes':v['bytes'],'parts':parts,'max_parallel_transfers':2,'automatic_retry':False}
    with (OUT/'PARTS.json').open('x',encoding='utf-8')as f:json.dump(manifest,f,indent=2);f.write('\n')
    with apk.open('rb')as f,concurrent.futures.ThreadPoolExecutor(max_workers=2)as pool:
        for start in range(0,len(parts),2):
            futures=[]
            for item in parts[start:start+2]:
                f.seek(item['offset']);body=f.read(item['bytes']);assert sha(body)==item['sha256'];futures.append(pool.submit(send,item,body))
            results=[p.result()for p in futures]
            if not all(v['verified']for v in results):raise RuntimeError('PART_TRANSFER_STOP_PRESERVE_NO_RETRY')
    result={'status':'ALL_VERIFIED_APK_PARTS_UPLOADED_NOT_ASSEMBLED_NOT_PUBLISHED','parts':len(parts),'apk_sha256':v['sha256'],'apk_bytes':v['bytes'],'database_changes':False,'automatic_retry':False}
    with (OUT/'RESULT.json').open('x',encoding='utf-8')as f:json.dump(result,f,indent=2);f.write('\n')
    print(json.dumps(result),flush=True)
if __name__=='__main__':main()
