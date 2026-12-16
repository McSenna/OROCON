"""Prepare the confirmed runtime-layout correction locally. No remote actions."""
from pathlib import Path
import ast,difflib,hashlib,io,json,re,tarfile

ROOT=Path(__file__).resolve().parents[2]
BASE=ROOT/'docs/verification/linux-native-campaign-correction-20261207-r2'
OUT=ROOT/'docs/verification/linux-native-runtime-custody-fix-20261207-r3'
BASE_APPROVAL='5938ed3239b98470705a96364c03b3cd1ab0974b55987ee18d6a2f721922d07e'
BASE_PIN='84a31927d9d41599d2767d0b1cd9d5081cc8bbaab47eaf587402723cce93f3d3'


def sha(data):return hashlib.sha256(data).hexdigest()


def change(text,before,after):
    if text.count(before)!=1:raise RuntimeError('PATCH_ANCHOR_STOP: '+before[:50])
    return text.replace(before,after)


def main():
    if OUT.exists():raise RuntimeError('PREPARATION_EXISTS_NO_OVERWRITE')
    approval=(BASE/'APPROVAL-SHA256SUMS.txt').read_bytes()
    if sha(approval)!=BASE_APPROVAL:raise RuntimeError('BASE_APPROVAL_CHANGED')
    for row in approval.decode().splitlines():
        pin,name=row.split('  ',1)
        if sha((BASE/name).read_bytes())!=pin:raise RuntimeError('BASE_MEMBER_CHANGED')
    manifest=(BASE/'LINUX-SHA256SUMS.txt').read_bytes()
    if sha(manifest)!=BASE_PIN:raise RuntimeError('BASE_SOURCE_PIN_STOP')
    leaves={}
    for row in manifest.decode().splitlines():
        pin,name=row.split('  ',1);body=(BASE/'source'/name).read_bytes()
        if sha(body)!=pin:raise RuntimeError('BASE_SOURCE_CHANGED')
        leaves[name]=body
    original=dict(leaves)
    patches={}
    for name in ('tools/native_linux_plan.py','tools/linux-native/common.py','tools/linux-native/owner.py','tools/linux-native/guard.py'):
        patches[name]=leaves[name].decode()
    name='tools/native_linux_plan.py';s=patches[name]
    s=change(s,"UNIT='oroconnect-unified-acceptance-r2.service'","UNIT='oroconnect-unified-native-r3.service'")
    s=change(s,"def runtime(lab_id):return '/run/oroconnect-unified-acceptance-r2-'+token(lab_id,16)",
        "def runtime(lab_id):return '/run/private/oroconnect-unified-acceptance-r3-'+token(lab_id,16)\n\ndef runtime_alias(lab_id):return '/run/oroconnect-unified-acceptance-r3-'+token(lab_id,16)")
    patches[name]=s
    name='tools/linux-native/common.py';s=patches[name]
    s=change(s,"UNIT='oroconnect-unified-acceptance-r2.service'","UNIT='oroconnect-unified-native-r3.service'")
    s=change(s,"'uid':p.stat().st_uid,'exe':","'uid':p.stat().st_uid,'gid':p.stat().st_gid,'exe':")
    before="    s=lab.lstat()\n    if lab.resolve()!=lab or not stat.S_ISDIR(s.st_mode)or s.st_uid!=os.getuid()or s.st_mode&0o077:\n        raise RuntimeError('PRIVATE_RUNTIME_CUSTODY_REQUIRED')"
    s=change(s,before,"    runtime_custody(lab,os.getuid(),os.getgid(),host=False)")
    # Keep the established sanitized formatter, regenerate its literal code set
    # after adding the new, independently tested custody functions.
    s=s[:s.index('\nSAFE_ERROR_CODES=')]
    s+='\n\n'+(ROOT/'tools/linux-native/runtime_custody.py').read_text()
    patches[name]=s
    name='tools/linux-native/owner.py';s=patches[name]
    s=change(s,"EVIDENCE=Path('/root/oroconnect-unified-acceptance-20261207-r2')","EVIDENCE=Path('/root/oroconnect-unified-acceptance-20261207-r3')")
    s=change(s,"    ls=lab.lstat()\n    if lab.resolve()!=lab or not stat.S_ISDIR(ls.st_mode)or ls.st_uid!=identity['uid']or ls.st_mode&0o077:\n        raise RuntimeError('RETAINED_RUNTIME_CUSTODY_STOP')\n    os.chown(lab,0,0);os.chmod(lab,0o700)",
        "    if 'gid'not in identity:raise RuntimeError('GUARD_IDENTITY_STOP')\n    proof=c.secure_runtime(lab,identity['uid'],identity['gid'])")
    s=change(s,"{'unit_invocation_id':invocation,'runtime':str(lab),'owner_uid':0,'mode':'0700'}",
        "{'unit_invocation_id':invocation,'runtime':str(lab),'runtime_alias':proof['runtime_alias'],'owner_uid':0,'owner_gid':0,'mode':'0700','device':proof['device'],'inode':proof['inode']}")
    s=change(s,"            if lab.stat().st_uid==0:\n", "            if lab.lstat().st_uid==0:\n                secured=c.runtime_custody(lab,0,0,host=True)\n")
    s=change(s,"if custody.get('unit_invocation_id')!=invocation or custody.get('runtime')!=str(lab)or members()!=[int(c.unit_state().get('MainPID','0'))]:",
        "if custody.get('unit_invocation_id')!=invocation or custody.get('runtime')!=str(lab)or custody.get('device')!=secured['device']or custody.get('inode')!=secured['inode']or members()!=[int(c.unit_state().get('MainPID','0'))]:")
    s=change(s,"        if members()or lab.stat().st_uid!=0 or lab.stat().st_mode&0o077:raise RuntimeError('PRIVATE_CLOSURE_UNCONFIRMED')",
        "        if members():raise RuntimeError('PRIVATE_CLOSURE_UNCONFIRMED')\n        c.runtime_custody(lab,0,0,host=True)")
    s=change(s,"    startup=reconciled_startup()\n", "    startup=reconciled_startup()\n    c.runtime_parent_custody(host=True)\n")
    s=change(s,"    if lab.exists()or lab.is_symlink():raise RuntimeError('RUNTIME_TARGET_EXISTS')", "    c.runtime_unused(lab)")
    patches[name]=s
    name='tools/linux-native/guard.py';s=patches[name]
    s=change(s,'error.args[0]in SAFE_CODES:', 'error.args[0]in (SAFE_CODES|c.SAFE_ERROR_CODES):')
    patches[name]=s
    codes=set()
    for text in [*patches.values(),leaves['tools/linux-native/driver.py'].decode()]:
        for node in ast.walk(ast.parse(text)):
            if isinstance(node,ast.Raise)and isinstance(node.exc,ast.Call)and isinstance(node.exc.func,ast.Name)and node.exc.func.id=='RuntimeError'and len(node.exc.args)==1 and isinstance(node.exc.args[0],ast.Constant)and isinstance(node.exc.args[0].value,str)and re.fullmatch('[A-Z0-9_]{1,96}',node.exc.args[0].value):codes.add(node.exc.args[0].value)
    formatter=(BASE/'source/tools/linux-native/common.py').read_text().split('\ndef failure(error):',1)[1]
    patches['tools/linux-native/common.py']+='\nSAFE_ERROR_CODES=frozenset('+repr(tuple(sorted(codes)))+')\n\ndef failure(error):'+formatter
    OUT.mkdir();source=OUT/'source';source.mkdir()
    for name,text in patches.items():ast.parse(text,filename=name);leaves[name]=text.encode()
    diffs=[]
    for name,body in sorted(leaves.items()):
        p=source/name;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(body)
        if body!=original[name]:diffs.append(''.join(difflib.unified_diff(original[name].decode().splitlines(True),body.decode().splitlines(True),fromfile='preserved-r2/'+name,tofile='runtime-fix-r3/'+name)))
    updated=''.join(sha(body)+'  '+name+'\n'for name,body in sorted(leaves.items())).encode();pin=sha(updated)
    (source/'LINUX-SHA256SUMS.txt').write_bytes(updated)
    entries={name:text.encode()for name,text in patches.items()};entries['LINUX-SHA256SUMS.txt']=updated
    archive=OUT/'RUNTIME-CUSTODY-FIX.tar'
    with tarfile.open(archive,'w',format=tarfile.USTAR_FORMAT)as tar:
        for name,body in sorted(entries.items()):
            e=tarfile.TarInfo(name);e.size=len(body);e.uid=e.gid=0;e.mode=0o444;e.mtime=0;tar.addfile(e,io.BytesIO(body))
    (OUT/'SOURCE-DIFF.txt').write_text(''.join(diffs),encoding='utf-8')
    (OUT/'BASE-LINUX-SHA256SUMS.txt').write_bytes(manifest)
    (OUT/'LINUX-SHA256SUMS.txt').write_bytes(updated)
    inventory={'source_entries':1180,'changed_files':sorted(patches),'unchanged_files':1176,'backend_files_changed':0,
        'base_approval':BASE_APPROVAL,'base_source_pin':BASE_PIN,'new_source_pin':pin,
        'archive_sha256':sha(archive.read_bytes()),'archive_bytes':archive.stat().st_size,
        'remote_archive':'/home/oroconnect/oroconnect-unified-native-runtime-fix-20261207-r3.tar',
        'new_source':'/opt/oroconnect-unified-acceptance-source-'+pin,
        'new_evidence':'/root/oroconnect-unified-acceptance-20261207-r3',
        'new_unit':'oroconnect-unified-native-r3.service',
        'canonical_runtime_prefix':'/run/private/oroconnect-unified-acceptance-r3-'}
    (OUT/'INVENTORY.json').write_text(json.dumps(inventory,indent=2)+'\n')
    uploader=(BASE/'owner_upload.py').read_text().replace('HARNESS-CORRECTION.tar','RUNTIME-CUSTODY-FIX.tar').replace('/home/oroconnect/oroconnect-unified-native-correction-20261207-r2.tar',inventory['remote_archive']).replace('EXCLUSIVE_NATIVE_R2_HARNESS_UPLOAD_VERIFIED_NOT_EXECUTED','EXCLUSIVE_NATIVE_R3_RUNTIME_FIX_UPLOAD_VERIFIED_NOT_EXECUTED')
    (OUT/'owner_upload.py').write_text(uploader,encoding='utf-8',newline='\n')
    stage=(BASE/'00-STAGE.READABLE.COMMAND.txt').read_text()
    stage=change(stage,"OLD_PIN='46fbabd9113904c18b258ba862b9009b63183b0f295a613f3b789767ecbff107'","OLD_PIN="+repr(BASE_PIN))
    stage=change(stage,"NEW_PIN='"+BASE_PIN+"'","NEW_PIN="+repr(pin))
    old=json.loads((BASE/'INVENTORY.json').read_text())
    stage=change(stage,"ARCHIVE_PIN="+repr(old['archive_sha256']),"ARCHIVE_PIN="+repr(inventory['archive_sha256']))
    stage=change(stage,'ARCHIVE_BYTES='+str(old['archive_bytes']),'ARCHIVE_BYTES='+str(inventory['archive_bytes']))
    stage=stage.replace(old['remote_archive'],inventory['remote_archive']).replace('oroconnect-unified-native-correction-stage-','oroconnect-unified-native-runtime-fix-stage-').replace('20261207-r2.json','20261207-r3.json')
    stage=change(stage,"('common','owner','driver','guard')","('common','owner','guard')")
    stage=change(stage,"'harness_changes':5","'harness_changes':4")
    stage=stage.replace('ORO_NATIVE_R2_STAGE','ORO_NATIVE_R3_STAGE').replace('LINUX_NATIVE_R2_','LINUX_NATIVE_R3_')
    (OUT/'00-STAGE.READABLE.COMMAND.txt').write_text(stage,encoding='utf-8',newline='\n')
    for number,mode,label in [('01','--check-only','PREFLIGHT'),('02','--execute','CAMPAIGN'),('03','--readback','READBACK'),('04','--cleanup','COMPENSATION')]:
        command='( /usr/bin/python3 -I -S -B '+inventory['new_source']+'/tools/linux-native/owner.py '+mode+' --source-pin '+pin+'; oro_native_exit=$?; printf "LINUX_NATIVE_R3_'+label+'_EXIT_CODE=%s\\n" "$oro_native_exit"; exit "$oro_native_exit" )\n'
        (OUT/(number+'-'+label+'.COMMAND.txt')).write_text(command,encoding='utf-8',newline='\n')
    print(json.dumps(inventory))


if __name__=='__main__':main()
