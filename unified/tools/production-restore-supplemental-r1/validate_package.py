"""Offline syntax/integrity/reproducibility checks; never stages on Linux."""
from pathlib import Path
import ast, hashlib, json, shlex, subprocess, sys, tempfile

root=Path(__file__).resolve().parent
bash='C:/Program Files/Git/bin/bash.exe'
commands=sorted(root.glob('*.COMMAND.txt'))
for p in root.glob('*.py'):ast.parse(p.read_text(encoding='utf-8'),filename=p.name)
for p in commands:
    result=subprocess.run([bash,'-n'],input=p.read_text(encoding='utf-8'),text=True,capture_output=True,timeout=10)
    if result.returncode:raise RuntimeError('BASH_SYNTAX_FAILED_'+p.name)
stage=(root/'00-STAGE.READABLE.COMMAND.txt').read_text(encoding='utf-8')
body=stage.split('/usr/bin/python3 -I -S -B -c ',1)[1].split("\nprintf '%s\\n' 'SUPPLEMENTAL_RESTORE_STAGE_EXIT_CODE=0'",1)[0]
arguments=shlex.split(body)
assert len(arguments)==1
ast.parse(arguments[0])
readback=(root/'03-READBACK.COMMAND.txt').read_text(encoding='utf-8')
ast.parse(readback.split("<<'OROCONNECT_RECOVERY_READBACK'\n",1)[1].split('\nOROCONNECT_RECOVERY_READBACK\n',1)[0])
# Execute ONLY the harmless hash prefix, before the Linux staging interpreter.
separator="printf '%s\\n' \"$oro_recovery_source\" | /usr/bin/timeout"
prefix=stage.split(separator,1)[0]+')\n'
assert separator not in prefix
result=subprocess.run([bash,'-s'],input=prefix,text=True,capture_output=True,timeout=10)
assert result.returncode==0 and result.stdout.strip()=='OFFICIAL_RECOVERY_SOURCE_SHA256_VERIFIED_BEFORE_STAGING'
with tempfile.TemporaryDirectory() as directory:
    temp=Path(directory)
    for name in ('worker.py','prepare_commands.py'):(temp/name).write_bytes((root/name).read_bytes())
    result=subprocess.run([sys.executable,'-I','-S','-B',str(temp/'prepare_commands.py')],capture_output=True,text=True,timeout=10)
    assert result.returncode==0
    for name in [p.name for p in commands]+['SOURCE.json']:
        assert (temp/name).read_bytes()==(root/name).read_bytes(),name
print(json.dumps({'status':'SUPPLEMENTAL_RESTORE_OFFLINE_PACKAGE_PASS','bash_syntax_checks':len(commands),
    'embedded_python_checks':2,'source_hash_prefix_execution_only':True,'command_generation_reproducible':True,
    'worker_sha256':hashlib.sha256((root/'worker.py').read_bytes()).hexdigest(),
    'vps_requests':0,'database_connections':0,'credentials_read':False}))
