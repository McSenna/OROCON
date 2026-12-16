"""One guarded graceful closure of the NEW failed DB-only unit fixture."""
import hashlib,json,subprocess,time
from pathlib import Path
from WindowsOwnedProcess import identity
ROOT=Path(__file__).resolve().parents[1];FIXTURE=ROOT/'.test-infrastructure/kyc-http-23a9569b9d2e0e7f';REPORT=ROOT/'reports/module01b-build-recovery'
def main():
    receipt=FIXTURE/'SUPPLEMENTAL-CLOSURE.json'
    if receipt.exists():raise RuntimeError('CLOSURE_ALREADY_RECORDED_NO_RETRY')
    pid=int((FIXTURE/'server.pid').read_text().strip());expected=FIXTURE/'my.ini';c=json.loads((FIXTURE/'connection.json').read_text());p=identity(pid)
    if not p or pid==9292 or Path(p['ExecutablePath']).resolve()!=Path('C:/xampp/mysql/bin/mysqld.exe').resolve() or p['CommandLine'].count('--defaults-file=')!=1 or '--defaults-file='+expected.as_posix() not in p['CommandLine']:raise RuntimeError('PRIVATE_PROCESS_IDENTITY_REFUSED')
    if c['port']!=33957 or c['host']!='127.0.0.1' or c['datadir']!=(FIXTURE/'data').as_posix()+'/':raise RuntimeError('PRIVATE_DATABASE_SCOPE_REFUSED')
    ini=expected.read_text();assert 'bind-address=127.0.0.1' in ini and 'port=33957' in ini and 'datadir='+(FIXTURE/'data').as_posix() in ini
    created=(p['CreationTicks']-621355968000000000)/10000000
    if not (FIXTURE/'ATTEMPT.json').stat().st_mtime-2<=created<=(FIXTURE/'server.pid').stat().st_mtime+2:raise RuntimeError('PRIVATE_GENERATION_RANGE_REFUSED')
    if identity(pid)!=p:raise RuntimeError('PRIVATE_GENERATION_CHANGED')
    with receipt.open('x') as f:json.dump({'process_id':pid,'creation_ticks':p['CreationTicks'],'config_sha256':hashlib.sha256(expected.read_bytes()).hexdigest(),'status':'IDENTITY_VERIFIED_SHUTDOWN_RESERVED'},f)
    stop=subprocess.run(['C:/xampp/mysql/bin/mysqladmin.exe','--defaults-file='+str(FIXTURE/'shutdown.ini'),'shutdown'],capture_output=True,timeout=30,creationflags=subprocess.CREATE_NO_WINDOW)
    for _ in range(100):
        after=identity(pid)
        if after is None:break
        if after!=p:raise RuntimeError('PID_GENERATION_CHANGED_AFTER_SHUTDOWN')
        time.sleep(.1)
    result={'graceful_mysqladmin_exit':stop.returncode,'owned_process_absent':identity(pid) is None,'force_kill':False,'old_lab_restarted':False,'prior_receipts_rewritten':False}
    (REPORT/'FAILED-FIXTURE-CLOSURE.json').write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result));assert stop.returncode==0 and result['owned_process_absent']
if __name__=='__main__':main()
