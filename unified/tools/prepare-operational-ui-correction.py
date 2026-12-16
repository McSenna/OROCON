"""Freeze the existing operational UI restoration; never apply or migrate."""
from pathlib import Path
import hashlib,io,json,re,shutil,tarfile
BASE=Path(__file__).resolve().parents[1]
PRIOR=BASE/'releases/production-admin-integration-20261209-r2'
OUT=BASE/'releases/production-operational-ui-20261209-r1'
COMPILED=BASE/'frontend/.build-private/operational-ui-compile-20261209-r2'
def sha(raw):return hashlib.sha256(raw).hexdigest()
def encoded(v):return (json.dumps(v,separators=(',',':'))+'\n').encode()
def main():
    assert not OUT.exists(),'PRESERVE_EXISTING_PACKET'
    assert sha((PRIOR/'REVIEW-SHA256SUMS.txt').read_bytes())=='06dd9e245ef465473cccb35e13ca8f21fc513f92aab2c4fd086774b00e5062c2'
    for line in (PRIOR/'REVIEW-SHA256SUMS.txt').read_text().splitlines():
        pin,name=line.split('  ',1);assert sha((PRIOR/name).read_bytes())==pin
    final={v['path']:v for v in json.loads((PRIOR/'BASE-SOURCE-INVENTORY.json').read_bytes())}
    for v in json.loads((PRIOR/'PATCH-INVENTORY.json').read_bytes()):final[v['path']]=v
    assert len(final)==635
    inventory=encoded(list(final.values()));replacements={}
    for p in COMPILED.rglob('*'):
        if p.is_file():
            name='public/'+p.relative_to(COMPILED).as_posix()
            if name not in final or sha(p.read_bytes())!=final[name]['sha256']:replacements[name]=p
    assert len(replacements)==3 and 'public/index.html'in replacements
    javascript=next(p for n,p in replacements.items()if n.endswith('.js')).read_text(encoding='utf-8')
    css=next(p for n,p in replacements.items()if n.endswith('.css')).read_text(encoding='utf-8')
    for text in ['Recent Document Requests',"Today's Appointments",'oc-report-filters','Identity workflow locked pending authorization','Gmail OTP status','Recent OCR Scans','Verification Trend']:
        assert text in javascript,text
    assert 'DEMO Linked Accounts' not in javascript,'PRODUCTION_SYNTHETIC_NAVIGATION_MUST_BE_ABSENT'
    assert '.oc-workflow' in css and '.oc-report-filters'in css
    OUT.mkdir();members=[];patches=[]
    for name,p in sorted(replacements.items()):
        target=OUT/'payload'/name;target.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(p,target)
        patches.append({'path':name,'bytes':target.stat().st_size,'sha256':sha(target.read_bytes())});members.append('payload/'+name)
    (OUT/'BASE-SOURCE-INVENTORY.json').write_bytes(inventory)
    (OUT/'PATCH-INVENTORY.json').write_bytes(encoded(patches));members.append('PATCH-INVENTORY.json')
    operator=(PRIOR/'operator.py').read_text(encoding='utf-8')
    operator=operator.replace("ROOT=Path('/root/oroconnect-backups/official-admin-integration-20261209-r2')","ROOT=Path('/root/oroconnect-backups/official-operational-ui-20261209-r1')")
    operator=operator.replace("NEXT=Path('/opt/oroconnect-official-release-20261209-r7')","NEXT=Path('/opt/oroconnect-official-release-20261209-r8')")
    operator=operator.replace("BASE=Path('/opt/oroconnect-official-release-20261209-r6')","BASE=Path('/opt/oroconnect-official-release-20261209-r7')")
    operator=operator.replace("CUTOVER=Path('/root/oroconnect-backups/official-admin-ui-20261209-r1')","CUTOVER=Path('/root/oroconnect-backups/official-admin-integration-20261209-r2')")
    operator=re.sub(r"^BASE_MANIFEST='[a-f0-9]+'$","BASE_MANIFEST='"+sha(inventory)+"'",operator,flags=re.M)
    operator=re.sub(r"name in \([^\n]+\),'EXACT_ANALYTICS_AND_WORKFLOW_FILES_REQUIRED'","name in "+repr(tuple(v['path']for v in patches))+",'EXACT_OPERATIONAL_UI_FILES_REQUIRED'",operator)
    assert 'EXACT_OPERATIONAL_UI_FILES_REQUIRED'in operator
    operator=operator.replace("len(patches)==4,'EXACT_FOUR_INTEGRATION_FILES_REQUIRED'","len(patches)==3,'EXACT_THREE_PUBLIC_FILES_REQUIRED'")
    operator=operator.replace('ADMIN_INTEGRATION_CORRECTION','OPERATIONAL_UI_RESTORATION').replace('.oro-admin-integration-r2.tmp','.oro-operational-ui-r1.tmp')
    compile(operator,'operational_ui_operator','exec');(OUT/'operator.py').write_text(operator,encoding='utf-8',newline='\n');members.append('operator.py')
    notes='''OPERATIONAL UI RESTORATION -- EXISTING OFFICIAL WEBSITE ONLY
Retain actual existing OCR analytics/history panels, facial verification analytics,
verification queue/review components and registration intake/OTP/correction forms.
When institutional policy is pending, mount the complete interface under a disabled
fieldset, request no identity records/evidence, show unavailable values as em dashes
and do not render synthetic scores, fake totals or fake applicants. Backend policy
gates remain unchanged. Genuine Tesseract, YuNet/SFace and encryption code is retained.
Remove DEMO Linked Accounts from production navigation and redirect its production
route to the existing dashboard. Retain its source and private development-only opt-in
plus maintenance/backend testing functionality. No resident/linked account is deleted,
created, enabled or modified. No operational record or statistics query is changed.
Wrap long sidebar labels, retain existing navy/gold styling, reduce duplicate identity
page padding, load existing service analytics initially, retain dashboard corrections.
Expose only the server's actual appointment closure note and policy-configured flag.
Do not adopt legacy fallback hours as approved policy or open bookings automatically.
Mounted locked-interface/authentication checks and appointment race checks passed.
Full official HTTPS/API-bound production frontend build passed. Desktop/mobile local
render checks use actual components with fictional shell data, no live identity data.
They do not replace authenticated live visual acceptance or real device/write tests.
Exactly three application files: HTML, JS and CSS. No backend change, migration,
database/record write, policy/credential/account/permission change, upload modification,
model restart or resource-limit change. Preserve genuine Qwen acceptance evidence.
Verify all635 current immutable source files, preserveR7/old assets and createR8.
Configtest, graceful Apache reload, TLS/auth/cache/KYC smoke and guarded routing
rollback on failure. No database restoration and no automatic retry. No new approval
is required beyond the user's authorized targeted UI/integration correction scope.
'''
    (OUT/'RUN-SHEET.txt').write_text(notes,encoding='utf-8',newline='\n');members.append('RUN-SHEET.txt')
    review=''.join(sha((OUT/n).read_bytes())+'  '+n+'\n'for n in sorted(members))
    (OUT/'REVIEW-SHA256SUMS.txt').write_text(review,encoding='utf-8',newline='\n')
    with tarfile.open(OUT/'patch.tar','x',format=tarfile.USTAR_FORMAT)as tar:
        for name in sorted(members+['REVIEW-SHA256SUMS.txt']):
            raw=(OUT/name).read_bytes();info=tarfile.TarInfo(name);info.size=len(raw);info.mode=0o400;info.uid=info.gid=0;info.mtime=0;tar.addfile(info,io.BytesIO(raw))
    transfer=''.join(sha((OUT/n).read_bytes())+'  '+n+'\n'for n in ['patch.tar','REVIEW-SHA256SUMS.txt'])
    (OUT/'TRANSFER-SHA256SUMS.txt').write_text(transfer,encoding='utf-8',newline='\n')
    stage=(PRIOR/'STAGE-AND-APPLY.COMMAND.txt').read_text(encoding='utf-8')
    stage=re.sub(r'^SIZE=\d+$','SIZE='+str((OUT/'patch.tar').stat().st_size),stage,flags=re.M)
    stage=re.sub(r"^ARCHIVE='[a-f0-9]+'$","ARCHIVE='"+sha((OUT/'patch.tar').read_bytes())+"'",stage,flags=re.M)
    stage=re.sub(r"^REVIEW='[a-f0-9]+'$","REVIEW='"+sha(review.encode())+"'",stage,flags=re.M)
    stage=re.sub(r'^ALLOWED=.*$','ALLOWED='+repr(set(members+['REVIEW-SHA256SUMS.txt'])),stage,flags=re.M)
    stage=stage.replace('oroconnect-production-admin-integration-20261209-r2.tar','oroconnect-production-operational-ui-20261209-r1.tar').replace('official-admin-integration-20261209-r2','official-operational-ui-20261209-r1').replace('ORO_ADMIN_INTEGRATION_STAGE_AND_APPLY','ORO_OPERATIONAL_UI_STAGE_AND_APPLY').replace('ADMIN_INTEGRATION_SOURCE','OPERATIONAL_UI_SOURCE').replace('OFFICIAL_ADMIN_INTEGRATION_EXIT_CODE','OFFICIAL_OPERATIONAL_UI_EXIT_CODE')
    (OUT/'STAGE-AND-APPLY.COMMAND.txt').write_text(stage,encoding='utf-8',newline='\n')
    upload=(PRIOR/'owner_upload.py').read_text(encoding='utf-8').replace('oroconnect-production-admin-integration-20261209-r2.tar','oroconnect-production-operational-ui-20261209-r1.tar').replace('EXCLUSIVE_ADMIN_INTEGRATION_UPLOAD','EXCLUSIVE_OPERATIONAL_UI_UPLOAD').replace('1290241',str((OUT/'patch.tar').stat().st_size+1))
    assert str((OUT/'patch.tar').stat().st_size+1)in upload
    (OUT/'owner_upload.py').write_text(upload,encoding='utf-8',newline='\n')
    record={'status':'OPERATIONAL_UI_PREPARED_NOT_UPLOADED_NOT_DEPLOYED','review_sha256':sha(review.encode()),'command_sha256':sha(stage.encode()),'transfer_sha256':sha(transfer.encode()),'uploader_sha256':sha(upload.encode()),'archive_sha256':sha((OUT/'patch.tar').read_bytes()),'archive_bytes':(OUT/'patch.tar').stat().st_size,'application_files':3,'base_files':635,'base_manifest_sha256':sha(inventory),'database_changes':False,'model_changes':False}
    (OUT/'PREPARATION.json').write_bytes(encoded(record));print(json.dumps(record))
if __name__=='__main__':main()
