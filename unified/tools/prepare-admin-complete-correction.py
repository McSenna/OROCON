"""Coherent frontend-only correction over preserved, accepted R9."""
from pathlib import Path
import ast,hashlib,io,json,re,shutil,tarfile
B=Path(__file__).resolve().parents[1]
P=B/'releases/production-chart-schedule-20261209-r1'
O=B/'releases/production-admin-complete-20261209-r1'
C=B/'frontend/.build-private/admin-complete-correction-compile-20261209-r1'
def sha(raw):return hashlib.sha256(raw).hexdigest()
def encode(v):return(json.dumps(v,separators=(',',':'))+'\n').encode()
def function(source,name,replacement):
 start=source.index('def '+name+'(');end=source.index('\ndef ',start+4)
 return source[:start]+replacement.rstrip()+'\n'+source[end:]
def main():
 assert not O.exists(),'PRESERVE_EXISTING_COHERENT_CORRECTION'
 assert sha((P/'REVIEW-SHA256SUMS.txt').read_bytes())=='4c9ed7e51698f2414fd76baf546062d805960d52cede7e03b2817a4bc71e0c44'
 prior={v['path']:v for v in json.loads((P/'BASE-SOURCE-INVENTORY.json').read_bytes())}
 prior.update({v['path']:v for v in json.loads((P/'PATCH-INVENTORY.json').read_bytes())})
 inventory=encode(list(prior.values()))
 files={}
 for p in C.rglob('*'):
  if p.is_file():
   name='public/'+p.relative_to(C).as_posix()
   if name not in prior or sha(p.read_bytes())!=prior[name]['sha256']:files[name]=p
 assert len(files)==3 and 'public/index.html'in files
 assert len([p for p in files if p.endswith('.js')])==1 and len([p for p in files if p.endswith('.css')])==1
 js=next(p for n,p in files.items()if n.endswith('.js')).read_text(encoding='utf-8')
 assert 'LOCAL FICTIONAL FIXTURE'not in js and 'DEMO Linked Accounts'not in js
 assert all(v in js for v in ['https://oroconnect.tech/api/index.php','The server recovered the previous schedule','Manage document prices','Registration submissions','Identity workflow locked pending authorization','/downloads/android-release.json'])
 O.mkdir();patch=[];members=[]
 for name,p in sorted(files.items()):
  q=O/'payload'/name;q.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(p,q)
  patch.append({'path':name,'bytes':q.stat().st_size,'sha256':sha(q.read_bytes())});members.append('payload/'+name)
 (O/'BASE-SOURCE-INVENTORY.json').write_bytes(inventory)
 (O/'PATCH-INVENTORY.json').write_bytes(encode(patch));members.append('PATCH-INVENTORY.json')
 s=(P/'operator.py').read_text(encoding='utf-8')
 s=s.replace("ROOT=Path('/root/oroconnect-backups/official-chart-schedule-20261209-r1')","ROOT=Path('/root/oroconnect-backups/official-admin-complete-20261209-r1')")
 s=s.replace("BASE=Path('/opt/oroconnect-official-release-20261209-r8')","BASE=Path('/opt/oroconnect-official-release-20261209-r9')")
 s=s.replace("NEXT=Path('/opt/oroconnect-official-release-20261209-r9')","NEXT=Path('/opt/oroconnect-official-release-20261209-r10')")
 s=s.replace("CUTOVER=Path('/root/oroconnect-backups/official-operational-ui-20261209-r1')","CUTOVER=Path('/root/oroconnect-backups/official-chart-schedule-20261209-r1')")
 s=re.sub(r"^BASE_MANIFEST='[a-f0-9]+'$","BASE_MANIFEST='"+sha(inventory)+"'",s,flags=re.M)
 for old,new in {'a7a00f0da0a447f0a5d4ed5f02bc6663':'9a8ba4d61d39412f9012d25aec7a5036','7c8c6540be9f48a3a8b59f347c1eceb6':'fc51c290c88f414f83d0c2473b117f3a','f1ca1411a9ec45b7bc41b8391fe17eb7':'dc84deba1aac4215b7781d92be6029b5'}.items():s=s.replace(old,new)
 s=function(s,'prior_vhost_pins',"""def prior_vhost_pins():
    return {'oroconnect.conf':'1d1a10b68856ce2ebef460afc3046c1e9526d397a335798fc56615e418a6f7b0',
        'oroconnect-ssl.conf':'f52f510ab57ef04d444bcef0e418844d013195e9400b967ddc59c8d548558626'}
""")
 start=s.index("        trusted(Path('/var/www/oroconnect/backend-next/services/AppointmentWorkflowService.php')")
 end=s.index('        inventory=json.loads',start)
 s=s[:start]+s[end:]
 old="require(name in ('backend/services/AppointmentWorkflowService.php', 'public/assets/index-CjRlH8XQ.js', 'public/index.html'),'EXACT_CHART_SCHEDULE_FILES_REQUIRED')"
 assert old in s
 s=s.replace(old,'require(name in '+repr(tuple(sorted(files)))+",'EXACT_COHERENT_FRONTEND_FILES_REQUIRED')")
 s=s.replace("'database_connections':1","'database_connections':0")
 s=s.replace('CHART_AND_LEGACY_SCHEDULE_CORRECTION','ADMIN_COMPLETE_UI_CORRECTION').replace('CHART_SCHEDULE','ADMIN_COMPLETE_UI').replace('.oro-chart-schedule-r1.tmp','.oro-admin-complete-r1.tmp')
 assert '/usr/bin/mariadb'not in s and 'sql='not in s and 'payload/backend/'not in s
 ast.parse(s);(O/'operator.py').write_text(s,encoding='utf-8',newline='\n');members.append('operator.py')
 notes='''OROCONNECT COHERENT ADMIN UI CORRECTION -- ORIGINAL WEBSITE ONLY
Create immutable R10 over exact accepted R9. Three public files: HTML, JS and CSS.
No backend, database, account, attachment, schedule, fee, model or APK changes.
Existing R5/final encrypted backups, migration and relationship evidence reused.
Full local audit:19 routes at1440/390 widths,38 screenshots;0 render errors,
0 page overflow,0 unexpected API routes,0 writes or identity requests. These are
clearly marked fictional local fixtures, not live transaction acceptance.
Confirmed fixes: document-pricing button placement/styling, transaction refresh
button styling, Officials header/checkbox consistency, recovered-schedule notice,
intake header, disabled identity-control appearance and unknown pending-review
badge shown as an em dash rather than an invented zero. Backend gates unchanged.
DEMO stays absent. Native Tesseract/YuNet/SFace and manual review are retained.
Real identity activation and missing document policy actions remain restricted.
Preserve the original signed v11 download alias/metadata/cache while its physical
launch failure is investigated independently. This packet does not rebuild APKs.
Verify exact source, vhosts, services and protected runtime before any routing.
Routing rollback only; never restore an old database. No inference or email test,
service restart, dependency install, paid service, or automatic retry.
Administrator root execution is required for protected routing. Existing repair
authorization applies; this is not a new institutional approval or build approval.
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
 stage=stage.replace('oroconnect-production-chart-schedule-20261209-r1.tar','oroconnect-production-admin-complete-20261209-r1.tar').replace('official-chart-schedule-20261209-r1','official-admin-complete-20261209-r1').replace('CHART_SCHEDULE','ADMIN_COMPLETE_UI')
 (O/'STAGE-AND-APPLY.COMMAND.txt').write_text(stage,encoding='utf-8',newline='\n')
 upload=(P/'owner_upload.py').read_text(encoding='utf-8').replace('oroconnect-production-chart-schedule-20261209-r1.tar','oroconnect-production-admin-complete-20261209-r1.tar').replace('CHART_SCHEDULE','ADMIN_COMPLETE_UI').replace('1239041',str((O/'patch.tar').stat().st_size+1))
 assert str((O/'patch.tar').stat().st_size+1)in upload
 (O/'owner_upload.py').write_text(upload,encoding='utf-8',newline='\n')
 result={'status':'COHERENT_ADMIN_UI_PACKET_PREPARED_NOT_DEPLOYED','review_sha256':sha(review.encode()),'command_sha256':sha(stage.encode()),'archive_sha256':sha((O/'patch.tar').read_bytes()),'archive_bytes':(O/'patch.tar').stat().st_size,'transfer_manifest_sha256':sha(transfer.encode()),'base_manifest_sha256':sha(inventory),'files':patch,'database_connections':0,'new_eas_builds':0}
 (O/'PREPARATION.json').write_bytes(encode(result));print(json.dumps(result),flush=True)
if __name__=='__main__':main()
