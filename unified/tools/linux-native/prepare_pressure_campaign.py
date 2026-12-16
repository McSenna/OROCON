"""Derive fresh R7 exclusively from sealed R6; no remote action or SQL."""
from pathlib import Path
import ast,difflib,hashlib,io,json,tarfile

ROOT=Path(__file__).resolve().parents[2]
BASE=ROOT/'docs/verification/linux-native-cli-context-fix-20261207-r6'
OUT=ROOT/'docs/verification/linux-native-pressure-evidence-20261208-r7'
APPROVAL='5185ec464ccf2e062d04f0763dce963d397a23e033149556446ed079f4509693'
BASE_PIN='532e1912fdeec5c9c94e76bb39ab705fbb7b728374eeb2e2214748c755f7302f'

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
        patches[name]=leaves[name].decode().replace('\r\n','\n').replace('oroconnect-unified-native-r6','oroconnect-unified-native-r7').replace('oroconnect-unified-acceptance-r6-','oroconnect-unified-acceptance-r7-').replace('oroconnect-unified-acceptance-20261207-r6','oroconnect-unified-acceptance-20261208-r7')
    s=leaves['tools/linux-native/guard.py'].decode().replace('\r\n','\n')
    s=change(s,"STARTUP_PHASE='ENTRY'\nSAFE_CODES=",(ROOT/'tools/linux-native/pressure_evidence.py').read_text()+"\n\nSTARTUP_PHASE='ENTRY'\nSAFE_CODES=")
    s=change(s,"    'SUSTAINED_HOST_PRESSURE','NATIVE_DRIVER_FAILED','CPU_COUNTER_STOP',", "    'SUSTAINED_HOST_PRESSURE','NATIVE_DRIVER_FAILED','CPU_COUNTER_STOP','PRESSURE_EVIDENCE_BOUND',")
    s=change(s,"    stopped=False;released=False", "    stopped=False;released=False;pressure_samples=[]")
    s=change(s,"                pressure=pressure+1 if c.hot(last['cpu'],value['cpu'])else 0\n                if pressure>=3:raise RuntimeError('SUSTAINED_HOST_PRESSURE')\n                last=value;due=time.monotonic()+2", "                hot=c.hot(last['cpu'],value['cpu']);pressure=pressure+1 if hot else 0\n                if len(pressure_samples)>=PRESSURE_SAMPLE_LIMIT:raise RuntimeError('PRESSURE_EVIDENCE_BOUND')\n                pressure_samples.append(pressure_snapshot(last['cpu'],value['cpu'],time.monotonic()-started,hot,pressure,value))\n                last=value\n                if pressure>=3:raise RuntimeError('SUSTAINED_HOST_PRESSURE')\n                due=time.monotonic()+2")
    s=change(s,"'peak_memory_bytes':peak,'final_resources':last,", "'peak_memory_bytes':peak,'final_resources':last,'pressure_samples':pressure_samples,")
    patches['tools/linux-native/guard.py']=s
    for name,text in patches.items():
        if name.endswith('.py'):ast.parse(text,filename=name)
        leaves[name]=text.encode()
    OUT.mkdir();source=OUT/'source';source.mkdir();diffs=[]
    for name,body in sorted(leaves.items()):
        target=source/name;target.parent.mkdir(parents=True,exist_ok=True);target.write_bytes(body)
        if body!=original[name]:diffs.append(''.join(difflib.unified_diff(original[name].decode().replace('\r\n','\n').splitlines(True),body.decode().splitlines(True),fromfile='preserved-r6/'+name,tofile='pressure-r7/'+name)))
    manifest=''.join(sha(body)+'  '+name+'\n'for name,body in sorted(leaves.items())).encode();pin=sha(manifest)
    for path in (source/'LINUX-SHA256SUMS.txt',OUT/'LINUX-SHA256SUMS.txt'):path.write_bytes(manifest)
    (OUT/'BASE-LINUX-SHA256SUMS.txt').write_bytes(old_manifest)
    (OUT/'SOURCE-DIFF.txt').write_text(''.join(diffs),encoding='utf-8')
    archive=OUT/'PRESSURE-EVIDENCE.tar';members={name:text.encode()for name,text in patches.items()}|{'LINUX-SHA256SUMS.txt':manifest}
    with tarfile.open(archive,'w',format=tarfile.USTAR_FORMAT)as tar:
        for name,body in sorted(members.items()):
            info=tarfile.TarInfo(name);info.size=len(body);info.uid=info.gid=0;info.mode=0o444;info.mtime=0;tar.addfile(info,io.BytesIO(body))
    remote='/home/oroconnect/oroconnect-unified-native-pressure-evidence-20261208-r7.tar'
    inventory=dict(base_approval=APPROVAL,base_source_pin=BASE_PIN,new_source_pin=pin,source_entries=len(leaves),changed_files=sorted(patches),unchanged_files=sum(body==original[name]for name,body in leaves.items()),backend_files_changed=0,archive_bytes=archive.stat().st_size,archive_sha256=sha(archive.read_bytes()),remote_archive=remote,new_source='/opt/oroconnect-unified-acceptance-source-'+pin,new_evidence='/root/oroconnect-unified-acceptance-20261208-r7',new_unit='oroconnect-unified-native-r7.service')
    (OUT/'INVENTORY.json').write_text(json.dumps(inventory,indent=2)+'\n')
    old=json.loads((BASE/'INVENTORY.json').read_text());stage=(BASE/'00-STAGE.READABLE.COMMAND.txt').read_text()
    stage=change(stage,"OLD_PIN='"+old['base_source_pin']+"'","OLD_PIN='"+BASE_PIN+"'")
    stage=change(stage,"NEW_PIN='"+BASE_PIN+"'","NEW_PIN='"+pin+"'")
    stage=change(stage,"ARCHIVE_PIN='"+old['archive_sha256']+"'","ARCHIVE_PIN='"+inventory['archive_sha256']+"'")
    stage=change(stage,'ARCHIVE_BYTES='+str(old['archive_bytes']),'ARCHIVE_BYTES='+str(inventory['archive_bytes']))
    stage=stage.replace(old['remote_archive'],remote).replace('oroconnect-unified-native-cli-context-fix-stage-','oroconnect-unified-native-pressure-evidence-stage-').replace('20261207-r6.json','20261208-r7.json')
    lines=stage.splitlines();idx=next(i for i,line in enumerate(lines)if line.startswith(' expected='))
    lines[idx]=' expected='+repr(set(members));stage='\n'.join(lines)+'\n'
    stage=change(stage,"'harness_changes':5","'harness_changes':4")
    stage=stage.replace('ORO_NATIVE_R6_STAGE','ORO_NATIVE_R7_STAGE').replace('LINUX_NATIVE_R6_','LINUX_NATIVE_R7_')
    (OUT/'00-STAGE.READABLE.COMMAND.txt').write_text(stage,encoding='utf-8',newline='\n')
    uploader=(BASE/'owner_upload.py').read_text().replace('CLI-CONTEXT-CORRECTION.tar','PRESSURE-EVIDENCE.tar').replace(old['remote_archive'],remote).replace('EXCLUSIVE_NATIVE_R6_CLI_CONTEXT_UPLOAD_VERIFIED_NOT_EXECUTED','EXCLUSIVE_NATIVE_R7_PRESSURE_UPLOAD_VERIFIED_NOT_EXECUTED')
    (OUT/'owner_upload.py').write_text(uploader,encoding='utf-8',newline='\n')
    for number,mode,label in [('01','--check-only','PREFLIGHT'),('02','--execute','CAMPAIGN'),('03','--readback','READBACK'),('04','--cleanup','COMPENSATION')]:
        cmd='( /usr/bin/python3 -I -S -B '+inventory['new_source']+'/tools/linux-native/owner.py '+mode+' --source-pin '+pin+'; oro_native_exit=$?; printf "LINUX_NATIVE_R7_'+label+'_EXIT_CODE=%s\\n" "$oro_native_exit"; exit "$oro_native_exit" )\n'
        (OUT/(number+'-'+label+'.COMMAND.txt')).write_text(cmd,encoding='utf-8',newline='\n')
    print(json.dumps(inventory))

if __name__=='__main__':main()
