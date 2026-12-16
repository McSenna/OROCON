"""Offline supplemental restore guards. Fictional files only; no DB or VPS."""
from pathlib import Path
from contextlib import contextmanager,ExitStack
from types import SimpleNamespace
import ast,hashlib,importlib.util,json,stat,sys,tempfile,unittest
from unittest.mock import patch

HERE=Path(__file__).resolve().parent
ORIGINAL=HERE.with_name('production-recovery-r3')
spec=importlib.util.spec_from_file_location('supplemental_restore',HERE/'worker.py')
w=importlib.util.module_from_spec(spec);spec.loader.exec_module(w)

@contextmanager
def fixture():
    with tempfile.TemporaryDirectory() as directory,ExitStack() as stack:
        root=Path(directory);(root/'restore-runtime').mkdir()
        (root/'worker.py').write_bytes((ORIGINAL/'worker.py').read_bytes())
        pins={}
        for name in ('database.sql.gz.gpg','application.tar.gz.gpg'):
            raw=('FICTIONAL ENCRYPTED-ARTIFACT DOUBLE '+name).encode()
            (root/name).write_bytes(raw);pins[name]=(hashlib.sha256(raw).hexdigest(),len(raw))
        values={
            'BACKUP-RESULT.json':{'status':'PASS','mode':'backup','database':'oro_live_v2','details':{'schema_sha256':w.BACKUP_SCHEMA_PIN,'artifacts':{n:{'sha256':p,'bytes':size} for n,(p,size) in pins.items()}}},
            'BACKUP-CLOSURE.json':{'status':'PASS','mode':'backup','unit_closed':True,'production_generations_unchanged':True},
            'RESTORE-RESULT.json':{'status':'FAIL_PRESERVE_NO_RETRY','mode':'restore','database':'oro_live_v2','phase':'HIDDEN_INPUT','safe_reason':'BACKUP_PASSPHRASE_LENGTH_REQUIRED'},
            'RESTORE-CLOSURE.json':{'status':'FAIL_PRESERVE_NO_RETRY','mode':'restore','unit_closed':True,'production_generations_unchanged':True,'private_restore_runtime_empty_after_unit':True},
        }
        def write(name): (root/name).write_text(json.dumps(values[name]),encoding='utf-8')
        for name in values:write(name)
        original_stat=Path.stat
        stack.enter_context(patch.object(w,'BACKUP_ROOT',root))
        stack.enter_context(patch.object(w,'BACKUP_ARTIFACT_PINS',pins))
        stack.enter_context(patch.object(w,'custody',side_effect=lambda p,*args,**kwargs:Path(p)))
        stack.enter_context(patch.object(w.Path,'stat',autospec=True,side_effect=lambda p,*args,**kwargs:SimpleNamespace(st_mode=stat.S_IFREG|0o400) if p==root/'worker.py' else original_stat(p,*args,**kwargs)))
        yield root,values,write

