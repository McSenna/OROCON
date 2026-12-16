"""Finish unstarted APK publication with the verified SFTP copy, preserving failures."""
from pathlib import Path
import hashlib,json
B=Path(__file__).resolve().parents[1];P=B/'releases/android-publication-v11-direct';OUT=B/'releases/android-publication-v11-sftp'
def sha(b):return hashlib.sha256(b).hexdigest()
def main():
    result=json.loads((OUT/'RESULT.json').read_bytes());assert result['status']=='ACTUAL_VERIFIED_APK_SFTP_UPLOAD_PASS_NOT_PUBLISHED'
    pin=sha((P/'operator.py').read_bytes());review=sha((P/'REVIEW-SHA256SUMS.txt').read_bytes())
    source=r'''from pathlib import Path
import hashlib,json,os,re,stat,sys
ROOT=Path('/root/oroconnect-backups/official-android-publication-20261209-r1')
require=lambda v,c: None if v else (_ for _ in ()).throw(RuntimeError(c))
require(os.geteuid()==0 and os.uname().nodename.split('.')[0]=='srv2145834','EXPECTED_ROOT_HOST_REQUIRED')
def trusted(p,pin=None,uid=0,mode=0o400,limit=4194304):
 s=p.lstat();require(p.resolve()==p and stat.S_ISREG(s.st_mode)and s.st_uid==uid and s.st_nlink==1 and stat.S_IMODE(s.st_mode)==mode and s.st_size<=limit,'EXACT_FILE_CUSTODY_REQUIRED')
 raw=p.read_bytes()
 if pin:require(hashlib.sha256(raw).hexdigest()==pin,'EXACT_FILE_PIN_REQUIRED')
 return raw
s=ROOT.lstat();require(ROOT.resolve()==ROOT and stat.S_ISDIR(s.st_mode)and s.st_uid==0 and stat.S_IMODE(s.st_mode)==0o700,'PRIVATE_ROOT_CUSTODY_REQUIRED')
review=trusted(ROOT/'REVIEW-SHA256SUMS.txt',REVIEW_PIN)
for line in review.decode().splitlines():
 pin,name=line.split('  ',1)
 if name!='public/OroConnect.apk':trusted(ROOT/name,pin)
operator=trusted(ROOT/'operator.py',OPERATOR_PIN)
require(not os.path.lexists(ROOT/'ATTEMPT.json')and not os.path.lexists(ROOT/'SFTP-CONTINUATION-ATTEMPT.json')and not os.path.lexists(ROOT/'public/OroConnect.apk'),'PUBLICATION_NOT_YET_ATTEMPTED_REQUIRED')
failed=ROOT/'public/OroConnect.apk.partial';trusted(failed,hashlib.sha256(b'').hexdigest(),limit=0)
parent=Path('/home/oroconnect/oroconnect-apk-sftp-20261209-r1');s=parent.lstat()
require(parent.resolve()==parent and stat.S_ISDIR(s.st_mode)and s.st_uid==1000 and stat.S_IMODE(s.st_mode)==0o700,'PRIVATE_SFTP_PARENT_REQUIRED')
body=trusted(parent/'OroConnect.apk',APK_SHA,uid=1000,mode=0o600,limit=APK_BYTES)
require(len(body)==APK_BYTES,'EXACT_VERIFIED_APK_BYTES_REQUIRED')
fd=os.open(ROOT/'SFTP-CONTINUATION-ATTEMPT.json',os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o600)
with os.fdopen(fd,'w')as f:json.dump({'operation':'FINISH_UNSTARTED_PUBLICATION_FROM_VERIFIED_SFTP','sha256':APK_SHA,'prior_http403_preserved':True,'automatic_retry':False},f)
temp=ROOT/'public/OroConnect.apk.sftp.partial';fd=os.open(temp,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o400)
with os.fdopen(fd,'wb')as f:f.write(body);f.flush();os.fsync(f.fileno())
trusted(temp,APK_SHA,limit=APK_BYTES);os.link(temp,ROOT/'public/OroConnect.apk',follow_symlinks=False);temp.unlink()
print('VERIFIED_SFTP_APK_STAGED_PRIOR_FAILURES_PRESERVED_NOT_YET_PUBLISHED',flush=True)
ns={'__name__':'pinned_publication_first_execution'};exec(compile(operator,'PINNED_PUBLICATION_OPERATOR','exec'),ns)
repair=Path('/root/oroconnect-backups/official-pressure-ui-20261209-r1')
if os.path.lexists(repair/'RESULT.json'):
 d=json.loads(trusted(repair/'RESULT.json',mode=0o600))
 require(d.get('status')=='PRESSURE_SAFE_QWEN_AND_OPERATIONAL_UI_DEPLOYED_ACCEPTANCE_PENDING'and d.get('source_root')=='/opt/oroconnect-official-release-20261209-r8'and d.get('runner_sha256')==PRESSURE_RUNNER_PIN,'ADMITTED_PRESSURE_UI_RECEIPT_REQUIRED')
 original=ns['expected_vhosts']
 def admitted_vhosts(release):
  if release!='r8':return original(release)
  values=d.get('new_vhost_hashes');require(isinstance(values,dict)and set(values)=={'oroconnect.conf','oroconnect-ssl.conf'}and all(re.fullmatch('[a-f0-9]{64}',v)for v in values.values()),'RECORDED_CORRECTED_VHOST_PINS_REQUIRED')
  return values
 ns['expected_vhosts']=admitted_vhosts
sys.argv=[str(ROOT/'operator.py'),'--review-sha256',REVIEW_PIN]
raise SystemExit(ns['main']())
'''
    substitutions={'REVIEW_PIN':repr(review),'OPERATOR_PIN':repr(pin),'APK_SHA':repr(result['sha256']),'APK_BYTES':str(result['bytes']),'PRESSURE_RUNNER_PIN':repr(sha((B/'local-ai/release_orobot.py').read_bytes()))}
    for k,v in substitutions.items():source=source.replace(k,v)
    compile(source,'reviewed_sftp_publication_continuation','exec')
    command="(\nset +x\nset +v\nset -eu\numask 077\nif /usr/bin/timeout --foreground 180s /usr/bin/python3 -I -S -B - <<'ORO_VERIFIED_SFTP_PUBLICATION_CONTINUATION'\n"+source+"ORO_VERIFIED_SFTP_PUBLICATION_CONTINUATION\nthen oro_apk_exit=0; else oro_apk_exit=$?; fi\nprintf 'OFFICIAL_APK_PUBLICATION_CONTINUATION_EXIT_CODE=%s\\n' \"$oro_apk_exit\"\nexit \"$oro_apk_exit\"\n)\n"
    target=OUT/'FINISH-PUBLICATION.COMMAND.txt';assert not target.exists();target.write_text(command,encoding='utf-8',newline='\n')
    notes={'status':'VERIFIED_SFTP_PUBLICATION_CONTINUATION_READY_NOT_EXECUTED','command_sha256':sha(command.encode()),'source_review_sha256':review,'operator_sha256':pin,'apk_sha256':result['sha256'],'apk_bytes':result['bytes'],'prior_failures_preserved':True,'new_builds':0,'production_changed':False}
    (OUT/'CONTINUATION-REVIEW.json').write_text(json.dumps(notes,indent=2)+'\n',encoding='utf-8');print(json.dumps(notes))
if __name__=='__main__':main()
