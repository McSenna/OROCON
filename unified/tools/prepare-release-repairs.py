"""Exact four-file R11 correction over preserved R10. No live execution."""
from pathlib import Path
import ast,hashlib,io,json,re,shutil,tarfile
B=Path(__file__).resolve().parents[1]
P=B/'releases/production-admin-complete-20261209-r1'
O=B/'releases/production-release-repairs-20261209-r1'
C=B/'frontend/.build-private/android-availability-compile-20261209-r1'
sha=lambda b:hashlib.sha256(b).hexdigest()
encode=lambda v:(json.dumps(v,separators=(',',':'))+'\n').encode()
def replace_function(s,name,new):
 start=s.index('def '+name+'(');end=s.index('\ndef ',start+4)
 return s[:start]+new.rstrip()+'\n'+s[end:]
def main():
 assert not O.exists(),'PRESERVE_EXISTING_RELEASE_REPAIR_PACKET'
 assert sha((P/'REVIEW-SHA256SUMS.txt').read_bytes())=='37a82d028dfc8ec4dd95ce32777b24ef70e8419afc676707efd0185bbd3f01e1'
 prior={v['path']:v for v in json.loads((P/'BASE-SOURCE-INVENTORY.json').read_bytes())}
 prior.update({v['path']:v for v in json.loads((P/'PATCH-INVENTORY.json').read_bytes())})
 inventory=encode(list(prior.values()));files={}
 for p in C.rglob('*'):
  if p.is_file():
   name='public/'+p.relative_to(C).as_posix()
   if name not in prior or sha(p.read_bytes())!=prior[name]['sha256']:files[name]=p
 assert len(files)==2 and 'public/index.html'in files and sum(n.endswith('.js')for n in files)==1
 for name in ['backend/controllers/NotificationController.php','backend/services/ScheduledNotificationTime.php']:files[name]=B/name
 js=next(p for n,p in files.items()if n.endswith('.js')).read_text(encoding='utf-8')
 assert 'confirmed startup failure'in js and 'https://oroconnect.tech/api/index.php'in js
 assert 'LOCAL FICTIONAL FIXTURE'not in js and 'DEMO Linked Accounts'not in js
 visual=json.loads((B/'docs/verification/android-availability-20261209-r1/RESULT.json').read_bytes())
 assert visual['status']=='LOCAL_BUILT_AVAILABILITY_VISUAL_PASS'and len(visual['results'])==4
 assert all(v['notice_present']and v['download_links']==0 and not v['horizontal_page_overflow']for v in visual['results'])
 admission=json.loads((B/'docs/verification/official-local-integration-20261208-r1/R10-AVAILABILITY-ADMISSION.json').read_bytes())
 assert all(v['matches']for v in admission['public_source_checks'])and all(v['r10_routing_present']for v in admission['vhosts'])
 O.mkdir();members=[];patch=[]
 for name,p in sorted(files.items()):
  q=O/'payload'/name;q.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(p,q)
  patch.append({'path':name,'bytes':q.stat().st_size,'sha256':sha(q.read_bytes())});members.append('payload/'+name)
 (O/'BASE-SOURCE-INVENTORY.json').write_bytes(inventory)
 (O/'PATCH-INVENTORY.json').write_bytes(encode(patch));members.append('PATCH-INVENTORY.json')
 s=(P/'operator.py').read_text(encoding='utf-8')
 s=s.replace("ROOT=Path('/root/oroconnect-backups/official-admin-complete-20261209-r1')","ROOT=Path('/root/oroconnect-backups/official-release-repairs-20261209-r1')")
 s=s.replace("BASE=Path('/opt/oroconnect-official-release-20261209-r9')","BASE=Path('/opt/oroconnect-official-release-20261209-r10')")
 s=s.replace("NEXT=Path('/opt/oroconnect-official-release-20261209-r10')","NEXT=Path('/opt/oroconnect-official-release-20261209-r11')")
 s=s.replace("CUTOVER=Path('/root/oroconnect-backups/official-chart-schedule-20261209-r1')","CUTOVER=Path('/root/oroconnect-backups/official-admin-complete-20261209-r1')")
 s=re.sub(r"^BASE_MANIFEST='[a-f0-9]+'$","BASE_MANIFEST='"+sha(inventory)+"'",s,flags=re.M)
 pins={v['name']:v['sha256']for v in admission['vhosts']}
 s=replace_function(s,'prior_vhost_pins','def prior_vhost_pins():\n    return '+repr(pins)+'\n')
 s=re.sub(r"name in \('public/assets/index-BRFPCv1I.css'.*?\),'EXACT_COHERENT_FRONTEND_FILES_REQUIRED'","name in "+repr(tuple(sorted(files)))+",'EXACT_REPAIR_FILES_REQUIRED'",s)
 s=s.replace("require(len(patches)==3,'EXACT_THREE_ADMIN_COMPLETE_UI_FILES_REQUIRED')","require(len(patches)==4,'EXACT_FOUR_RELEASE_REPAIR_FILES_REQUIRED')")
 for name,d in admission['services'].items():
  assert d['ActiveState']=='active'and d['InvocationID']in s,'UNCHANGED_ADMITTED_SERVICE_REQUIRED'
 extra="""
    for item in json.loads(trusted(ROOT/'PATCH-INVENTORY.json',mode=0o400)):
        if item['path'].startswith('public/'):
            route='/' if item['path']=='public/index.html' else '/'+item['path'][7:]
            require(sha(get(route,200))==item['sha256'],'SERVED_PUBLIC_FILE_PIN_REQUIRED')
    meta=json.loads(get('/downloads/android-release.json',200))
    require(meta.get('sha256')=='a9dce84d651dea51d81b531f7b4c2ef4ccb1fe49e46faf302e911a8418e98925'
        and meta.get('version_code')==11 and meta.get('package')=='com.oroconnect.mobile','PRESERVED_APK_METADATA_REQUIRED')
    get('/downloads/OroConnect.apk',200,True)
"""
 s=s.replace('\ndef main():','\n'+extra+'\ndef main():')
 s=s.replace('ADMIN_COMPLETE_UI','RELEASE_REPAIRS').replace('.oro-admin-complete-r1.tmp','.oro-release-repairs-r1.tmp')
 ast.parse(s)
 assert 'len(patches)==4'in s and 'ScheduledNotificationTime.php'in s
 (O/'operator.py').write_text(s,encoding='utf-8',newline='\n');members.append('operator.py')
 notes='''OROCONNECT FOUR-FILE RELEASE REPAIR -- EXISTING OFFICIAL WEBSITE/API
Immutable R11 over exact R10: public HTML/JS, NotificationController and strict
ScheduledNotificationTime helper. CSS, design, other source and private config stay.
The known failed v11 SHA is not advertised for installation. The public homepage
and download page show its confirmed startup problem. The original APK bytes,
stable alias, original signer and previous publication evidence remain preserved.
No replacement APK, cloud build, signing key access or device acceptance claimed.
Later build metadata must separately report PASSED runtime status before promotion.
Schedule-record dates now require a real future Manila datetime-local value;
relative dates, rolled calendar values and server-timezone dependence are rejected.
No old rows are rewritten and no scheduled provider/worker is enabled. Dispatch
remains unavailable pending its separate safe implementation and acceptance.
Local checks:30 public UI cases;4 actual desktop/mobile built-page screenshots;
18 strict time cases and42 controller/authorization/persistence containment checks.
One mobile-home all-images flag includes offscreen lazy images: not an all-image
acceptance claim. Existing image sources/CSS are unchanged; visible artwork reviewed.
R10 signed-in UI owner results retain policy locks, styled controls and no overflow.
Three false heading results are a h1-only audit-selector defect: these pages use h2.
Preserve database/accounts/permissions/uploads, migration/backups, Qwen caps/runtime,
identity/document restrictions and DEMO removal. No SQL or service/model restart.
Operator has exact source/vhost/private-runtime checks, one attempt and guarded
routing-only rollback. An Apache reload applies routing; no database restore.
Authorized root administrator execution is necessary. Existing repair authorization
applies; this is not institutional approval or permission for another EAS build.
'''
 (O/'RUN-SHEET.txt').write_text(notes,encoding='utf-8',newline='\n');members.append('RUN-SHEET.txt')
 review=''.join(sha((O/n).read_bytes())+'  '+n+'\n'for n in sorted(members))
 (O/'REVIEW-SHA256SUMS.txt').write_text(review,encoding='utf-8',newline='\n')
 with tarfile.open(O/'patch.tar','x',format=tarfile.USTAR_FORMAT)as tar:
  for name in sorted(members+['REVIEW-SHA256SUMS.txt']):
   raw=(O/name).read_bytes();i=tarfile.TarInfo(name);i.size=len(raw);i.mode=0o400;i.uid=i.gid=0;i.mtime=0;tar.addfile(i,io.BytesIO(raw))
 transfer=''.join(sha((O/n).read_bytes())+'  '+n+'\n'for n in ['patch.tar','REVIEW-SHA256SUMS.txt'])
 (O/'TRANSFER-SHA256SUMS.txt').write_text(transfer,encoding='utf-8',newline='\n')
 stage=(P/'STAGE-AND-APPLY.COMMAND.txt').read_text(encoding='utf-8')
 for key,value in [('SIZE',str((O/'patch.tar').stat().st_size)),('ARCHIVE',repr(sha((O/'patch.tar').read_bytes()))),('REVIEW',repr(sha(review.encode()))),('ALLOWED',repr(set(members+['REVIEW-SHA256SUMS.txt'])))]:stage=re.sub('^'+key+'=.*$',lambda _m:key+'='+value,stage,flags=re.M)
 stage=stage.replace('oroconnect-production-admin-complete-20261209-r1.tar','oroconnect-production-release-repairs-20261209-r1.tar').replace('official-admin-complete-20261209-r1','official-release-repairs-20261209-r1').replace('ADMIN_COMPLETE_UI','RELEASE_REPAIRS')
 (O/'STAGE-AND-APPLY.COMMAND.txt').write_text(stage,encoding='utf-8',newline='\n')
 upload=(P/'owner_upload.py').read_text().replace('oroconnect-production-admin-complete-20261209-r1.tar','oroconnect-production-release-repairs-20261209-r1.tar').replace('ADMIN_COMPLETE_UI','RELEASE_REPAIRS').replace('1290241',str((O/'patch.tar').stat().st_size+1))
 (O/'owner_upload.py').write_text(upload,encoding='utf-8',newline='\n')
 result={'status':'FOUR_FILE_RELEASE_REPAIRS_PREPARED_NOT_DEPLOYED','review_sha256':sha(review.encode()),'command_sha256':sha(stage.encode()),'archive_sha256':sha((O/'patch.tar').read_bytes()),'archive_bytes':(O/'patch.tar').stat().st_size,'transfer_manifest_sha256':sha(transfer.encode()),'base_manifest_sha256':sha(inventory),'files':patch,'database_writes':0,'new_eas_builds':0}
 (O/'PREPARATION.json').write_bytes(encode(result));print(json.dumps(result))
if __name__=='__main__':main()
