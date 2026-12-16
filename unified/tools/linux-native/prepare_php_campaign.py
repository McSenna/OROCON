"""Build a minimal PHP-runtime correction from sealed R3. No remote actions."""
from pathlib import Path
import ast,difflib,hashlib,io,json,tarfile

ROOT=Path(__file__).resolve().parents[2]
BASE=ROOT/'docs/verification/linux-native-runtime-custody-fix-20261207-r3'
OUT=ROOT/'docs/verification/linux-native-php-runtime-fix-20261207-r4'
APPROVAL='40c03a8f4693908bdf01a19626bd2cb6ca16f5d7b852c5251727fdc5d1ed2a04'
BASE_PIN='5f824f372b84e216dbfbe344eb0b539a3dbe9a384aa34b571875684bc20eaca2'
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
        patches[name]=leaves[name].decode().replace('oroconnect-unified-native-r3','oroconnect-unified-native-r4').replace('oroconnect-unified-acceptance-r3-','oroconnect-unified-acceptance-r4-').replace('oroconnect-unified-acceptance-20261207-r3','oroconnect-unified-acceptance-20261207-r4')
    s=patches['tools/native_linux_plan.py']
    s=change(s,'from pathlib import PurePosixPath\nimport re','from pathlib import Path,PurePosixPath\nimport re,runpy')
    s=change(s,"MODULE_ORDER=('mysqlnd','pdo','pdo_mysql','mbstring','fileinfo','gd','openssl','curl')", "MODULE_ORDER=runpy.run_path(str(Path(__file__).with_name('php_runtime_requirements.py')))['LOAD_ORDER']")
    patches['tools/native_linux_plan.py']=s
    patches['tools/vps-native-preflight.py']=(ROOT/'tools/vps-native-preflight.py').read_text()
    patches['tools/php_runtime_requirements.py']=(ROOT/'tools/php_runtime_requirements.py').read_text()
    s=leaves['tools/registration_http_scenario.py'].decode()
    s=change(s,'import http.cookiejar,json,secrets,subprocess,time,urllib.request,urllib.error','import http.cookiejar,json,re,secrets,subprocess,time,urllib.request,urllib.error')
    s=change(s,'DEADLINE=None','DEADLINE=None\nLAST_HTTP_FAILURE={}')
    s=change(s,"  status,v,h=self.call(path,body);check(status==expected,path+' status '+str(expected));return v",'''  status,v,h=self.call(path,body)
  if status!=expected:
   data=v.get('data')if isinstance(v,dict)else None;code=data.get('code')if isinstance(data,dict)else None
   safe_code=code if isinstance(code,str)and(re.fullmatch(r'(?:INTAKE|INTEGRATION|CSRF|KYC|UNIFIED)_[A-Z0-9_]{1,80}',code)or code in ('VALIDATION_FAILED','RECONCILIATION_REQUIRED','request_too_large','invalid_json','invalid_json_object','invalid_content_type','duplicate_json_key','json_too_deep','validation_failed','unsupported_intake_contract'))else None
   safe_path=path if path in ('register/intake','register/intake/review','register/intake/extract','register/intake/submit','register/intake/resubmit','register/intake/correction-begin','register/email-otp/request','register/email-otp/verify','login','appointment/create','appointment/cancel','complaint/create','complaint/update-status')else 'REDACTED_ROUTE'
   LAST_HTTP_FAILURE.clear();LAST_HTTP_FAILURE.update(route=safe_path,expected_status=expected,actual_status=status,response_kind='json'if isinstance(v,dict)else'non_json',safe_code=safe_code)
  check(status==expected,path+' status '+str(expected));return v''')
    patches['tools/registration_http_scenario.py']=s
    s=leaves['tools/linux-native/driver.py'].decode()
    listener=(ROOT/'tools/linux-native/listener_check.py').read_text()
    s=change(s,'class Cancelled(BaseException):pass',listener+'\n\nclass Cancelled(BaseException):pass')
    s=change(s,"        if 'scenario'in locals():report['http_checks']=scenario.CHECKS", "        report.update(failure_status=report['status'],failed_step=report.get('last_started_step'))\n        if 'scenario'in locals():\n            report['http_checks']=scenario.CHECKS\n            report['http_failure']=scenario.LAST_HTTP_FAILURE")
    s=change(s,"        if absent:\n            for port in [plan.DB_PORT,plan.HTTP_PORT]:\n                try:\n                    with socket.socket()as s:s.bind(('127.0.0.1',port))\n                except OSError:report['status']='STOP_LISTENER_UNCONFIRMED'", "        if absent:\n            def bind_private(port):\n                with socket.socket()as sock:sock.bind(('127.0.0.1',port))\n            report['port_closure']=[]\n            for port in [plan.DB_PORT,plan.HTTP_PORT]:\n                try:proof=closed_port_check(port,bind_private)\n                except Exception:proof={'port':port,'closed':False,'reason':'TCP_METADATA_UNCONFIRMED'}\n                report['port_closure'].append(proof)\n                if not proof['closed']:report['status']='STOP_LISTENER_UNCONFIRMED'")
    patches['tools/linux-native/driver.py']=s
    for name,text in patches.items():ast.parse(text,filename=name);leaves[name]=text.encode()
    OUT.mkdir();source=OUT/'source';source.mkdir()
    diffs=[]
    for name,body in sorted(leaves.items()):
        target=source/name;target.parent.mkdir(parents=True,exist_ok=True);target.write_bytes(body)
        if body!=original.get(name):diffs.append(''.join(difflib.unified_diff(original.get(name,b'').decode().splitlines(True),body.decode().splitlines(True),fromfile='preserved-r3/'+name,tofile='php-runtime-r4/'+name)))
    manifest=''.join(sha(body)+'  '+name+'\n'for name,body in sorted(leaves.items())).encode();pin=sha(manifest)
    (source/'LINUX-SHA256SUMS.txt').write_bytes(manifest)
    (OUT/'LINUX-SHA256SUMS.txt').write_bytes(manifest)
    (OUT/'BASE-LINUX-SHA256SUMS.txt').write_bytes(old_manifest)
    (OUT/'SOURCE-DIFF.txt').write_text(''.join(diffs),encoding='utf-8')
    archive=OUT/'PHP-RUNTIME-CORRECTION.tar';members={name:text.encode()for name,text in patches.items()}|{'LINUX-SHA256SUMS.txt':manifest}
    with tarfile.open(archive,'w',format=tarfile.USTAR_FORMAT)as tar:
        for name,body in sorted(members.items()):
            info=tarfile.TarInfo(name);info.size=len(body);info.uid=info.gid=0;info.mode=0o444;info.mtime=0;tar.addfile(info,io.BytesIO(body))
    remote='/home/oroconnect/oroconnect-unified-native-php-runtime-fix-20261207-r4.tar'
    inventory={'base_approval':APPROVAL,'base_source_pin':BASE_PIN,'new_source_pin':pin,'source_entries':len(leaves),'changed_files':sorted(patches),'unchanged_files':sum(body==original.get(name)for name,body in leaves.items()),'backend_files_changed':0,'archive_bytes':archive.stat().st_size,'archive_sha256':sha(archive.read_bytes()),'remote_archive':remote,'new_source':'/opt/oroconnect-unified-acceptance-source-'+pin,'new_evidence':'/root/oroconnect-unified-acceptance-20261207-r4','new_unit':'oroconnect-unified-native-r4.service'}
    (OUT/'INVENTORY.json').write_text(json.dumps(inventory,indent=2)+'\n')
    old=json.loads((BASE/'INVENTORY.json').read_text())
    stage=(BASE/'00-STAGE.READABLE.COMMAND.txt').read_text()
    stage=change(stage,"OLD_PIN='"+old['base_source_pin']+"'","OLD_PIN='"+BASE_PIN+"'")
    stage=change(stage,"NEW_PIN='"+BASE_PIN+"'","NEW_PIN='"+pin+"'")
    stage=change(stage,"ARCHIVE_PIN='"+old['archive_sha256']+"'","ARCHIVE_PIN='"+inventory['archive_sha256']+"'")
    stage=change(stage,'ARCHIVE_BYTES='+str(old['archive_bytes']),'ARCHIVE_BYTES='+str(inventory['archive_bytes']))
    stage=stage.replace(old['remote_archive'],remote).replace('oroconnect-unified-native-runtime-fix-stage-','oroconnect-unified-native-php-runtime-fix-stage-').replace('20261207-r3.json','20261207-r4.json')
    expected=set(patches)|{'LINUX-SHA256SUMS.txt'}
    stage=change(stage,"expected={'tools/linux-native/'+name+'.py'for name in ('common','owner','guard')}|{'tools/native_linux_plan.py','LINUX-SHA256SUMS.txt'}",'expected='+repr(expected))
    stage=change(stage,"updated=parse(new_manifest);assert set(updated)==set(original),'SOURCE_SCOPE_CHANGED_STOP'", "updated=parse(new_manifest);assert set(updated)==set(original)|{'tools/php_runtime_requirements.py'},'SOURCE_SCOPE_CHANGED_STOP'")
    stage=change(stage,"updated[name]!=original[name]","updated[name]!=original.get(name)")
    stage=change(stage,"'source_entries':1180,'harness_changes':4","'source_entries':1181,'harness_changes':7")
    stage=stage.replace('ORO_NATIVE_R3_STAGE','ORO_NATIVE_R4_STAGE').replace('LINUX_NATIVE_R3_','LINUX_NATIVE_R4_')
    (OUT/'00-STAGE.READABLE.COMMAND.txt').write_text(stage,encoding='utf-8',newline='\n')
    uploader=(BASE/'owner_upload.py').read_text().replace('RUNTIME-CUSTODY-FIX.tar','PHP-RUNTIME-CORRECTION.tar').replace(old['remote_archive'],remote).replace('EXCLUSIVE_NATIVE_R3_RUNTIME_FIX_UPLOAD_VERIFIED_NOT_EXECUTED','EXCLUSIVE_NATIVE_R4_PHP_RUNTIME_UPLOAD_VERIFIED_NOT_EXECUTED')
    (OUT/'owner_upload.py').write_text(uploader,encoding='utf-8',newline='\n')
    for number,mode,label in [('01','--check-only','PREFLIGHT'),('02','--execute','CAMPAIGN'),('03','--readback','READBACK'),('04','--cleanup','COMPENSATION')]:
        cmd='( /usr/bin/python3 -I -S -B '+inventory['new_source']+'/tools/linux-native/owner.py '+mode+' --source-pin '+pin+'; oro_native_exit=$?; printf "LINUX_NATIVE_R4_'+label+'_EXIT_CODE=%s\\n" "$oro_native_exit"; exit "$oro_native_exit" )\n'
        (OUT/(number+'-'+label+'.COMMAND.txt')).write_text(cmd,encoding='utf-8',newline='\n')
    (OUT/'OWNER-REPORTED-PHP-CAPABILITIES.json').write_text(json.dumps({'source':'OWNER_REPORTED_EXISTING_READONLY_PROBE','status':'PHP_RUNTIME_CAPABILITIES_PASS_NO_DATABASE_NO_ATTEMPT','exit_code':0,'functions_checked':238,'classes_checked':15,'extensions_checked':15,'missing_required':[],'pdo_mysql_driver':True,'aes_256_gcm':True,'gd_png_jpeg_freetype':True,'configuration_files_changed':0,'services_started':False,'database_connections':0,'network_requests':0,'attempt_consumed':False},indent=2)+'\n')
    print(json.dumps(inventory))

if __name__=='__main__':main()
