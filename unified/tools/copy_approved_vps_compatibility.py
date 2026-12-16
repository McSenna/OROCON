"""Copy the approved read-only Bash block, never execute it or contact the VPS."""
from pathlib import Path,PurePosixPath
import hashlib,json,os,re,subprocess,sys

ROOT=Path(__file__).resolve().parents[1]
REVIEW='docs/verification/vps-native-acceptance-review-20261207-r1/'
MANIFEST_PIN='65d9946198713c2246ab2562ef1e2ed8ee5ce74e68e5112506408f2ad73ede0d'
COMMAND_NAME=REVIEW+'01-COMPATIBILITY-READONLY.COMMAND.txt'
COMMAND_PIN='6b8e9a31388a86e6f2be037261d75cde7441907f59a373f30ea74fbad1fdf3a0'

def sha(data):return hashlib.sha256(data).hexdigest()

def reviewed_bytes(name):
    rel=PurePosixPath(name);p=ROOT/name
    if rel.is_absolute()or '..'in rel.parts or rel.as_posix()!=name or '\\'in name or ':'in name:
        raise RuntimeError('REVIEW_PATH_STOP')
    if p.is_symlink()or not p.resolve().is_relative_to(ROOT)or not p.is_file()or p.stat().st_size>16777216:
        raise RuntimeError('REVIEW_CUSTODY_STOP')
    return p.read_bytes()

def verified_command():
    manifest=reviewed_bytes(REVIEW+'SHA256SUMS.txt')
    if sha(manifest)!=MANIFEST_PIN:raise RuntimeError('APPROVED_MANIFEST_MISMATCH')
    lines=manifest.decode('utf-8','strict').splitlines()
    if len(lines)!=11:raise RuntimeError('APPROVED_MEMBER_COUNT_MISMATCH')
    seen=set();command=None
    for line in lines:
        if not re.fullmatch('[a-f0-9]{64}  .+',line):raise RuntimeError('REVIEW_FORMAT_STOP')
        pin,name=line.split('  ',1)
        if name in seen:raise RuntimeError('REVIEW_DUPLICATE_STOP')
        seen.add(name);data=reviewed_bytes(name)
        if sha(data)!=pin:raise RuntimeError('REVIEW_MEMBER_MISMATCH')
        if name==COMMAND_NAME:
            if pin!=COMMAND_PIN:raise RuntimeError('REVIEW_COMMAND_PIN_STOP')
            command=data.decode('utf-8','strict')
    if command is None:raise RuntimeError('REVIEW_COMMAND_MISSING')
    return command

def main():
    if sys.argv[1:]not in (['--check-only'],['--copy']):raise RuntimeError('EXPLICIT_COPY_MODE_REQUIRED')
    command=verified_command()
    if sys.argv[1]=='--check-only':
        print('VPS_NATIVE_COMPATIBILITY_11_HASHES_VERIFIED_NO_COPY_NO_EXECUTION');return 0
    if os.name!='nt':raise RuntimeError('WINDOWS_CLIPBOARD_REQUIRED')
    # Public Bash text is DATA on stdin, never interpolated into PowerShell code.
    # Normal cmdlets only: no script-file execution or ExecutionPolicy changes.
    ps="$ErrorActionPreference='Stop'; $text=[Console]::In.ReadToEnd(); Set-Clipboard -Value $text; $saved=Get-Clipboard -Raw; if ($saved.Replace(\"`r`n\",\"`n\") -cne $text.Replace(\"`r`n\",\"`n\")) { throw 'CLIPBOARD_READBACK_MISMATCH' }"
    p=subprocess.run(['powershell.exe','-NoProfile','-NonInteractive','-Command',ps],
        input=command,text=True,encoding='utf-8',capture_output=True,timeout=15)
    if p.returncode:raise RuntimeError('CLIPBOARD_COPY_UNCONFIRMED')
    print('VPS_NATIVE_COMPATIBILITY_COMMAND_COPIED_NOT_EXECUTED');return 0

if __name__=='__main__':
    try:code=main()
    except Exception as e:
        print(json.dumps({'status':'VPS_NATIVE_COPY_STOP_NO_EXECUTION','safe_error':str(e)if type(e)is RuntimeError else type(e).__name__}));code=1
    raise SystemExit(code)
