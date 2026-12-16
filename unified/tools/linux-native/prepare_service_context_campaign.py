"""Offline R9: complete cashier context and service diagnostics; preserve R8."""
from pathlib import Path
import ast,difflib,hashlib,io,json,tarfile

ROOT=Path(__file__).resolve().parents[2]
BASE=ROOT/'docs/verification/linux-native-constraint-assertions-20261208-r8'
OUT=ROOT/'docs/verification/linux-native-service-context-20261208-r9'
APPROVAL='0e8d47961b63a7ed285432675dc605cdfdfd734beb240b391535e880c60fe013'
BASE_PIN='3b7d5282396d19d41a898781a13911c9735dee605fb45017ff21bcf7e7d75d5e'
def sha(b):return hashlib.sha256(b).hexdigest()
def change(s,before,after):
    if s.count(before)!=1:raise RuntimeError('EXCLUSIVE_PATCH_ANCHOR_STOP')
    return s.replace(before,after)
def main():
    if OUT.exists():raise RuntimeError('PREPARATION_EXISTS_NO_OVERWRITE')
    manifest=BASE/'APPROVAL-SHA256SUMS.txt'
    if sha(manifest.read_bytes())!=APPROVAL:raise RuntimeError('BASE_APPROVAL_STOP')
    for row in manifest.read_text().splitlines():
        pin,name=row.split('  ',1)
        if sha((BASE/name).read_bytes())!=pin:raise RuntimeError('BASE_MEMBER_CHANGED')
    old_manifest=(BASE/'LINUX-SHA256SUMS.txt').read_bytes()
    if sha(old_manifest)!=BASE_PIN:raise RuntimeError('BASE_SOURCE_PIN_STOP')
    original={name:(BASE/'source'/name).read_bytes() for pin,name in (r.split('  ',1)for r in old_manifest.decode().splitlines())}
    leaves=dict(original);patches={}
    for name in ('tools/linux-native/common.py','tools/linux-native/owner.py','tools/native_linux_plan.py'):
        patches[name]=leaves[name].decode().replace('\r\n','\n').replace('oroconnect-unified-native-r8','oroconnect-unified-native-r9').replace('oroconnect-unified-acceptance-r8-','oroconnect-unified-acceptance-r9-').replace('oroconnect-unified-acceptance-20261208-r8','oroconnect-unified-acceptance-20261208-r9').encode()
    for name in ('tools/registration-native.php','tools/unified-services-native.php','backend/services/DocumentFinanceService.php'):
        patches[name]=(ROOT/name).read_text().encode()
    name='tools/linux-native/driver.py';text=original[name].decode()
    start=text.index('"""Bounded safe CLI failure fields only; never copies native log content."""')
    end=text.index('class Cancelled(BaseException):pass',start)
    patches[name]=(text[:start]+(ROOT/'tools/linux-native/cli_diagnostic.py').read_text()+'\n\n'+text[end:]).encode()
    for name,body in patches.items():
        if name.endswith('.py'):ast.parse(body,filename=name)
        leaves[name]=body
    OUT.mkdir();source=OUT/'source';source.mkdir()
    for name,body in sorted(leaves.items()):
        target=source/name;target.parent.mkdir(parents=True,exist_ok=True);target.write_bytes(body)
    data=''.join(sha(b)+'  '+n+'\n'for n,b in sorted(leaves.items())).encode();pin=sha(data)
    (source/'LINUX-SHA256SUMS.txt').write_bytes(data);(OUT/'LINUX-SHA256SUMS.txt').write_bytes(data)
    (OUT/'BASE-LINUX-SHA256SUMS.txt').write_bytes(old_manifest)
    (OUT/'SOURCE-DIFF.txt').write_text(''.join(''.join(difflib.unified_diff(original[n].decode().replace('\r\n','\n').splitlines(True),b.decode().splitlines(True),fromfile='sealed-r8/'+n,tofile='service-r9/'+n))for n,b in sorted(patches.items())))
    members=patches|{'LINUX-SHA256SUMS.txt':data};archive=OUT/'SERVICE-CONTEXT.tar'
    with tarfile.open(archive,'w',format=tarfile.USTAR_FORMAT)as tar:
        for name,body in sorted(members.items()):
            info=tarfile.TarInfo(name);info.size=len(body);info.uid=info.gid=0;info.mode=0o444;info.mtime=0;tar.addfile(info,io.BytesIO(body))
    remote='/home/oroconnect/oroconnect-unified-native-service-context-20261208-r9.tar'
    inventory=dict(base_approval=APPROVAL,base_source_pin=BASE_PIN,new_source_pin=pin,source_entries=len(leaves),changed_files=sorted(patches),unchanged_files=sum(b==original[n]for n,b in leaves.items()),backend_files_changed=1,archive_bytes=archive.stat().st_size,archive_sha256=sha(archive.read_bytes()),remote_archive=remote,new_source='/opt/oroconnect-unified-acceptance-source-'+pin,new_evidence='/root/oroconnect-unified-acceptance-20261208-r9',new_unit='oroconnect-unified-native-r9.service')
    (OUT/'INVENTORY.json').write_text(json.dumps(inventory,indent=2)+'\n')
    old=json.loads((BASE/'INVENTORY.json').read_text());stage=(BASE/'00-STAGE.READABLE.COMMAND.txt').read_text()
    stage=change(stage,"OLD_PIN='"+old['base_source_pin']+"'","OLD_PIN='"+BASE_PIN+"'")
    stage=change(stage,"NEW_PIN='"+BASE_PIN+"'","NEW_PIN='"+pin+"'")
    stage=change(stage,"ARCHIVE_PIN='"+old['archive_sha256']+"'","ARCHIVE_PIN='"+inventory['archive_sha256']+"'")
    stage=change(stage,'ARCHIVE_BYTES='+str(old['archive_bytes']),'ARCHIVE_BYTES='+str(inventory['archive_bytes']))
    stage=stage.replace(old['remote_archive'],remote).replace('oroconnect-unified-native-constraint-assertions-stage-','oroconnect-unified-native-service-context-stage-').replace('20261208-r8.json','20261208-r9.json')
    lines=stage.splitlines();i=next(i for i,line in enumerate(lines)if line.startswith(' expected='));lines[i]=' expected='+repr(set(members))
    stage=('\n'.join(lines)+'\n').replace('ORO_NATIVE_R8_STAGE','ORO_NATIVE_R9_STAGE').replace('LINUX_NATIVE_R8_','LINUX_NATIVE_R9_')
    stage=change(stage,"'harness_changes':4","'harness_changes':6,'backend_changes':1")
    (OUT/'00-STAGE.READABLE.COMMAND.txt').write_text(stage,encoding='utf-8',newline='\n')
    uploader=(BASE/'owner_upload.py').read_text().replace('CONSTRAINT-ASSERTIONS.tar','SERVICE-CONTEXT.tar').replace(old['remote_archive'],remote).replace('EXCLUSIVE_NATIVE_R8_CONSTRAINT_UPLOAD_VERIFIED_NOT_EXECUTED','EXCLUSIVE_NATIVE_R9_SERVICE_UPLOAD_VERIFIED_NOT_EXECUTED')
    (OUT/'owner_upload.py').write_text(uploader,encoding='utf-8',newline='\n')
    for number,mode,label in [('01','--check-only','PREFLIGHT'),('02','--execute','CAMPAIGN'),('03','--readback','READBACK'),('04','--cleanup','COMPENSATION')]:
        cmd='( /usr/bin/python3 -I -S -B '+inventory['new_source']+'/tools/linux-native/owner.py '+mode+' --source-pin '+pin+'; oro_native_exit=$?; printf "LINUX_NATIVE_R9_'+label+'_EXIT_CODE=%s\\n" "$oro_native_exit"; exit "$oro_native_exit" )\n'
        (OUT/(number+'-'+label+'.COMMAND.txt')).write_text(cmd,encoding='utf-8',newline='\n')
    print(json.dumps(inventory))
if __name__=='__main__':main()
