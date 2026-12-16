"""Local-only thin harness correction. Never uploads, launches or connects SQL."""
from pathlib import Path
import ast,difflib,hashlib,io,json,re,tarfile

ROOT=Path(__file__).resolve().parents[2]
OLD=ROOT/'docs/verification/vps-native-campaign-20261207-r1/ready-for-review'
OUT=ROOT/'docs/verification/linux-native-campaign-correction-20261207-r2'
OLD_PIN='46fbabd9113904c18b258ba862b9009b63183b0f295a613f3b789767ecbff107'
OLD_MANIFEST='8ce95a2305af662cd890ec90ccecc49201cad773aea923873c2bb184b9664924'
NEW_UNIT='oroconnect-unified-acceptance-r2.service'


def sha(data):return hashlib.sha256(data).hexdigest()


def replace(text,old,new):
    if text.count(old)!=1:raise RuntimeError('PATCH_ANCHOR_NOT_UNIQUE: '+old[:48])
    return text.replace(old,new)


RECEIPT_CHECK='''def reconciled_startup():
    root=Path('/root/oroconnect-unified-startup-probe-20261207-r1')
    s=root.lstat()
    if root.resolve()!=root or not stat.S_ISDIR(s.st_mode)or s.st_uid!=0 or s.st_mode&0o077:raise RuntimeError('STARTUP_RECEIPT_CUSTODY_STOP')
    def read(name):
        p=root/name;s=p.lstat()
        if p.resolve()!=p or not stat.S_ISREG(s.st_mode)or s.st_uid!=0 or s.st_nlink!=1 or s.st_mode&0o077 or s.st_size>65536:raise RuntimeError('STARTUP_RECEIPT_CUSTODY_STOP')
        return json.loads(p.read_bytes())
    a=read('ATTEMPT.json');r=read('RESULT.json')
    if a.get('lab_id')!='bd5edeba48af9be2'or r.get('lab_id')!=a['lab_id']or a.get('source_pin')!='46fbabd9113904c18b258ba862b9009b63183b0f295a613f3b789767ecbff107'or a.get('diagnostic_source_sha256')!='6ef0dacd374666ea95fe253226d315f780487ab330723b894f9b2f3d055ae3f3':raise RuntimeError('STARTUP_RECEIPT_BINDING_STOP')
    if r.get('status')!='PASS'or type(r.get('supervisor_exit_code'))is not int or r['supervisor_exit_code']!=0 or any(r.get(k)is not True for k in ('unit_closed','runtime_absent','production_service_generations_unchanged')):raise RuntimeError('STARTUP_RECEIPT_RESULT_STOP')
    workers=r.get('worker')
    if not isinstance(workers,list)or len(workers)!=1:raise RuntimeError('STARTUP_RECEIPT_RESULT_STOP')
    w=workers[0];paths=w.get('protected_path_readability')
    if w.get('status')!='STARTUP_ADMISSION_PASS_NO_DATABASE_NO_HTTP'or w.get('database_started')is not False or w.get('http_started')is not False or w.get('models_executed')!=0 or not isinstance(paths,dict)or set(paths)!={'/var/lib/mysql','/run/mysqld','/etc/mysql','/var/www','/etc/oroconnect','/root'}or any(v is not False for v in paths.values()):raise RuntimeError('STARTUP_RECEIPT_RESULT_STOP')
    if read('PRODUCTION-BEFORE.json')!=read('PRODUCTION-AFTER.json'):raise RuntimeError('STARTUP_PRODUCTION_METADATA_STOP')
    return {'lab_id':a['lab_id'],'status':'SAVED_STARTUP_PASS_RECONCILED','original_shell_exit':'UNVERIFIED_TRUNCATED_MARKER'}


def startup_events(text):
    values=[]
    for line in text.splitlines():
        if not line.startswith('NATIVE_LINUX_GUARD_STOP '):continue
        raw=json.loads(line.split(' ',1)[1])
        if not isinstance(raw,dict):raise RuntimeError('STARTUP_EVENT_FORMAT_STOP')
        values.append({'safe_reason':raw.get('safe_reason')if raw.get('safe_reason')in c.SAFE_ERROR_CODES else'UNRECOGNIZED_FAILURE_REDACTED',
            'phase':raw.get('phase')if raw.get('phase')in {'ENTRY','ARGUMENTS','PLAN_AND_LAB','SOURCE_INTEGRITY','PLATFORM_INPUT','NAMESPACE_AND_CUSTODY','RESOURCE_ADMISSION','SIGNAL_HANDLERS','DRIVER_START','DRIVER_IDENTITY','WORKER_SUPERVISION'}else'UNKNOWN_PHASE',
            'observed_worker_invocation_id':raw.get('unit_invocation_id')if isinstance(raw.get('unit_invocation_id'),str)and re.fullmatch('[a-f0-9]{32}',raw['unit_invocation_id'])else None})
    return values


'''