class RestoreOnlyTests(unittest.TestCase):
    def test_runtime_and_ciphertext_roots_are_distinct_and_exact(self):
        self.assertEqual(w.BACKUP_ROOT.as_posix(),'/root/oroconnect-backups/official-upgrade-20261208-r3')
        self.assertNotEqual(w.ROOT,w.BACKUP_ROOT)
        self.assertTrue(w.ROOT.as_posix().endswith('-r3-restore-s1'))

    def test_original_source_and_ciphertext_pins_match_saved_approved_backup(self):
        self.assertEqual(w.BACKUP_SOURCE_PIN,hashlib.sha256((ORIGINAL/'worker.py').read_bytes()).hexdigest())
        expected=json.loads((HERE/'PRIOR-BACKUP-PINS.json').read_text())
        self.assertEqual(w.BACKUP_SCHEMA_PIN,expected['schema_sha256'])
        for name,(pin,size) in w.BACKUP_ARTIFACT_PINS.items():self.assertEqual(expected['artifacts'][name],{'sha256':pin,'bytes':size})

    def test_successful_original_receipts_and_ciphertexts_are_read_only(self):
        with fixture() as (root,values,write):
            before={p.name:p.read_bytes() for p in root.iterdir() if p.is_file()}
            self.assertEqual(w.receipt()['status'],'PASS')
            self.assertEqual(before,{p.name:p.read_bytes() for p in root.iterdir() if p.is_file()})

    def test_failed_backup_is_not_accepted(self):
        with fixture() as (root,v,write):
            v['BACKUP-RESULT.json']['status']='FAIL_PRESERVE_NO_RETRY';write('BACKUP-RESULT.json')
            with self.assertRaisesRegex(w.Stop,'SUCCESSFUL_PINNED_BACKUP_RECEIPT_REQUIRED'):w.receipt()

    def test_wrong_schema_fingerprint_is_not_accepted(self):
        with fixture() as (root,v,write):
            v['BACKUP-RESULT.json']['details']['schema_sha256']='0'*64;write('BACKUP-RESULT.json')
            with self.assertRaisesRegex(w.Stop,'SUCCESSFUL_PINNED_BACKUP_RECEIPT_REQUIRED'):w.receipt()

    def test_unclosed_backup_is_not_accepted(self):
        with fixture() as (root,v,write):
            v['BACKUP-CLOSURE.json']['unit_closed']=False;write('BACKUP-CLOSURE.json')
            with self.assertRaisesRegex(w.Stop,'BACKUP_CLOSURE_REQUIRED'):w.receipt()

    def test_only_the_recorded_pre_decryption_restore_failure_is_admitted(self):
        for key,value in (('phase','RAM_ONLY_RESTORATION'),('safe_reason','OTHER_FAILURE'),('database','other_db'),('status','PASS')):
            with fixture() as (root,v,write):
                v['RESTORE-RESULT.json'][key]=value;write('RESTORE-RESULT.json')
                with self.assertRaisesRegex(w.Stop,'ORIGINAL_PRE_DECRYPTION_FAILURE_REQUIRED'):w.receipt()

    def test_unclosed_or_dirty_original_restore_is_not_admitted(self):
        for key in ('unit_closed','production_generations_unchanged','private_restore_runtime_empty_after_unit'):
            with fixture() as (root,v,write):
                v['RESTORE-CLOSURE.json'][key]=False;write('RESTORE-CLOSURE.json')
                with self.assertRaisesRegex(w.Stop,'ORIGINAL_RESTORE_CLOSURE_REQUIRED'):w.receipt()

    def test_nonempty_original_private_runtime_stops(self):
        with fixture() as (root,v,write):
            (root/'restore-runtime'/'preserved.txt').write_bytes(b'FICTIONAL PARTIAL STATE')
            with self.assertRaisesRegex(w.Stop,'ORIGINAL_PRIVATE_RUNTIME_NOT_EMPTY'):w.receipt()

    def test_altered_ciphertext_or_recorded_hash_stops(self):
        for kind in ('ciphertext','receipt'):
            with fixture() as (root,v,write):
                if kind=='ciphertext':(root/'database.sql.gz.gpg').write_bytes(b'ALTERED FICTIONAL BYTES')
                else:
                    v['BACKUP-RESULT.json']['details']['artifacts']['database.sql.gz.gpg']['sha256']='0'*64;write('BACKUP-RESULT.json')
                with self.assertRaisesRegex(w.Stop,'PINNED_ENCRYPTED_BACKUP_MISMATCH'):w.receipt()

    def test_original_source_change_stops(self):
        with fixture() as (root,v,write):
            (root/'worker.py').write_bytes(b'CHANGED FICTIONAL SOURCE')
            with self.assertRaisesRegex(w.Stop,'ORIGINAL_BACKUP_SOURCE_PIN_REQUIRED'):w.receipt()

    def test_backup_mode_is_rejected_before_any_admission_or_write(self):
        with patch.object(w,'preflight',side_effect=AssertionError('Must not run')),patch.object(w,'saved',side_effect=AssertionError('Must not write')):
            for method in (lambda:w.launch('backup'),lambda:w.properties('backup')):
                with self.assertRaisesRegex(w.Stop,'SUPPLEMENTAL_RESTORE_ONLY_MODE_REQUIRED'):method()
        for args in (['worker.py','--launch-backup'],['worker.py','backup']):
            with patch.object(w.sys,'argv',args),self.assertRaisesRegex(w.Stop,'SUPPLEMENTAL_RESTORE_ONLY_MODE_REQUIRED'):w.main()

    def test_no_backup_command_is_offered(self):
        self.assertFalse((HERE/'02-BACKUP.COMMAND.txt').exists())
        restore=(HERE/'02-RESTORE-VERIFY.COMMAND.txt').read_text()
        self.assertIn('/usr/bin/timeout --foreground 1150s',restore)
        self.assertIn('--launch-restore',restore);self.assertNotIn('--launch-backup',restore)

    def test_resource_caps_and_live_database_isolation_are_unchanged(self):
        with patch.object(w.os,'sched_getaffinity',return_value={0},create=True):properties=w.properties('restore')
        for setting in ('CPUQuota=100%','MemoryMax=2G','MemorySwapMax=0','RuntimeMaxSec=1000','TimeoutStopSec=30','SendSIGKILL=no','KillMode=control-group','RestrictAddressFamilies=AF_UNIX','IPAddressDeny=any'):
            self.assertIn(setting,properties)
        self.assertEqual([p for p in properties if p.startswith('ReadWritePaths=')],['ReadWritePaths='+str(w.ROOT)])
        binds=next(p for p in properties if p.startswith('BindReadOnlyPaths='))
        self.assertIn(str(w.BACKUP_ROOT/'database.sql.gz.gpg'),binds)
        self.assertIn(str(w.BACKUP_ROOT/'RESTORE-CLOSURE.json'),binds)
        self.assertIn('TemporaryFileSystem='+str(w.ROOT/'restore-runtime')+':rw,size=1280M,mode=0700',properties)
        hidden=' '.join(p for p in properties if p.startswith('InaccessiblePaths='))
        for path in ('/var/lib/mysql','/run/mysqld','/etc/oroconnect','/var/www/oroconnect'):self.assertIn(path,hidden)

    def test_private_restore_import_and_shutdown_logic_is_unchanged(self):
        def function(source,name):return next(n for n in ast.parse(source).body if isinstance(n,ast.FunctionDef) and n.name==name)
        before=(ORIGINAL/'worker.py').read_text()
        after=(HERE/'worker.py').read_text().replace("BACKUP_ROOT/'database.sql.gz.gpg'","ROOT/'database.sql.gz.gpg'").replace("BACKUP_ROOT/'application.tar.gz.gpg'","ROOT/'application.tar.gz.gpg'")
        self.assertEqual(ast.dump(function(before,'restore')),ast.dump(function(after,'restore')))

    def test_crypto_pipeline_and_custody_logic_are_unchanged(self):
        before={n.name:n for n in ast.parse((ORIGINAL/'worker.py').read_text()).body if isinstance(n,ast.FunctionDef)}
        after={n.name:n for n in ast.parse((HERE/'worker.py').read_text()).body if isinstance(n,ast.FunctionDef)}
        for name in ('custody','gpg','pipeline','private_gpg_scope','crypto_preflight','client','schema','saved'):
            self.assertEqual(ast.dump(before[name]),ast.dump(after[name]),name)

    def test_existing_password_length_and_confirmation_rules_remain_enforced(self):
        for value in ('','x'*19,'x'*257):
            with patch.object(w.sys.stdin,'isatty',return_value=True),patch.object(w.getpass,'getpass',return_value=value),self.assertRaisesRegex(w.Stop,'BACKUP_PASSPHRASE_LENGTH_REQUIRED'):w.phrase()
        value='FICTIONAL-EXISTING-BACKUP-PHRASE'
        with patch.object(w.sys.stdin,'isatty',return_value=True),patch.object(w.getpass,'getpass',return_value=value):self.assertEqual(w.phrase(),bytearray(value.encode()))

    def test_original_receipt_paths_never_used_for_new_saved_receipts(self):
        with tempfile.TemporaryDirectory() as directory,patch.object(w,'ROOT',Path(directory)):
            w.saved('RESTORE-RESULT.json',{'status':'FICTIONAL'})
            self.assertEqual(json.loads((Path(directory)/'RESTORE-RESULT.json').read_text()),{'status':'FICTIONAL'})
            self.assertNotEqual(w.ROOT,w.BACKUP_ROOT)

if __name__=='__main__':unittest.main()
