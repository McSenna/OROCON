"""Seal the focused chart and verified legacy-schedule compatibility correction."""
from pathlib import Path
import hashlib,io,json,re,shutil,tarfile
B=Path(__file__).resolve().parents[1]
P=B/'releases/production-operational-ui-20261209-r1'
O=B/'releases/production-chart-schedule-20261209-r1'
C=B/'frontend/.build-private/chart-schedule-compile-20261209-r1'
def sha(b):return hashlib.sha256(b).hexdigest()
def encode(v):return (json.dumps(v,separators=(',',':'))+'\n').encode()
def replace_function(s,name,body):
 start=s.index('def '+name+'(');end=s.index('\ndef ',start+4)
 return s[:start]+body.rstrip()+'\n'+s[end:]
def main():
 assert not O.exists(),'PRESERVE_EXISTING_CORRECTION'
 assert sha((P/'REVIEW-SHA256SUMS.txt').read_bytes())=='7748eb7ef2b874bbdec135ff955b84c4815dbf0a14342638834d9c0c7b30e2c7'
 final={v['path']:v for v in json.loads((P/'BASE-SOURCE-INVENTORY.json').read_bytes())}
 final.update({v['path']:v for v in json.loads((P/'PATCH-INVENTORY.json').read_bytes())})
 inventory=encode(list(final.values()));assert sha(inventory)=='0f70cedee5e8b9e47d5fdf0705d0307bf7048009d34a1a86e19cfe225fe4366a'
 replacements={}
 for p in C.rglob('*'):
  if p.is_file():
   n='public/'+p.relative_to(C).as_posix()
   if n not in final or sha(p.read_bytes())!=final[n]['sha256']:replacements[n]=p
 assert len(replacements)==2 and 'public/index.html'in replacements
 replacements['backend/services/AppointmentWorkflowService.php']=B/'backend/services/AppointmentWorkflowService.php'
 js=next(v for n,v in replacements.items()if n.endswith('.js')).read_text(encoding='utf-8')
 assert 'DEMO Linked Accounts'not in js and 'Identity workflow locked pending authorization'in js
 assert 'Recent OCR Scans'in js and 'Registration submissions'in js
 O.mkdir();members=[];patch=[]
 for n,p in sorted(replacements.items()):
  target=O/'payload'/n;target.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(p,target)
  patch.append({'path':n,'bytes':target.stat().st_size,'sha256':sha(target.read_bytes())});members.append('payload/'+n)
 (O/'BASE-SOURCE-INVENTORY.json').write_bytes(inventory)
 (O/'PATCH-INVENTORY.json').write_bytes(encode(patch));members.append('PATCH-INVENTORY.json')
 s=(P/'operator.py').read_text(encoding='utf-8')
 s=s.replace("ROOT=Path('/root/oroconnect-backups/official-operational-ui-20261209-r1')","ROOT=Path('/root/oroconnect-backups/official-chart-schedule-20261209-r1')")
 s=s.replace("BASE=Path('/opt/oroconnect-official-release-20261209-r7')","BASE=Path('/opt/oroconnect-official-release-20261209-r8')")
 s=s.replace("NEXT=Path('/opt/oroconnect-official-release-20261209-r8')","NEXT=Path('/opt/oroconnect-official-release-20261209-r9')")
 s=s.replace("CUTOVER=Path('/root/oroconnect-backups/official-admin-integration-20261209-r2')","CUTOVER=Path('/root/oroconnect-backups/official-operational-ui-20261209-r1')")
 s=re.sub(r"^BASE_MANIFEST='[a-f0-9]+'$","BASE_MANIFEST='"+sha(inventory)+"'",s,flags=re.M)
 s=s.replace("'7a007f1962ee4abaa8d37e59e990de64'","'f1ca1411a9ec45b7bc41b8391fe17eb7'")
 s=replace_function(s,'prior_vhost_pins',"""def prior_vhost_pins():
    return {'oroconnect.conf':'89032c27132335dffbf033df170f0ee886aa5d363ac778b7abed7bfd06405e76',
        'oroconnect-ssl.conf':'b11a35b3378be1dcbabf240ae63b9bfe0c833e26353a12a569c44dd6387dfc8b'}
""")
 s=replace_function(s,'private_pins',"""def private_pins():
    p=Path('/etc/oroconnect/release-20261209-r1');directory(p,0o750,33)
    out={name:sha(trusted(p/name,mode=0o400,uid=33,gid=33,limit=65536))
        for name in ('runtime.json','approval.json','notifications.json','orobot-factory.json')}
    p=Path('/etc/oroconnect/release-20261209-r2');directory(p,0o750,33)
    raw=trusted(p/'runtime.json','7c6f640d7869aab4ed90149997ad65239d8d4fe24dfa980afd545dcae3135f1c',0o400,33,33,65536)
    ref=json.loads(raw)['local_application']['orobot_factory'];require(ref['path']==str(p/'orobot-factory.json'),'PRESSURE_FACTORY_BINDING_REQUIRED')
    factory=trusted(p/'orobot-factory.json',ref['sha256'],0o400,33,33,65536)
    require(json.loads(factory)['guard_sha256']=='40de63ca60c7548f62d67c04c814ed2a7b0a6dd2bc42e4584414c8399dd756c7','CORRECTED_PRESSURE_GUARD_REQUIRED')
    out.update({'r2/runtime.json':sha(raw),'r2/orobot-factory.json':sha(factory)});return out
""")
 s=replace_function(s,'patched_vhost',r'''def patched_vhost(raw):
    old=BASE.as_posix().encode();new=NEXT.as_posix().encode()
    require(old in raw and new not in raw,'BASE_ROUTING_REQUIRED')
    html=b'<Files "index.html">\nHeader always set Cache-Control "no-cache, must-revalidate"\n</Files>\n'
    block=trusted(Path('/root/oroconnect-backups/official-android-publication-20261209-r1/DOWNLOAD-BLOCK.txt'),'2b5c48e39a7ccaf66ced69926e7ea314a4c63caa03182aab03c3935c9ad6f68f',0o400)
    require(raw.count(html)==1 and raw.count(block)==1 and raw.count(b'Header always set Cache-Control "no-cache, must-revalidate"')==2,'SCOPED_HTML_AND_APK_CACHE_REQUIRED')
    require(raw.count(b'SetEnv OROCONNECT_UNIFIED_CONFIG /etc/oroconnect/release-20261209-r2/runtime.json')==1 and raw.count(b'SetEnv OROCONNECT_UNIFIED_CONFIG_SHA256 7c6f640d7869aab4ed90149997ad65239d8d4fe24dfa980afd545dcae3135f1c')==1,'UNCHANGED_PRESSURE_RUNTIME_BINDING_REQUIRED')
    return raw.replace(old,new)
''')
 s=re.sub(r"name in \([^\n]+\),'EXACT_OPERATIONAL_UI_FILES_REQUIRED'","name in "+repr(tuple(v['path']for v in patch))+",'EXACT_CHART_SCHEDULE_FILES_REQUIRED'",s)
 s=s.replace('EXACT_THREE_PUBLIC_FILES_REQUIRED','EXACT_THREE_CHART_SCHEDULE_FILES_REQUIRED')
 s=s.replace("services();before_private=private_pins()", "services();before_private=private_pins()\n        trusted(Path('/var/www/oroconnect/backend-next/services/AppointmentWorkflowService.php'),'2b438e4592c38a01cf068b26a42870075b3667a3b3a4a03277de10acf8b03d97')\n        sql=\"START TRANSACTION READ ONLY; SELECT 1 FROM appointment_settings s JOIN admin_action_audit_logs a ON a.action_type='appointment_settings_changed' AND JSON_UNQUOTE(JSON_EXTRACT(a.metadata_json,'$.date'))=s.date AND JSON_UNQUOTE(JSON_EXTRACT(a.metadata_json,'$.start_working_time'))=s.start_working_time AND JSON_UNQUOTE(JSON_EXTRACT(a.metadata_json,'$.end_working_time'))=s.end_working_time WHERE JSON_UNQUOTE(JSON_EXTRACT(a.metadata_json,'$.policy')) IS NULL LIMIT 1; ROLLBACK;\"\n        proof=command(['/usr/bin/mariadb','--no-defaults','--protocol=socket','--host=localhost','--user=root','--skip-password','--batch','--skip-column-names','--connect-timeout=3','--database=oro_live_v2','--execute='+sql],10)\n        require(proof.strip()==b'1','MATCHING_PRESERVED_SCHEDULE_AUDIT_REQUIRED')\n        command(['/usr/bin/php8.3','-n','-l',str(ROOT/'payload/backend/services/AppointmentWorkflowService.php')])")
 s=s.replace("'database_connections':0", "'database_connections':1")
 s=s.replace('OPERATIONAL_UI_RESTORATION','CHART_AND_LEGACY_SCHEDULE_CORRECTION').replace('.oro-operational-ui-r1.tmp','.oro-chart-schedule-r1.tmp')
 compile(s,'chart_schedule_operator','exec')
 (O/'operator.py').write_text(s,encoding='utf-8',newline='\n');members.append('operator.py')
 notes='''CHART AND PRESERVED APPOINTMENT SCHEDULE -- THREE FILES ONLY
Retain actual Recharts ResizeObserver measurements; initialize nine containers at
positive dimensions instead of the library's -1/-1 sentinel. No chart data, query,
statistics, style system, feature, dependency or published APK change.
Recover the original Monday-Saturday 08:00-17:00, 30-minute single-occupancy rules
only when a pre-policy appointment-settings audit matches an existing dated hours
row. Preserve all dated overrides, existing bookings, explicit newer policies and
unavailable announcements. Fresh unconfigured installations stay closed. No policy,
hours, break or capacity records are inserted or rewritten. The original service
had no separate break, holiday calendar or daily quota; none is invented. Its
historical bytes are pinned and the live audit/settings match is required before
any source or routing changes. Account/security/financial/KYC gates are unchanged.
The owner confirmed Monday-Saturday and authorized recovery of prior behavior.
Chart desktop/mobile real-component checks:14 original warnings,0 after correction;
positive charts, no overflow or render exceptions. Isolated appointment regression
checks pass. Public signed APK and original private configurations remain intact.
Create immutable R9 from verified R8; patch only JS, HTML and one PHP service.
Preserve both scoped cache blocks, APK alias and corrected private pressure binding.
Native PHP lint, read-only schedule proof, HTTPS/policy/auth/cache smoke and exact
service guards are required. Routing rollback only; no database restore, migration,
account rewrite, model restart, inference request, paid service or automatic retry.
Current verified encrypted backups and prior acceptance evidence are reused.
'''
 (O/'RUN-SHEET.txt').write_text(notes,encoding='utf-8',newline='\n');members.append('RUN-SHEET.txt')
 review=''.join(sha((O/n).read_bytes())+'  '+n+'\n'for n in sorted(members));(O/'REVIEW-SHA256SUMS.txt').write_text(review,encoding='utf-8',newline='\n')
 with tarfile.open(O/'patch.tar','x',format=tarfile.USTAR_FORMAT)as tar:
  for name in sorted(members+['REVIEW-SHA256SUMS.txt']):
   raw=(O/name).read_bytes();i=tarfile.TarInfo(name);i.size=len(raw);i.mode=0o400;i.uid=i.gid=0;i.mtime=0;tar.addfile(i,io.BytesIO(raw))
 transfer=''.join(sha((O/n).read_bytes())+'  '+n+'\n'for n in ['patch.tar','REVIEW-SHA256SUMS.txt']);(O/'TRANSFER-SHA256SUMS.txt').write_text(transfer,encoding='utf-8',newline='\n')
 stage=(P/'STAGE-AND-APPLY.COMMAND.txt').read_text(encoding='utf-8')
 stage=re.sub(r'^SIZE=\d+$','SIZE='+str((O/'patch.tar').stat().st_size),stage,flags=re.M)
 stage=re.sub(r"^ARCHIVE='[a-f0-9]+'$","ARCHIVE='"+sha((O/'patch.tar').read_bytes())+"'",stage,flags=re.M)
 stage=re.sub(r"^REVIEW='[a-f0-9]+'$","REVIEW='"+sha(review.encode())+"'",stage,flags=re.M)
 stage=re.sub(r'^ALLOWED=.*$','ALLOWED='+repr(set(members+['REVIEW-SHA256SUMS.txt'])),stage,flags=re.M)
 stage=stage.replace('oroconnect-production-operational-ui-20261209-r1.tar','oroconnect-production-chart-schedule-20261209-r1.tar').replace('official-operational-ui-20261209-r1','official-chart-schedule-20261209-r1').replace('ORO_OPERATIONAL_UI_STAGE_AND_APPLY','ORO_CHART_SCHEDULE_STAGE_AND_APPLY').replace('OPERATIONAL_UI_SOURCE','CHART_SCHEDULE_SOURCE').replace('OFFICIAL_OPERATIONAL_UI_EXIT_CODE','OFFICIAL_CHART_SCHEDULE_EXIT_CODE')
 (O/'STAGE-AND-APPLY.COMMAND.txt').write_text(stage,encoding='utf-8',newline='\n')
 upload=(P/'owner_upload.py').read_text(encoding='utf-8').replace('oroconnect-production-operational-ui-20261209-r1.tar','oroconnect-production-chart-schedule-20261209-r1.tar').replace('EXCLUSIVE_OPERATIONAL_UI_UPLOAD','EXCLUSIVE_CHART_SCHEDULE_UPLOAD').replace('1280001',str((O/'patch.tar').stat().st_size+1))
 assert str((O/'patch.tar').stat().st_size+1)in upload
 (O/'owner_upload.py').write_text(upload,encoding='utf-8',newline='\n')
 result={'status':'CHART_SCHEDULE_PACKET_PREPARED_NOT_DEPLOYED','review_sha256':sha(review.encode()),'command_sha256':sha(stage.encode()),'archive_sha256':sha((O/'patch.tar').read_bytes()),'archive_bytes':(O/'patch.tar').stat().st_size,'application_files':3,'base_manifest_sha256':sha(inventory),'base_files':len(final),'database_writes':0,'model_restart':False}
 (O/'PREPARATION.json').write_bytes(encode(result));print(json.dumps(result))
if __name__=='__main__':main()
