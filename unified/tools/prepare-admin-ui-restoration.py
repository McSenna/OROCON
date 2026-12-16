"""Freeze the focused dashboard restoration over the already accepted OroBot release."""
from pathlib import Path
import hashlib,io,json,re,shutil,tarfile
BASE=Path(__file__).resolve().parents[1]
PRIOR=BASE/'releases/production-orobot-wire-20261209-r1'
OUT=BASE/'releases/production-admin-ui-20261209-r1'
COMPILED=BASE/'frontend/.build-private/admin-ui-compile-20261209-r1'
def sha(raw):return hashlib.sha256(raw).hexdigest()
def encoded(v):return (json.dumps(v,separators=(',',':'))+'\n').encode()
def main():
    assert not OUT.exists(),'PRESERVE_EXISTING_PACKET'
    assert sha((PRIOR/'REVIEW-SHA256SUMS.txt').read_bytes())=='93d6f9f9e2d4aacd55f593606e9ec0e76d90e243379f0ee0754ee56b952a1bbd'
    for line in (PRIOR/'REVIEW-SHA256SUMS.txt').read_text().splitlines():
        pin,name=line.split('  ',1);assert sha((PRIOR/name).read_bytes())==pin
    final={v['path']:v for v in json.loads((PRIOR/'BASE-SOURCE-INVENTORY.json').read_bytes())}
    for v in json.loads((PRIOR/'PATCH-INVENTORY.json').read_bytes()):final[v['path']]=v
    assert len(final)==631
    inventory=encoded(list(final.values()))
    replacements={}
    for p in COMPILED.rglob('*'):
        if not p.is_file():continue
        name='public/'+p.relative_to(COMPILED).as_posix()
        if name not in final or sha(p.read_bytes())!=final[name]['sha256']:replacements[name]=p
    assert len(replacements)==3 and 'public/index.html'in replacements
    assert sum(n.endswith('.js')for n in replacements)==1 and sum(n.endswith('.css')for n in replacements)==1
    javascript=next(p for n,p in replacements.items()if n.endswith('.js')).read_text(encoding='utf-8')
    for text in ['Recent Document Requests',"Today's Appointments",'Manual staff approval or rejection','Payment records and financial actions are restricted for this account.']:
        assert text in javascript,text
    OUT.mkdir();members=[];patches=[]
    for name,p in sorted(replacements.items()):
        target=OUT/'payload'/name;target.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(p,target)
        patches.append({'path':name,'bytes':target.stat().st_size,'sha256':sha(target.read_bytes())});members.append('payload/'+name)
    (OUT/'BASE-SOURCE-INVENTORY.json').write_bytes(inventory)
    (OUT/'PATCH-INVENTORY.json').write_bytes(encoded(patches));members.append('PATCH-INVENTORY.json')
    operator=(PRIOR/'operator.py').read_text(encoding='utf-8')
    operator=operator.replace("ROOT=Path('/root/oroconnect-backups/official-orobot-wire-20261209-r1')","ROOT=Path('/root/oroconnect-backups/official-admin-ui-20261209-r1')")
    operator=operator.replace("BASE=Path('/opt/oroconnect-official-release-20261209-r4')","BASE=Path('/opt/oroconnect-official-release-20261209-r5')")
    operator=operator.replace("NEXT=Path('/opt/oroconnect-official-release-20261209-r5')","NEXT=Path('/opt/oroconnect-official-release-20261209-r6')")
    operator=operator.replace("CUTOVER=Path('/root/oroconnect-backups/official-finance-access-20261209-r1')","CUTOVER=Path('/root/oroconnect-backups/official-orobot-wire-20261209-r1')")
    operator=operator.replace("BASE_MANIFEST='60ad9e2b5c53b6b0546c0d0454f4a0dfc9a1271b4829feef058302b404fbddaf'","BASE_MANIFEST='"+sha(inventory)+"'")
    old="name in ('backend/services/local/LocalLlamaOroBot.php','backend/services/OroBotConversation.php'),'EXACT_OROBOT_SOURCE_SCOPE_REQUIRED'"
    assert old in operator
    operator=operator.replace(old,"name in "+repr(tuple(v['path']for v in patches))+",'EXACT_RESTORED_PUBLIC_FILES_REQUIRED'")
    operator=operator.replace("len(patches)==2,'EXACT_TWO_OROBOT_FILES_REQUIRED'","len(patches)==3,'EXACT_THREE_PUBLIC_FILES_REQUIRED'")
    operator=operator.replace('OROBOT_WIRE_FIX','ADMIN_UI_RESTORATION').replace('.oro-orobot-wire-r1.tmp','.oro-admin-ui-r1.tmp')
    compile(operator,'admin_ui_operator','exec')
    (OUT/'operator.py').write_text(operator,encoding='utf-8',newline='\n');members.append('operator.py')
    notes='''FOCUSED ADMIN UI RESTORATION, SAME OFFICIAL WEBSITE AND DATABASE
Restore existing Recent Document Requests and Today's Appointments panels omitted
when the dashboard adopted server aggregates. Keep all aggregate reports and the
existing interface. Use the paginated document read API and existing appointment
API, with Manila-day selection, independent failures and cancellation on unmount.
Restore latest-active announcement ordering; identify all new screen titles.
Explain the retained genuine Tesseract/YuNet/SFace/manual-review workflow on gated
identity pages without mounting identity components or making biometric requests.
Keep the backend KYC approval gate and document/financial permissions unchanged.
Do not claim all services operational based on a static sidebar indicator.
Eleven focused mounted UI checks passed; official frontend compile passed.
Exactly three public files: HTML, JavaScript, CSS. No PHP, database, accounts,
credentials, upload files, model configuration or resource-limit changes.
The current genuine OroBot 6.597-second application acceptance remains valid.
Root verifies all631 base files and exact current routing, preserves the full old
source and assets, creates immutable releaseR6, configtests and reloads Apache.
Strict local TLS, authentication, cache and KYC-gate checks must pass. Failure
rolls routing back only; no old database is restored over current records.
No automatic retry. Saved prior reviews and evidence are unchanged.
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
    stage=stage.replace('oroconnect-production-orobot-wire-20261209-r1.tar','oroconnect-production-admin-ui-20261209-r1.tar').replace('official-orobot-wire-20261209-r1','official-admin-ui-20261209-r1').replace('ORO_OROBOT_WIRE_STAGE_AND_APPLY','ORO_ADMIN_UI_STAGE_AND_APPLY').replace('OROBOT_WIRE_SOURCE','ADMIN_UI_SOURCE').replace('OFFICIAL_OROBOT_WIRE_EXIT_CODE','OFFICIAL_ADMIN_UI_EXIT_CODE')
    (OUT/'STAGE-AND-APPLY.COMMAND.txt').write_text(stage,encoding='utf-8',newline='\n')
    upload=(PRIOR/'owner_upload.py').read_text(encoding='utf-8').replace('oroconnect-production-orobot-wire-20261209-r1.tar','oroconnect-production-admin-ui-20261209-r1.tar').replace('EXCLUSIVE_OROBOT_WIRE_UPLOAD','EXCLUSIVE_ADMIN_UI_UPLOAD').replace('51201',str((OUT/'patch.tar').stat().st_size+1))
    (OUT/'owner_upload.py').write_text(upload,encoding='utf-8',newline='\n')
    record={'status':'ADMIN_UI_RESTORATION_PREPARED_NOT_DEPLOYED','review_sha256':sha(review.encode()),'command_sha256':sha(stage.encode()),'transfer_sha256':sha(transfer.encode()),'archive_sha256':sha((OUT/'patch.tar').read_bytes()),'archive_bytes':(OUT/'patch.tar').stat().st_size,'public_files':3,'base_files':631,'base_manifest_sha256':sha(inventory),'database_changes':False,'backend_changes':False,'model_changes':False}
    (OUT/'PREPARATION.json').write_bytes(encoded(record));print(json.dumps(record))
if __name__=='__main__':main()
