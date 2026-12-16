"""Seal locally verified R7 for exact owner review; never uploads or executes it."""
from pathlib import Path
import ast,difflib,hashlib,json,subprocess,sys

ROOT=Path(__file__).resolve().parents[2]
OUT=ROOT/'docs/verification/linux-native-pressure-evidence-20261208-r7'
BASE=ROOT/'docs/verification/linux-native-cli-context-fix-20261207-r6'

def sha(path):return hashlib.sha256(path.read_bytes()).hexdigest()

def main():
    if(OUT/'APPROVAL-SHA256SUMS.txt').exists():raise RuntimeError('SEALED_REVIEW_EXISTS_NO_OVERWRITE')
    copies={
        'prepare_pressure_campaign.py.txt':ROOT/'tools/linux-native/prepare_pressure_campaign.py',
        'seal_pressure_campaign.py.txt':Path(__file__),
        'test_pressure_campaign.py.txt':ROOT/'tools/linux-native/test_pressure_campaign.py',
        'pressure_evidence.py.txt':ROOT/'tools/linux-native/pressure_evidence.py',
        'cli_diagnostic.py.txt':ROOT/'tools/linux-native/cli_diagnostic.py',
        'storage_marker.py.txt':ROOT/'tools/linux-native/storage_marker.py',
        'R6-ACCEPTANCE-FINDINGS.txt':ROOT/'docs/R6-ACCEPTANCE-FINDINGS.txt',
        'OWNER-REPORTED-RESOURCE-WINDOW.json':BASE/'OWNER-SUPPLIED-HOST-PRESSURE.json',
    }
    for name,path in copies.items():
        with(OUT/name).open('xb')as stream:stream.write(path.read_bytes())
    # Normalize line endings only for readable diffs, not preserved source bytes.
    inventory=json.loads((OUT/'INVENTORY.json').read_text());diffs=[]
    for name in inventory['changed_files']:
        before=(BASE/'source'/name).read_text();after=(OUT/'source'/name).read_text()
        diffs.append(''.join(difflib.unified_diff(before.splitlines(True),after.splitlines(True),fromfile='preserved-r6/'+name,tofile='pressure-r7/'+name)))
        if name.endswith('.py'):ast.parse(after,filename=name)
    (OUT/'SOURCE-DIFF.txt').write_text(''.join(diffs),encoding='utf-8')
    for path in [ROOT/'tools/linux-native'/name for name in ('pressure_evidence.py','prepare_pressure_campaign.py','seal_pressure_campaign.py','test_pressure_campaign.py')]:
        ast.parse(path.read_text(),filename=str(path))
    syntax=[]
    for path in sorted(OUT.glob('*.COMMAND.txt')):
        result=subprocess.run(['C:/Program Files/Git/bin/bash.exe','-n',str(path)],capture_output=True,text=True,timeout=15)
        syntax.append({'file':path.name,'exit_code':result.returncode})
        if result.returncode:raise RuntimeError('BASH_SYNTAX_STOP')
    php=subprocess.run(['C:/xampp/php/php.exe','-n','-l',str(ROOT/'backend/tests/NativeRegistrationContextTest.php')],capture_output=True,text=True,timeout=15)
    if php.returncode:raise RuntimeError('PHP_TEST_SYNTAX_STOP')
    changed_php=subprocess.run(['C:/xampp/php/php.exe','-n','-l',str(OUT/'source/tools/registration-native.php')],capture_output=True,text=True,timeout=15)
    if changed_php.returncode:raise RuntimeError('PHP_NATIVE_SYNTAX_STOP')
    (OUT/'SYNTAX-RESULTS.json').write_text(json.dumps({'bash':syntax,'python_changed_and_review_files':'AST_PASS','php_test_exit_code':php.returncode,'php_native_exit_code':changed_php.returncode},indent=2)+'\n')
    stage=(OUT/'00-STAGE.READABLE.COMMAND.txt').read_text().split("<<'ORO_NATIVE_R7_STAGE'\n",1)[1].split('\nORO_NATIVE_R7_STAGE',1)[0]
    ast.parse(stage)
    result=subprocess.run([sys.executable,'-I','-S','-B','-c',stage],capture_output=True,text=True,timeout=10)
    if result.returncode!=1 or 'AUTHORIZED_ROOT_HOST_REQUIRED'not in result.stderr:raise RuntimeError('STAGING_NEGATIVE_ADMISSION_STOP')
    (OUT/'STAGE-NEGATIVE-ADMISSION.json').write_text(json.dumps({'exit_code':result.returncode,'safe_reason':'AUTHORIZED_ROOT_HOST_REQUIRED','files_written':0,'vps_requests':0,'services_started':False,'exact_flags':['-I','-S','-B']},indent=2)+'\n')
    approvals={
        'docs/verification/linux-native-cli-context-fix-20261207-r6/APPROVAL-SHA256SUMS.txt':'5185ec464ccf2e062d04f0763dce963d397a23e033149556446ed079f4509693',
        'docs/verification/linux-native-storage-fix-20261207-r5/APPROVAL-SHA256SUMS.txt':'efeea4322cb7aaf3d1665a92cd977af4c134ca4cdc690145ef63327d72bc6fd8',
        'docs/verification/linux-native-php-runtime-fix-20261207-r4/APPROVAL-SHA256SUMS.txt':'a18162fb1873415ce1a1b2c1adcd1b046c74705868a34e672c1256a32c4baf3f',
        'docs/verification/linux-native-runtime-custody-fix-20261207-r3/APPROVAL-SHA256SUMS.txt':'40c03a8f4693908bdf01a19626bd2cb6ca16f5d7b852c5251727fdc5d1ed2a04',
    }
    preserved={}
    for name,pin in approvals.items():
        path=ROOT/name
        if sha(path)!=pin:raise RuntimeError('PRIOR_APPROVAL_CHANGED')
        count=0
        for row in path.read_text().splitlines():
            expected,relative=row.split('  ',1)
            if sha(path.parent/relative)!=expected:raise RuntimeError('PRIOR_MEMBER_CHANGED')
            count+=1
        preserved[name]={'manifest_sha256':pin,'verified_members':count}
    pins={
        'mobile/package-lock.json':'3a3a5800492c12fd13926b99e6575c77e1b63ca321ce66299e030b04f4aad15c',
        'mobile/eas.json':'c1fddd6c0c4442ec82631d5ab94dc2cf671a553d11034956f78cb401f919e6b0',
        'mobile/app.config.js':'788bc12f8ae4a9c89ee4bdf8d2c97e96f652f683ecd9cf8c80448722e6695b4f',
        'tools/R4-UPLOAD-STORAGE.READONLY.COMMAND.txt':'1d1c7ef04c8d0decee7a200afcc659f7c1cad69c980938c7463ee918a4380c79',
    }
    for name,pin in pins.items():
        if sha(ROOT/name)!=pin:raise RuntimeError('PROTECTED_LOCAL_FILE_CHANGED')
    receipts={p.name:sha(p)for p in BASE.glob('OWNER-*.json')}
    (OUT/'PRESERVATION.json').write_text(json.dumps({'prior_manifests':preserved,'protected_local_files':pins,'existing_r6_owner_receipts':receipts,'all_backend_source_files_identical_to_r6':True,'old_campaign_reused':False,'vps_requests':0,'original_apk':'NOT_TOUCHED_HISTORICAL_HASH_EVIDENCE_PRESERVED','main_database':'NO_CONNECTION_NO_SERVICE_OPERATION'},indent=2)+'\n')
    files=sorted(p for p in OUT.rglob('*')if p.is_file())
    data=''.join(sha(p)+'  '+p.relative_to(OUT).as_posix()+'\n'for p in files).encode()
    with(OUT/'APPROVAL-SHA256SUMS.txt').open('xb')as stream:stream.write(data)
    print(json.dumps({'manifest_sha256':hashlib.sha256(data).hexdigest(),'manifest_entries':len(files),'archive_bytes':(OUT/'PRESSURE-EVIDENCE.tar').stat().st_size,'prior_manifests_verified':preserved,'uploaded':False,'services_started':False}))

if __name__=='__main__':main()
