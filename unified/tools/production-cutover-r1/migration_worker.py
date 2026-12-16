"""Apply only the passed 34-statement migration under the closed write window."""
from pathlib import Path
import hashlib,json,os,re,stat,sys
ROOT=Path('/root/oroconnect-backups/official-cutover-20261209-r1')
R5=Path('/root/oroconnect-backups/official-upgrade-20261208-r5/worker.py')
R3=Path('/root/oroconnect-backups/official-migration-rehearsal-20261208-r3/worker.py')
def pinned(path,pin):
    s=path.lstat();raw=path.read_bytes()
    if path.resolve()!=path or not stat.S_ISREG(s.st_mode)or s.st_uid!=0 or s.st_nlink!=1 or stat.S_IMODE(s.st_mode)!=0o400 or hashlib.sha256(raw).hexdigest()!=pin:raise RuntimeError('PASSED_NATIVE_SOURCE_PIN_REQUIRED')
    return raw.decode()
def main():
    if sys.argv[1:]or sys.platform!='linux' or os.geteuid()!=0 or not(sys.flags.isolated and sys.flags.no_site and sys.flags.dont_write_bytecode):raise RuntimeError('ISOLATED_ROOT_MIGRATOR_REQUIRED')
    text=pinned(R5,'e91d0ade4df16ff632c5556fe7b8f272316854f40d75f2b8760c55249399ac36')
    assert text.count('oroconnect-official-recovery-')==2 and text.count('-20261208-r5.service')==2
    text=text.replace('oroconnect-official-recovery-','oroconnect-official-final-recovery-').replace('-20261208-r5.service','-20261209-r1.service')
    lib={'__name__':'pinned_r5_resources','__file__':str(ROOT/'migration_worker.py')};exec(compile(text,'PINNED_R5_RESOURCE_LIBRARY','exec'),lib);lib['ROOT']=ROOT
    lib['custody'](ROOT,True,True);lib['network_admission']();lib['services']()
    proof=json.loads(lib['custody'](ROOT/'WRITE-WINDOW.json',private=True).read_bytes())
    if proof.get('status')!='WRITE_WINDOW_CLOSED_AND_DRAINED':raise lib['Stop']('CLOSED_WRITE_WINDOW_REQUIRED')
    gate=Path('/var/lib/oroconnect-release-window-20261209-r1');lib['custody'](gate/'active')
    if os.path.lexists(gate/'loopback-tests'):raise lib['Stop']('NO_HTTP_TEST_WRITES_DURING_MIGRATION')
    final=Path('/root/oroconnect-backups/official-final-backup-20261209-r1')
    result=json.loads(lib['custody'](final/'BACKUP-RESULT.json',private=True).read_bytes())
    closure=json.loads(lib['custody'](final/'BACKUP-CLOSURE.json',private=True).read_bytes())
    if result.get('status')!='PASS' or result.get('details',{}).get('live_writes_paused')is not True or result['details'].get('private_uploads_included')is not True or closure.get('status')!='PASS' or closure.get('unit_closed')is not True:raise lib['Stop']('FINAL_ENCRYPTED_BACKUP_AND_CLOSURE_REQUIRED')
    for name,v in result['details']['artifacts'].items():
        p=lib['custody'](final/name,private=True)
        if p.stat().st_size!=v['bytes']or lib['sha'](p)!=v['sha256']:raise lib['Stop']('FINAL_BACKUP_ARTIFACT_CHANGED')
    if lib['schema']()!=result['details']['schema_sha256']:raise lib['Stop']('SCHEMA_CHANGED_SINCE_FINAL_BACKUP')
    migration={'__name__':'pinned_passed_migration','__file__':str(R3)}
    exec(compile(pinned(R3,'7197d0be418e342eaea448c98687da7baba6158e9c2942358954bfcb95691746'),'PINNED_PASSED_R3_MIGRATION','exec'),migration)
    attempts=0;client=lib['client']
    def production_client(socket=None):
        nonlocal attempts
        if socket is not None:raise lib['Stop']('PRODUCTION_LOCAL_SOCKET_ONLY')
        attempts+=1;return client()
    lib['client']=production_client
    status='FAIL_PRESERVE_NO_RETRY';reason=None;details={};monitor=None
    lib['saved']('MIGRATION-ATTEMPT.json',{'operation':'APPROVED_PRODUCTION_ADDITIVE_MIGRATION','database':'oro_live_v2','invocation_id':os.environ.get('INVOCATION_ID'),'automatic_retry':False})
    try:
        with lib['Monitor']('migration')as monitor:
            details=migration['migrate'](lib,None)
            details.pop('production_database_connections',None);details.pop('production_migration_executed',None)
            details.update(operation='PRODUCTION_ADDITIVE_MIGRATION',production_migration_executed=True,production_database_connection_attempts=attempts)
            if monitor.reason:raise lib['Stop'](monitor.reason)
        lib['services']();status='PASS'
    except Exception as e:reason=str(e)if isinstance(e,lib['Stop'])and re.fullmatch('[A-Z0-9_]{1,180}',str(e))else type(e).__name__
    report={'status':status,'database':'oro_live_v2','safe_reason':reason,'details':details,'production_migration_attempted':True,'automatic_retry':False,'resident_rows_printed':False}
    lib['saved']('MIGRATION-RESULT.json',report);print(json.dumps(report),flush=True);return 0 if status=='PASS'else 1
if __name__=='__main__':
    try:raise SystemExit(main())
    except Exception as e:
        print(json.dumps({'status':'PRODUCTION_MIGRATION_STOP_PRESERVE','code':str(e)if re.fullmatch('[A-Z0-9_]{1,180}',str(e))else type(e).__name__,'automatic_retry':False}));raise SystemExit(1)