def main():
    if OUT.exists():raise RuntimeError('CORRECTION_ALREADY_PREPARED_NO_OVERWRITE')
    manifest=(OLD/'APPROVAL-SHA256SUMS.txt').read_bytes()
    if sha(manifest)!=OLD_MANIFEST:raise RuntimeError('ORIGINAL_APPROVAL_CHANGED')
    for row in manifest.decode().splitlines():
        pin,name=row.split('  ',1)
        if sha((OLD/name).read_bytes())!=pin:raise RuntimeError('ORIGINAL_MEMBER_CHANGED')
    leaves={}
    with tarfile.open(OLD/'UNIFIED-NATIVE-BUNDLE.tar','r:')as tar:
        for member in tar.getmembers():
            if member.name!='LINUX-SHA256SUMS.txt':leaves[member.name]=tar.extractfile(member).read()
    old_source=''.join(sha(data)+'  '+name+'\n'for name,data in sorted(leaves.items())).encode()
    if sha(old_source)!=OLD_PIN or len(leaves)!=1180:raise RuntimeError('ORIGINAL_SOURCE_PROJECTION_STOP')
    original=dict(leaves);changes={}
    for name in ('common.py','owner.py','driver.py'):
        changes['tools/linux-native/'+name]=leaves['tools/linux-native/'+name].decode()
    changes['tools/linux-native/guard.py']=(ROOT/'tools/linux-native/guard.py').read_text()
    changes['tools/native_linux_plan.py']=leaves['tools/native_linux_plan.py'].decode()
    name='tools/native_linux_plan.py';text=changes[name]
    text=replace(text,"UNIT='oroconnect-unified-acceptance.service'","UNIT='"+NEW_UNIT+"'")
    text=replace(text,"return '/run/oroconnect-unified-acceptance-'+token(lab_id,16)","return '/run/oroconnect-unified-acceptance-r2-'+token(lab_id,16)")
    changes[name]=text
    name='tools/linux-native/common.py'
    changes[name]=replace(changes[name],"UNIT='oroconnect-unified-acceptance.service'","UNIT='"+NEW_UNIT+"'")
    name='tools/linux-native/owner.py';text=changes[name]
    text=replace(text,"EVIDENCE=Path('/root/oroconnect-unified-acceptance-20261207-r1')","EVIDENCE=Path('/root/oroconnect-unified-acceptance-20261207-r2')")
    text=replace(text,'def driver_receipt(lab):',RECEIPT_CHECK+'def driver_receipt(lab):')
    text=replace(text,'    rootstat=c.ROOT.lstat()','    startup=reconciled_startup()\n    rootstat=c.ROOT.lstat()')
    text=replace(text,"'services_started':False}));return 0","'services_started':False,'startup_receipt':startup}));return 0")
    text=replace(text,"c.exclusive(EVIDENCE/'PLATFORM.json',meta);", "c.exclusive(EVIDENCE/'STARTUP-ADMISSION.json',startup);c.exclusive(EVIDENCE/'PLATFORM.json',meta);")
    text=replace(text,"['ATTEMPT.json','PLATFORM.json'","['ATTEMPT.json','STARTUP-ADMISSION.json','STARTUP-ERRORS.json','PLATFORM.json'")
    text=replace(text,"        guard=[json.loads", "        stops=startup_events(text)\n        c.exclusive(EVIDENCE/'STARTUP-ERRORS.json',{'events':stops,'unit_metadata_captured':invocation is not None})\n        guard=[json.loads")
    text=replace(text,"unit_invocation_id=invocation,supervisor_exit_code=p.returncode,guard=guard)","unit_invocation_id=invocation,supervisor_exit_code=p.returncode,guard=guard,startup_errors=stops)")
    text=replace(text,"result['safe_error']=type(e).__name__;result['unit_invocation_id']=invocation","result.update(c.failure(e));result['unit_invocation_id']=invocation")
    text=replace(text,"result['safe_error']=type(e).__name__","result.update(c.failure(e))")
    text=replace(text,"'unit_closed':result.get('unit_closed',False),'automatic_retry':False}","'unit_closed':result.get('unit_closed',False),'automatic_retry':False,'safe_reason':result.get('safe_reason'),'startup_errors':result.get('startup_errors',[])}")
    text=replace(text,"{'status':'LINUX_NATIVE_STOP_NO_RETRY','error_class':type(e).__name__}","dict(status='LINUX_NATIVE_STOP_NO_RETRY',**c.failure(e))")
    changes[name]=text
    name='tools/linux-native/driver.py';text=changes[name]
    text=replace(text,"report.update(status='FAIL_PRESERVE_STATE',safe_error=type(e).__name__)","report.update(status='FAIL_PRESERVE_STATE',**c.failure(e))")
    text=replace(text,"{'error_class':type(e).__name__}","c.failure(e)")
    # Safe generated step labels identify failed subprocesses without request or
    # configuration contents. No SQL, password, OTP, image, or raw log is printed.
    text=replace(text,"    def spawn(argv,label,stdin=False):\n", "    def spawn(argv,label,stdin=False):\n        report['last_started_step']=label\n")
    changes[name]=text
    # Build a literal allowlist from reviewed fixed RuntimeError string literals.
    # Unknown dynamic exception messages remain redacted; never accept arbitrary
    # uppercase request/provider text as a safe code.
    codes=set()
    for text in changes.values():
        for node in ast.walk(ast.parse(text)):
            if isinstance(node,ast.Raise)and isinstance(node.exc,ast.Call)and isinstance(node.exc.func,ast.Name)and node.exc.func.id=='RuntimeError'and len(node.exc.args)==1 and isinstance(node.exc.args[0],ast.Constant)and isinstance(node.exc.args[0].value,str)and re.fullmatch('[A-Z0-9_]{1,96}',node.exc.args[0].value):codes.add(node.exc.args[0].value)
    helper="\nSAFE_ERROR_CODES=frozenset("+repr(tuple(sorted(codes)))+")\n\ndef failure(error):\n    args=error.args\n    code=args[0]if type(error)is RuntimeError and len(args)==1 and type(args[0])is str and args[0]in SAFE_ERROR_CODES else 'UNRECOGNIZED_FAILURE_REDACTED'\n    kind=type(error).__name__\n    return {'safe_reason':code,'safe_error':kind if kind in {'RuntimeError','ValueError','TypeError','KeyError','OSError','PermissionError','FileNotFoundError','TimeoutExpired','JSONDecodeError'}else'OtherError'}\n"
    changes['tools/linux-native/common.py']+=helper
    OUT.mkdir();source=OUT/'source';source.mkdir();patches={}
    for name,text in changes.items():
        ast.parse(text,filename=name);leaves[name]=text.encode();patches[name]=leaves[name]
    diffs=[]
    for name,data in sorted(leaves.items()):
        p=source/name;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(data)
        if data!=original[name]:diffs.append(''.join(difflib.unified_diff(original[name].decode().splitlines(True),data.decode().splitlines(True),fromfile='sealed-r1/'+name,tofile='corrected-r2/'+name)))
    source_manifest=''.join(sha(data)+'  '+name+'\n'for name,data in sorted(leaves.items())).encode()
    source_pin=sha(source_manifest);(source/'LINUX-SHA256SUMS.txt').write_bytes(source_manifest)
    patches['LINUX-SHA256SUMS.txt']=source_manifest
    archive=OUT/'HARNESS-CORRECTION.tar'
    with tarfile.open(archive,'w',format=tarfile.USTAR_FORMAT)as tar:
        for name,data in sorted(patches.items()):
            entry=tarfile.TarInfo(name);entry.size=len(data);entry.mode=0o444;entry.uid=entry.gid=0;entry.mtime=0;tar.addfile(entry,io.BytesIO(data))
    (OUT/'SOURCE-DIFF.txt').write_text(''.join(diffs),encoding='utf-8')
    inventory={'source_entries':len(leaves),'changed_files':sorted(changes),'unchanged_files':len(leaves)-len(changes),
        'backend_files_changed':0,'old_source_pin':OLD_PIN,'new_source_pin':source_pin,
        'archive_sha256':sha(archive.read_bytes()),'archive_bytes':archive.stat().st_size,
        'new_unit':NEW_UNIT,'new_evidence':'/root/oroconnect-unified-acceptance-20261207-r2',
        'remote_archive':'/home/oroconnect/oroconnect-unified-native-correction-20261207-r2.tar',
        'new_source':'/opt/oroconnect-unified-acceptance-source-'+source_pin,'automatic_retry':False}
    (OUT/'INVENTORY.json').write_text(json.dumps(inventory,indent=2)+'\n')
    (OUT/'ORIGINAL-LINUX-SHA256SUMS.txt').write_bytes(old_source)
    (OUT/'LINUX-SHA256SUMS.txt').write_bytes(source_manifest)
    uploader=(OLD/'owner_upload.py').read_text().replace('UNIFIED-NATIVE-BUNDLE.tar','HARNESS-CORRECTION.tar').replace('/home/oroconnect/oroconnect-unified-native-20261207-r1.tar',inventory['remote_archive'])
    (OUT/'owner_upload.py').write_text(uploader,encoding='utf-8',newline='\n')
    for number,mode,label in [('01','--check-only','PREFLIGHT'),('02','--execute','CAMPAIGN'),('03','--readback','READBACK'),('04','--cleanup','COMPENSATION')]:
        command='( /usr/bin/python3 -I -S -B '+inventory['new_source']+'/tools/linux-native/owner.py '+mode+' --source-pin '+source_pin+'; oro_native_exit=$?; printf "LINUX_NATIVE_R2_'+label+'_EXIT_CODE=%s\\n" "$oro_native_exit"; exit "$oro_native_exit" )\n'
        (OUT/(number+'-'+label+'.COMMAND.txt')).write_text(command,encoding='utf-8',newline='\n')
    print(json.dumps(inventory))


if __name__=='__main__':main()
