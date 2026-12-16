"""Guarded graceful closure of the local late-starting unit fixture only."""
import hashlib,json,socket,subprocess,time
from pathlib import Path
from WindowsOwnedProcess import identity
ROOT=Path(__file__).resolve().parents[1]
FIXTURE=ROOT/'.test-infrastructure/kyc-http-e205090d5bbfac44'
def main():
    receipt=FIXTURE/'GRACEFUL-CLOSURE.json'
    if receipt.exists():raise RuntimeError('NO_RETRY')
    pid=int((FIXTURE/'server.pid').read_text().strip());config=FIXTURE/'my.ini';p=identity(pid)
    if not p or pid==9292 or Path(p['ExecutablePath']).resolve()!=Path('C:/xampp/mysql/bin/mysqld.exe').resolve() or p['CommandLine'].count('--defaults-file=')!=1 or '--defaults-file='+config.as_posix() not in p['CommandLine']:raise RuntimeError('IDENTITY_REFUSED')
    c=json.loads((FIXTURE/'connection.json').read_text());ini=config.read_text()
    if c['host']!='127.0.0.1' or c['port']!=33957 or c['datadir']!=(FIXTURE/'data').as_posix()+'/':raise RuntimeError('SCOPE_REFUSED')
    for value in ['bind-address=127.0.0.1','port=33957','datadir='+(FIXTURE/'data').as_posix()]:
        if value not in ini:raise RuntimeError('CONFIG_REFUSED')
    created=(p['CreationTicks']-621355968000000000)/10000000
    if not (FIXTURE/'ATTEMPT.json').stat().st_mtime-2<=created<=(FIXTURE/'server.pid').stat().st_mtime+2:raise RuntimeError('GENERATION_REFUSED')
    if identity(pid)!=p:raise RuntimeError('GENERATION_CHANGED')
    with receipt.open('x') as f:json.dump({'status':'IDENTITY_VERIFIED_SHUTDOWN_RESERVED','pid':pid,'creation_ticks':p['CreationTicks'],'config_sha256':hashlib.sha256(config.read_bytes()).hexdigest()},f)
    stop=subprocess.run(['C:/xampp/mysql/bin/mysqladmin.exe','--defaults-file='+str(FIXTURE/'shutdown.ini'),'shutdown'],capture_output=True,timeout=30,creationflags=subprocess.CREATE_NO_WINDOW)
    deadline=time.monotonic()+20
    while identity(pid) is not None and time.monotonic()<deadline:time.sleep(.2)
    result={'mysqladmin_exit_code':stop.returncode,'owned_process_absent':identity(pid) is None,'force_kill':False,'main_database_stopped':False}
    (FIXTURE/'GRACEFUL-CLOSURE-RESULT.json').write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result))
    assert stop.returncode==0 and result['owned_process_absent']
if __name__=='__main__':main()
