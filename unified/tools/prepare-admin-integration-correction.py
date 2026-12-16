"""Freeze the confirmed analytics/controls correction; never apply or migrate."""
from pathlib import Path
import hashlib,io,json,re,shutil,tarfile
BASE=Path(__file__).resolve().parents[1]
PRIOR=BASE/'releases/production-admin-ui-20261209-r1'
OUT=BASE/'releases/production-admin-integration-20261209-r2'
COMPILED=BASE/'frontend/.build-private/admin-integration-compile-20261209-r2'
def sha(raw):return hashlib.sha256(raw).hexdigest()
def encoded(v):return (json.dumps(v,separators=(',',':'))+'\n').encode()
def main():
    assert not OUT.exists(),'PRESERVE_EXISTING_PACKET'
    assert sha((PRIOR/'REVIEW-SHA256SUMS.txt').read_bytes())=='b4bcdc5111e3e76ed18558ff88cdce32a7a9caf8d3ac03adb74d45b03d73aea3'
    for line in (PRIOR/'REVIEW-SHA256SUMS.txt').read_text().splitlines():
        pin,name=line.split('  ',1);assert sha((PRIOR/name).read_bytes())==pin
    final={v['path']:v for v in json.loads((PRIOR/'BASE-SOURCE-INVENTORY.json').read_bytes())}
    for v in json.loads((PRIOR/'PATCH-INVENTORY.json').read_bytes()):final[v['path']]=v
    assert len(final)==633
    inventory=encoded(list(final.values()));replacements={}
    for p in COMPILED.rglob('*'):
        if p.is_file():
            name='public/'+p.relative_to(COMPILED).as_posix()
            if name not in final or sha(p.read_bytes())!=final[name]['sha256']:replacements[name]=p
    assert len(replacements)==3 and 'public/index.html'in replacements
    replacements['backend/services/DemoIdentityReadService.php']=BASE/'backend/services/DemoIdentityReadService.php'
    javascript=next(p for n,p in replacements.items()if n.endswith('.js')).read_text(encoding='utf-8')
    css=next(p for n,p in replacements.items()if n.endswith('.css')).read_text(encoding='utf-8')
    for text in ['Recent Document Requests',"Today's Appointments",'oc-report-filters','Synthetic demonstration data is not installed','Manual staff approval or rejection']:
        assert text in javascript,text
    assert '.oc-workflow' in css and '.oc-report-filters'in css
    OUT.mkdir();members=[];patches=[]
    for name,p in sorted(replacements.items()):
        target=OUT/'payload'/name;target.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(p,target)
        patches.append({'path':name,'bytes':target.stat().st_size,'sha256':sha(target.read_bytes())});members.append('payload/'+name)
    (OUT/'BASE-SOURCE-INVENTORY.json').write_bytes(inventory)
    (OUT/'PATCH-INVENTORY.json').write_bytes(encoded(patches));members.append('PATCH-INVENTORY.json')
    operator=(PRIOR/'operator.py').read_text(encoding='utf-8')
    operator=operator.replace("ROOT=Path('/root/oroconnect-backups/official-admin-ui-20261209-r1')","ROOT=Path('/root/oroconnect-backups/official-admin-integration-20261209-r2')")
    operator=operator.replace("BASE=Path('/opt/oroconnect-official-release-20261209-r5')","BASE=Path('/opt/oroconnect-official-release-20261209-r6')")
    operator=operator.replace("NEXT=Path('/opt/oroconnect-official-release-20261209-r6')","NEXT=Path('/opt/oroconnect-official-release-20261209-r7')")
    operator=operator.replace("CUTOVER=Path('/root/oroconnect-backups/official-orobot-wire-20261209-r1')","CUTOVER=Path('/root/oroconnect-backups/official-admin-ui-20261209-r1')")
    operator=re.sub(r"^BASE_MANIFEST='[a-f0-9]+'$","BASE_MANIFEST='"+sha(inventory)+"'",operator,flags=re.M)
    operator=re.sub(r"name in \([^\n]+\),'EXACT_RESTORED_PUBLIC_FILES_REQUIRED'","name in "+repr(tuple(v['path']for v in patches))+",'EXACT_ANALYTICS_AND_WORKFLOW_FILES_REQUIRED'",operator)
    assert 'EXACT_ANALYTICS_AND_WORKFLOW_FILES_REQUIRED'in operator
    operator=operator.replace("len(patches)==3,'EXACT_THREE_PUBLIC_FILES_REQUIRED'","len(patches)==4,'EXACT_FOUR_INTEGRATION_FILES_REQUIRED'")
    operator=operator.replace('ADMIN_UI_RESTORATION','ADMIN_INTEGRATION_CORRECTION').replace('.oro-admin-ui-r1.tmp','.oro-admin-integration-r2.tmp')
    compile(operator,'admin_integration_operator','exec');(OUT/'operator.py').write_text(operator,encoding='utf-8',newline='\n');members.append('operator.py')
    notes='''CONFIRMED ADMIN ANALYTICS AND WORKFLOW CORRECTION -- OFFICIAL SITE ONLY
Owner browser proved HTTP200 consistent real analytics snapshot, all required
scalars/dates/trends valid, but six grouped maps serialize as PHP empty arrays.
Accept only empty arrays for grouped maps, preserve strict scalar validation,
reject missing fields/nonempty arrays. Never replace failed reads with fake totals.
Use the existing OroConnect navy/gold tokens for reporting filters, date selectors,
load/print controls, pricing/finance, scheduling/rescheduling and resident records.
Scope shared control/table/fieldset styling to these workflow screens. Preserve
correct existing page layouts, routes, dialogs, source charts, reports and actions.
Optional DEMO data: check table metadata only; if five dedicated synthetic tables
are absent return explicit DEMO_DATA_NOT_INSTALLED, unknown total and disabled
synthetic controls. Never create a demo database/table/account or infer zero real
residents. Actual other database errors remain failures.
40 focused UI checks and5 SQLite-only availability checks passed. Full official
frontend build passed. Local visual review remains incomplete; external execution
was blocked by automatic approval review usage limit, not a failed production test.
Public/site visual acceptance must follow application. Prior genuine Qwen and
administrator/targeted GET evidence is reused; no model benchmark is repeated.
Exactly four application files: one read-only PHP projection, HTML, JS and CSS.
No migration, database/record write, credential rewrite, account/permission change,
private upload change, model restart or resource-limit change. All institutional
KYC gates and missing-policy document/payment restrictions remain unchanged.
Verify current633 immutable files and exact routing; create immutable releaseR7.
Preserve releaseR6 and old assets. Configtest and graceful Apache reload, local
TLS/authentication/cache/KYC restriction smoke; guarded routing rollback on failure.
No production database restoration over current records and no automatic retry.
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
    stage=stage.replace('oroconnect-production-admin-ui-20261209-r1.tar','oroconnect-production-admin-integration-20261209-r2.tar').replace('official-admin-ui-20261209-r1','official-admin-integration-20261209-r2').replace('ORO_ADMIN_UI_STAGE_AND_APPLY','ORO_ADMIN_INTEGRATION_STAGE_AND_APPLY').replace('ADMIN_UI_SOURCE','ADMIN_INTEGRATION_SOURCE').replace('OFFICIAL_ADMIN_UI_EXIT_CODE','OFFICIAL_ADMIN_INTEGRATION_EXIT_CODE')
    (OUT/'STAGE-AND-APPLY.COMMAND.txt').write_text(stage,encoding='utf-8',newline='\n')
    upload=(PRIOR/'owner_upload.py').read_text(encoding='utf-8').replace('oroconnect-production-admin-ui-20261209-r1.tar','oroconnect-production-admin-integration-20261209-r2.tar').replace('EXCLUSIVE_ADMIN_UI_UPLOAD','EXCLUSIVE_ADMIN_INTEGRATION_UPLOAD').replace('1280001',str((OUT/'patch.tar').stat().st_size+1))
    assert str((OUT/'patch.tar').stat().st_size+1)in upload
    (OUT/'owner_upload.py').write_text(upload,encoding='utf-8',newline='\n')
    record={'status':'ADMIN_INTEGRATION_CORRECTION_PREPARED_NOT_UPLOADED_NOT_DEPLOYED','review_sha256':sha(review.encode()),'command_sha256':sha(stage.encode()),'transfer_sha256':sha(transfer.encode()),'uploader_sha256':sha(upload.encode()),'archive_sha256':sha((OUT/'patch.tar').read_bytes()),'archive_bytes':(OUT/'patch.tar').stat().st_size,'application_files':4,'base_files':633,'base_manifest_sha256':sha(inventory),'database_changes':False,'model_changes':False}
    (OUT/'PREPARATION.json').write_bytes(encoded(record));print(json.dumps(record))
if __name__=='__main__':main()
