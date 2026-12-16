"""Derive fresh R6 exclusively from sealed R5; no remote action or SQL."""
from pathlib import Path
import ast,difflib,hashlib,io,json,tarfile

ROOT=Path(__file__).resolve().parents[2]
BASE=ROOT/'docs/verification/linux-native-storage-fix-20261207-r5'
OUT=ROOT/'docs/verification/linux-native-cli-context-fix-20261207-r6'
APPROVAL='efeea4322cb7aaf3d1665a92cd977af4c134ca4cdc690145ef63327d72bc6fd8'
BASE_PIN='1873cfab431a074d2b44bb0f129c7fc6482380416e4ac43cc8e56bf9b217de61'

def sha(body):return hashlib.sha256(body).hexdigest()
def change(text,before,after):
    if text.count(before)!=1:raise RuntimeError('PATCH_ANCHOR_STOP: '+before[:60])
    return text.replace(before,after)

def main():
    if OUT.exists():raise RuntimeError('PREPARATION_EXISTS_NO_OVERWRITE')
    if sha((BASE/'APPROVAL-SHA256SUMS.txt').read_bytes())!=APPROVAL:raise RuntimeError('BASE_APPROVAL_STOP')
    for row in(BASE/'APPROVAL-SHA256SUMS.txt').read_text().splitlines():
        pin,name=row.split('  ',1)
        if sha((BASE/name).read_bytes())!=pin:raise RuntimeError('SEALED_BASE_CHANGED')
    old_manifest=(BASE/'LINUX-SHA256SUMS.txt').read_bytes()
    if sha(old_manifest)!=BASE_PIN:raise RuntimeError('BASE_SOURCE_PIN_STOP')
    leaves={}
    for row in old_manifest.decode().splitlines():
        pin,name=row.split('  ',1);body=(BASE/'source'/name).read_bytes()
        if sha(body)!=pin:raise RuntimeError('BASE_SOURCE_CHANGED')
        leaves[name]=body
    original=dict(leaves);patches={}
    for name in ('tools/linux-native/common.py','tools/linux-native/owner.py','tools/native_linux_plan.py'):
        patches[name]=leaves[name].decode().replace('\r\n','\n').replace('oroconnect-unified-native-r5','oroconnect-unified-native-r6').replace('oroconnect-unified-acceptance-r5-','oroconnect-unified-acceptance-r6-').replace('oroconnect-unified-acceptance-20261207-r5','oroconnect-unified-acceptance-20261207-r6')
    patches['tools/registration-native.php']=(ROOT/'tools/registration-native.php').read_text()
    s=leaves['tools/linux-native/driver.py'].decode().replace('\r\n','\n')
    s=change(s,'class Cancelled(BaseException):pass',(ROOT/'tools/linux-native/cli_diagnostic.py').read_text()+'\n\nclass Cancelled(BaseException):pass')
    s=change(s,"        if wait(p,seconds):raise RuntimeError('NATIVE_COMMAND_FAILED')\n        file=lab/(label+'.log')\n        if file.stat().st_size>1048576:raise RuntimeError('NATIVE_OUTPUT_BOUND')\n        return file.read_text()", "        code=wait(p,seconds)\n        file=lab/(label+'.log')\n        if file.stat().st_size>1048576:raise RuntimeError('NATIVE_OUTPUT_BOUND')\n        if code:\n            if label.startswith('php-'):\n                report['cli_failure']=safe_cli_failure(file.read_bytes()if file.stat().st_size<=8192 else b'',label,code)\n            raise RuntimeError('NATIVE_COMMAND_FAILED')\n        return file.read_text()")
    patches['tools/linux-native/driver.py']=s
    for name,text in patches.items():
        if name.endswith('.py'):ast.parse(text,filename=name)
        leaves[name]=text.encode()
    OUT.mkdir();source=OUT/'source';source.mkdir();diffs=[]
    for name,body in sorted(leaves.items()):
        target=source/name;target.parent.mkdir(parents=True,exist_ok=True);target.write_bytes(body)
        if body!=original[name]:diffs.append(''.join(difflib.unified_diff(original[name].decode().replace('\r\n','\n').splitlines(True),body.decode().splitlines(True),fromfile='preserved-r5/'+name,tofile='cli-context-r6/'+name)))
    manifest=''.join(sha(body)+'  '+name+'\n'for name,body in sorted(leaves.items())).encode();pin=sha(manifest)
    for path in (source/'LINUX-SHA256SUMS.txt',OUT/'LINUX-SHA256SUMS.txt'):path.write_bytes(manifest)
    (OUT/'BASE-LINUX-SHA256SUMS.txt').write_bytes(old_manifest)
    (OUT/'SOURCE-DIFF.txt').write_text(''.join(diffs),encoding='utf-8')
    archive=OUT/'CLI-CONTEXT-CORRECTION.tar';members={name:text.encode()for name,text in patches.items()}|{'LINUX-SHA256SUMS.txt':manifest}
    with tarfile.open(archive,'w',format=tarfile.USTAR_FORMAT)as tar:
        for name,body in sorted(members.items()):
            info=tarfile.TarInfo(name);info.size=len(body);info.uid=info.gid=0;info.mode=0o444;info.mtime=0;tar.addfile(info,io.BytesIO(body))
    remote='/home/oroconnect/oroconnect-unified-native-cli-context-fix-20261207-r6.tar'
    inventory=dict(base_approval=APPROVAL,base_source_pin=BASE_PIN,new_source_pin=pin,source_entries=len(leaves),changed_files=sorted(patches),unchanged_files=sum(body==original[name]for name,body in leaves.items()),backend_files_changed=0,archive_bytes=archive.stat().st_size,archive_sha256=sha(archive.read_bytes()),remote_archive=remote,new_source='/opt/oroconnect-unified-acceptance-source-'+pin,new_evidence='/root/oroconnect-unified-acceptance-20261207-r6',new_unit='oroconnect-unified-native-r6.service')
    (OUT/'INVENTORY.json').write_text(json.dumps(inventory,indent=2)+'\n')
    old=json.loads((BASE/'INVENTORY.json').read_text());stage=(BASE/'00-STAGE.READABLE.COMMAND.txt').read_text()
    stage=change(stage,"OLD_PIN='"+old['base_source_pin']+"'","OLD_PIN='"+BASE_PIN+"'")
    stage=change(stage,"NEW_PIN='"+BASE_PIN+"'","NEW_PIN='"+pin+"'")
    stage=change(stage,"ARCHIVE_PIN='"+old['archive_sha256']+"'","ARCHIVE_PIN='"+inventory['archive_sha256']+"'")
    stage=change(stage,'ARCHIVE_BYTES='+str(old['archive_bytes']),'ARCHIVE_BYTES='+str(inventory['archive_bytes']))
    stage=stage.replace(old['remote_archive'],remote).replace('oroconnect-unified-native-storage-fix-stage-','oroconnect-unified-native-cli-context-fix-stage-').replace('20261207-r5.json','20261207-r6.json')
    lines=stage.splitlines();idx=next(i for i,line in enumerate(lines)if line.startswith(' expected='))
    lines[idx]=' expected='+repr(set(members));stage='\n'.join(lines)+'\n'
    stage=stage.replace('ORO_NATIVE_R5_STAGE','ORO_NATIVE_R6_STAGE').replace('LINUX_NATIVE_R5_','LINUX_NATIVE_R6_')
    (OUT/'00-STAGE.READABLE.COMMAND.txt').write_text(stage,encoding='utf-8',newline='\n')
    uploader=(BASE/'owner_upload.py').read_text().replace('STORAGE-CORRECTION.tar','CLI-CONTEXT-CORRECTION.tar').replace(old['remote_archive'],remote).replace('EXCLUSIVE_NATIVE_R5_STORAGE_UPLOAD_VERIFIED_NOT_EXECUTED','EXCLUSIVE_NATIVE_R6_CLI_CONTEXT_UPLOAD_VERIFIED_NOT_EXECUTED')
    (OUT/'owner_upload.py').write_text(uploader,encoding='utf-8',newline='\n')
    for number,mode,label in [('01','--check-only','PREFLIGHT'),('02','--execute','CAMPAIGN'),('03','--readback','READBACK'),('04','--cleanup','COMPENSATION')]:
        cmd='( /usr/bin/python3 -I -S -B '+inventory['new_source']+'/tools/linux-native/owner.py '+mode+' --source-pin '+pin+'; oro_native_exit=$?; printf "LINUX_NATIVE_R6_'+label+'_EXIT_CODE=%s\\n" "$oro_native_exit"; exit "$oro_native_exit" )\n'
        (OUT/(number+'-'+label+'.COMMAND.txt')).write_text(cmd,encoding='utf-8',newline='\n')
    print(json.dumps(inventory))

if __name__=='__main__':main()
