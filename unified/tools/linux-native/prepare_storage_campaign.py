"""Derive fresh R5 exclusively from sealed R4; no remote action or SQL."""
from pathlib import Path
import ast,difflib,hashlib,io,json,tarfile

ROOT=Path(__file__).resolve().parents[2]
BASE=ROOT/'docs/verification/linux-native-php-runtime-fix-20261207-r4'
OUT=ROOT/'docs/verification/linux-native-storage-fix-20261207-r5'
APPROVAL='a18162fb1873415ce1a1b2c1adcd1b046c74705868a34e672c1256a32c4baf3f'
BASE_PIN='d0f035bfc1b56bdee5a78f0cac2f927d2aedf3393f0be70bc0a913371110cf77'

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
        patches[name]=leaves[name].decode().replace('\r\n','\n').replace('oroconnect-unified-native-r4','oroconnect-unified-native-r5').replace('oroconnect-unified-acceptance-r4-','oroconnect-unified-acceptance-r5-').replace('oroconnect-unified-acceptance-20261207-r4','oroconnect-unified-acceptance-20261207-r5')
    s=leaves['tools/linux-native/driver.py'].decode().replace('\r\n','\n')
    helper=(ROOT/'tools/linux-native/storage_marker.py').read_text()
    s=change(s,'class Cancelled(BaseException):pass',helper+'\n\nclass Cancelled(BaseException):pass')
    s=change(s,"    c.exclusive(lab/'ATTEMPT.json'", "    storage_setup=initialize_storage_marker(lab)\n    c.exclusive(lab/'ATTEMPT.json'")
    s=change(s,"'synthetic_only':True}\n    def spawn", "'synthetic_only':True,'storage_setup':storage_setup}\n    def spawn")
    s=change(s,"            report['http_failure']=scenario.LAST_HTTP_FAILURE", "            report['http_failure']=scenario.LAST_HTTP_FAILURE\n            report['last_http_response']=scenario.LAST_HTTP_RESPONSE")
    patches['tools/linux-native/driver.py']=s
    s=leaves['tools/registration_http_scenario.py'].decode().replace('\r\n','\n')
    s=change(s,'LAST_HTTP_FAILURE={}','''LAST_HTTP_FAILURE={}
LAST_HTTP_RESPONSE={}

def response_metadata(path,status,value,kind):
 # Fixed route labels only; query strings/IDs and all bodies/headers are omitted.
 safe_path=path.split('?',1)[0]
 if safe_path not in ('csrf-token','register/intake-policy','register/intake','register/intake/evidence','register/intake/review','register/intake/extract','register/intake/submit','register/intake/resubmit','register/intake/correction-begin','register/email-otp/request','register/email-otp/verify','login','appointment/create','appointment/cancel','complaint/create','complaint/update-status'):
  safe_path='REDACTED_ROUTE'
 data=value.get('data')if isinstance(value,dict)else None
 code=data.get('code')if isinstance(data,dict)else None
 safe_code=code if isinstance(code,str)and(re.fullmatch(r'(?:INTAKE|INTEGRATION|CSRF|KYC|UNIFIED)_[A-Z0-9_]{1,80}',code)or code in ('VALIDATION_FAILED','RECONCILIATION_REQUIRED','request_too_large','invalid_json','invalid_json_object','invalid_content_type','duplicate_json_key','json_too_deep','validation_failed','unsupported_intake_contract'))else None
 result=dict(route=safe_path,actual_status=status,response_kind=kind,safe_code=safe_code)
 if isinstance(value,dict)and isinstance(value.get('success'),bool):result['success']=value['success']
 LAST_HTTP_RESPONSE.clear();LAST_HTTP_RESPONSE.update(result)
 if status>=400 or result.get('success')is False or kind in ('invalid_json','oversized'):
  LAST_HTTP_FAILURE.clear();LAST_HTTP_FAILURE.update(result)
 return result
''')
    s=change(s,"   value=r.read(131073);assert len(value)<=131072\n   if 'application/json' not in r.headers.get('Content-Type',''):return r.status,value,r.headers\n   return r.status,json.loads(value),r.headers", """   value=r.read(131073)
   if len(value)>131072:
    response_metadata(path,r.status,None,'oversized');raise RuntimeError('HTTP_RESPONSE_BOUND_STOP')
   if 'application/json' not in r.headers.get('Content-Type',''):
    response_metadata(path,r.status,None,'non_json');return r.status,value,r.headers
   try:parsed=json.loads(value)
   except (ValueError,UnicodeError):
    response_metadata(path,r.status,None,'invalid_json');raise RuntimeError('HTTP_RESPONSE_JSON_STOP')from None
   response_metadata(path,r.status,parsed,'json')
   return r.status,parsed,r.headers""")
    start=s.index('  if status!=expected:\n',s.index(' def post('));end=s.index("  check(status==expected",start)
    s=s[:start]+"  if status!=expected:\n   result=response_metadata(path,status,v,'json'if isinstance(v,dict)else'non_json')\n   LAST_HTTP_FAILURE.clear();LAST_HTTP_FAILURE.update(result,expected_status=expected)\n"+s[end:]
    patches['tools/registration_http_scenario.py']=s
    for name,text in patches.items():ast.parse(text,filename=name);leaves[name]=text.encode()
    OUT.mkdir();source=OUT/'source';source.mkdir();diffs=[]
    for name,body in sorted(leaves.items()):
        target=source/name;target.parent.mkdir(parents=True,exist_ok=True);target.write_bytes(body)
        if body!=original[name]:diffs.append(''.join(difflib.unified_diff(original[name].decode().replace('\r\n','\n').splitlines(True),body.decode().splitlines(True),fromfile='preserved-r4/'+name,tofile='storage-r5/'+name)))
    manifest=''.join(sha(body)+'  '+name+'\n'for name,body in sorted(leaves.items())).encode();pin=sha(manifest)
    for path in (source/'LINUX-SHA256SUMS.txt',OUT/'LINUX-SHA256SUMS.txt'):path.write_bytes(manifest)
    (OUT/'BASE-LINUX-SHA256SUMS.txt').write_bytes(old_manifest)
    (OUT/'SOURCE-DIFF.txt').write_text(''.join(diffs),encoding='utf-8')
    archive=OUT/'STORAGE-CORRECTION.tar';members={name:text.encode()for name,text in patches.items()}|{'LINUX-SHA256SUMS.txt':manifest}
    with tarfile.open(archive,'w',format=tarfile.USTAR_FORMAT)as tar:
        for name,body in sorted(members.items()):
            info=tarfile.TarInfo(name);info.size=len(body);info.uid=info.gid=0;info.mode=0o444;info.mtime=0;tar.addfile(info,io.BytesIO(body))
    remote='/home/oroconnect/oroconnect-unified-native-storage-fix-20261207-r5.tar'
    inventory=dict(base_approval=APPROVAL,base_source_pin=BASE_PIN,new_source_pin=pin,source_entries=len(leaves),changed_files=sorted(patches),unchanged_files=sum(body==original[name]for name,body in leaves.items()),backend_files_changed=0,archive_bytes=archive.stat().st_size,archive_sha256=sha(archive.read_bytes()),remote_archive=remote,new_source='/opt/oroconnect-unified-acceptance-source-'+pin,new_evidence='/root/oroconnect-unified-acceptance-20261207-r5',new_unit='oroconnect-unified-native-r5.service')
    (OUT/'INVENTORY.json').write_text(json.dumps(inventory,indent=2)+'\n')
    old=json.loads((BASE/'INVENTORY.json').read_text());stage=(BASE/'00-STAGE.READABLE.COMMAND.txt').read_text()
    stage=change(stage,"OLD_PIN='"+old['base_source_pin']+"'","OLD_PIN='"+BASE_PIN+"'")
    stage=change(stage,"NEW_PIN='"+BASE_PIN+"'","NEW_PIN='"+pin+"'")
    stage=change(stage,"ARCHIVE_PIN='"+old['archive_sha256']+"'","ARCHIVE_PIN='"+inventory['archive_sha256']+"'")
    stage=change(stage,'ARCHIVE_BYTES='+str(old['archive_bytes']),'ARCHIVE_BYTES='+str(inventory['archive_bytes']))
    stage=stage.replace(old['remote_archive'],remote).replace('oroconnect-unified-native-php-runtime-fix-stage-','oroconnect-unified-native-storage-fix-stage-').replace('20261207-r4.json','20261207-r5.json')
    stage=change(stage,"len(original)==1180","len(original)==1181")
    lines=stage.splitlines();idx=next(i for i,line in enumerate(lines)if line.startswith(' expected='))
    lines[idx]=' expected='+repr(set(members));stage='\n'.join(lines)+'\n'
    stage=change(stage,"set(updated)==set(original)|{'tools/php_runtime_requirements.py'}","set(updated)==set(original)")
    stage=change(stage,"'harness_changes':7","'harness_changes':5")
    stage=stage.replace('ORO_NATIVE_R4_STAGE','ORO_NATIVE_R5_STAGE').replace('LINUX_NATIVE_R4_','LINUX_NATIVE_R5_')
    (OUT/'00-STAGE.READABLE.COMMAND.txt').write_text(stage,encoding='utf-8',newline='\n')
    uploader=(BASE/'owner_upload.py').read_text().replace('PHP-RUNTIME-CORRECTION.tar','STORAGE-CORRECTION.tar').replace(old['remote_archive'],remote).replace('EXCLUSIVE_NATIVE_R4_PHP_RUNTIME_UPLOAD_VERIFIED_NOT_EXECUTED','EXCLUSIVE_NATIVE_R5_STORAGE_UPLOAD_VERIFIED_NOT_EXECUTED')
    (OUT/'owner_upload.py').write_text(uploader,encoding='utf-8',newline='\n')
    for number,mode,label in [('01','--check-only','PREFLIGHT'),('02','--execute','CAMPAIGN'),('03','--readback','READBACK'),('04','--cleanup','COMPENSATION')]:
        cmd='( /usr/bin/python3 -I -S -B '+inventory['new_source']+'/tools/linux-native/owner.py '+mode+' --source-pin '+pin+'; oro_native_exit=$?; printf "LINUX_NATIVE_R5_'+label+'_EXIT_CODE=%s\\n" "$oro_native_exit"; exit "$oro_native_exit" )\n'
        (OUT/(number+'-'+label+'.COMMAND.txt')).write_text(cmd,encoding='utf-8',newline='\n')
    print(json.dumps(inventory))

if __name__=='__main__':main()
