"""Finalize the prepared local review; does not authorize or execute remote work."""
from pathlib import Path
import ast,hashlib,json,subprocess,sys

ROOT=Path(__file__).resolve().parents[2]
OUT=ROOT/'docs/verification/linux-native-php-runtime-fix-20261207-r4'
def main():
    if(OUT/'APPROVAL-SHA256SUMS.txt').exists():raise RuntimeError('SEALED_REVIEW_EXISTS_NO_OVERWRITE')
    copies={
        'test_php_campaign.py.txt':ROOT/'tools/linux-native/test_php_campaign.py',
        'test_listener_check.py.txt':ROOT/'tools/linux-native/test_listener_check.py',
        'listener_check.py.txt':ROOT/'tools/linux-native/listener_check.py',
        'test_php_runtime_requirements.py.txt':ROOT/'tools/test_php_runtime_requirements.py',
        'test_vps_native_preflight.py.txt':ROOT/'tools/test_vps_native_preflight.py',
        'test_native_linux_plan.py.txt':ROOT/'tools/test_native_linux_plan.py',
        'prepare_php_campaign.py.txt':ROOT/'tools/linux-native/prepare_php_campaign.py',
        'seal_php_campaign.py.txt':Path(__file__),
        'PHP-RUNTIME-SOURCE-AUDIT.json':ROOT/'docs/PHP-RUNTIME-SOURCE-AUDIT.json',
        'PRIOR-LOCAL-RESULTS.json':ROOT/'docs/verification/php-runtime-dependencies-20261207-r1/OFFLINE-RESULTS.json'
    }
    for name,path in copies.items():
        with(OUT/name).open('xb')as f:f.write(path.read_bytes())
    syntax=[]
    for path in sorted(OUT.glob('*.COMMAND.txt')):
        result=subprocess.run(['C:/Program Files/Git/bin/bash.exe','-n',str(path)],capture_output=True,text=True,timeout=15)
        syntax.append({'file':path.name,'exit_code':result.returncode})
        if result.returncode:raise RuntimeError('BASH_SYNTAX_STOP')
    (OUT/'BASH-SYNTAX.json').write_text(json.dumps(syntax,indent=2)+'\n')
    stage=(OUT/'00-STAGE.READABLE.COMMAND.txt').read_text().split("<<'ORO_NATIVE_R4_STAGE'\n",1)[1].split('\nORO_NATIVE_R4_STAGE',1)[0]
    ast.parse(stage)
    result=subprocess.run([sys.executable,'-I','-S','-B','-c',stage],capture_output=True,text=True,timeout=10)
    if result.returncode!=1 or 'AUTHORIZED_ROOT_HOST_REQUIRED'not in result.stderr:raise RuntimeError('STAGING_NEGATIVE_ADMISSION_STOP')
    (OUT/'STAGE-NEGATIVE-ADMISSION.json').write_text(json.dumps({'exit_code':result.returncode,'safe_reason':'AUTHORIZED_ROOT_HOST_REQUIRED','files_written':0,'vps_requests':0,'services_started':False},indent=2)+'\n')
    approvals={
        'docs/verification/linux-native-runtime-custody-fix-20261207-r3/APPROVAL-SHA256SUMS.txt':'40c03a8f4693908bdf01a19626bd2cb6ca16f5d7b852c5251727fdc5d1ed2a04'
    }
    preserved=0
    for name,pin in approvals.items():
        path=ROOT/name
        if hashlib.sha256(path.read_bytes()).hexdigest()!=pin:raise RuntimeError('PRIOR_APPROVAL_CHANGED')
        for row in path.read_text().splitlines():
            expected,relative=row.split('  ',1)
            if hashlib.sha256((path.parent/relative).read_bytes()).hexdigest()!=expected:raise RuntimeError('PRIOR_MEMBER_CHANGED')
            preserved+=1
    (OUT/'PRESERVATION.json').write_text(json.dumps({'prior_manifest_members_unchanged':preserved,'prior_approval':next(iter(approvals.values())),'old_campaign_reused':False,'vps_requests':0},indent=2)+'\n')
    files=sorted(p for p in OUT.rglob('*')if p.is_file())
    data=''.join(hashlib.sha256(p.read_bytes()).hexdigest()+'  '+p.relative_to(OUT).as_posix()+'\n'for p in files).encode()
    with(OUT/'APPROVAL-SHA256SUMS.txt').open('xb')as f:f.write(data)
    pin=hashlib.sha256(data).hexdigest()
    print(json.dumps({'manifest_sha256':pin,'manifest_entries':len(files),'archive_bytes':(OUT/'PHP-RUNTIME-CORRECTION.tar').stat().st_size,'prior_members_preserved':preserved,'uploaded':False,'services_started':False}))

if __name__=='__main__':main()
