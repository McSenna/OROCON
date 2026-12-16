"""Required final encrypted snapshot; reuses verified R5, never repeats restore."""
from pathlib import Path
import hashlib,json,os,stat,sys
ROOT=Path('/root/oroconnect-backups/official-final-backup-20261209-r1')
CONTROL=Path('/root/oroconnect-backups/official-cutover-20261209-r1')
OLD=Path('/root/oroconnect-backups/official-upgrade-20261208-r5/worker.py')
PIN='e91d0ade4df16ff632c5556fe7b8f272316854f40d75f2b8760c55249399ac36'
def load():
    s=OLD.lstat();raw=OLD.read_bytes()
    if OLD.resolve()!=OLD or s.st_uid!=0 or not stat.S_ISREG(s.st_mode)or s.st_nlink!=1 or stat.S_IMODE(s.st_mode)!=0o400 or hashlib.sha256(raw).hexdigest()!=PIN:raise RuntimeError('VERIFIED_R5_LIBRARY_REQUIRED')
    text=raw.decode();assert text.count('oroconnect-official-recovery-')==2 and text.count('-20261208-r5.service')==2
    text=text.replace('oroconnect-official-recovery-','oroconnect-official-final-recovery-').replace('-20261208-r5.service','-20261209-r1.service')
    text=text.replace('CLOSED_PRODUCTION_UNCHANGED_NOT_DEPLOYED','FINAL_WRITE_WINDOW_CLOSED_RELEASE_NOT_SWITCHED')
    ns={'__name__':'pinned_successful_r5_library','__file__':str(ROOT/'worker.py')};exec(compile(text,'PINNED_SUCCESSFUL_R5_LIBRARY','exec'),ns)
    ns['ROOT']=ROOT
    # Include all existing private uploads and original in-tree keys/journals.
    ns['ARCHIVE_PATHS']=ns['ARCHIVE_PATHS']+('var/lib/oroconnect',)
    original=ns['backup']
    def backup(password):
        proof=CONTROL/'WRITE-WINDOW.json';ns['custody'](proof,private=True);v=json.loads(proof.read_bytes())
        if v.get('status')!='WRITE_WINDOW_CLOSED_AND_DRAINED' or v.get('database')!='oro_live_v2':raise ns['Stop']('CLOSED_WRITE_WINDOW_RECEIPT_REQUIRED')
        gate=Path('/var/lib/oroconnect-release-window-20261209-r1')
        ns['custody'](gate/'active')
        if os.path.lexists(gate/'loopback-tests'):raise ns['Stop']('PRIVATE_TEST_WRITES_NOT_YET_ALLOWED')
        if ns['schema']()!='45f7c1c2e8693bff5607a797f477b4feca5e4f538bd91d3b690acb6c7a888a58':raise ns['Stop']('EXACT_REHEARSED_BASELINE_SCHEMA_REQUIRED')
        result=original(password)
        result.update(live_writes_paused=True,write_window_receipt_sha256=hashlib.sha256(proof.read_bytes()).hexdigest(),
            private_uploads_included=True,cross_database_file_snapshot_atomicity='APPLICATION_WRITERS_CLOSED_AND_DRAINED; NO_ADMINISTRATOR_WRITES_PERMITTED_DURING_WINDOW')
        return result
    ns['backup']=backup
    return ns
def main():
    if sys.argv[1:]not in (['--check-only'],['--launch-backup'],['backup']):raise RuntimeError('FINAL_BACKUP_ONLY_NO_RESTORE_OR_DEPLOY')
    return load()['main']()
if __name__=='__main__':
    try:raise SystemExit(main())
    except Exception as e:
        import re
        print(json.dumps({'status':'FINAL_BACKUP_STOP_PRESERVE_NO_RETRY','code':str(e)if re.fullmatch('[A-Z0-9_]{1,160}',str(e))else type(e).__name__}));raise SystemExit(1)
