"""Offline fictional protocol/failure tests. No VPS, database or real credentials."""
from pathlib import Path
import importlib.util,io,os,subprocess,tempfile,unittest
from unittest.mock import patch

spec=importlib.util.spec_from_file_location('production_recovery',Path(__file__).with_name('worker.py'))
w=importlib.util.module_from_spec(spec);spec.loader.exec_module(w)

class ErrorBytes(io.BytesIO):
    def fileno(self):return 991

class FakeChild:
    def __init__(self,args,**kwargs):
        self.args=args;self.returncode=1 if '--fixture-fail'in args else 0
        self.stderr=ErrorBytes(b'ERROR 1062 (23000): FICTIONAL_PRIVATE_VALUE_NOT_FOR_LOGS'if self.returncode else b'')
        self.stdin=None;self.stdout=kwargs['stdout']if kwargs['stdout']is not subprocess.PIPE else ErrorBytes()
        self.captured_password=None
        if kwargs.get('pass_fds'):
            self.captured_password=os.read(kwargs['pass_fds'][0],512)
        if kwargs['stdout']is not subprocess.PIPE:kwargs['stdout'].write(b'FICTIONAL_CIPHERTEXT_DOUBLE')
    def poll(self):return self.returncode
    def terminate(self):raise AssertionError('completed fictional child must not be stopped')

class RecoveryTests(unittest.TestCase):
    def test_source_scope_is_existing_database(self):
        self.assertEqual(w.DATABASE,'oro_live_v2');self.assertEqual(len(w.TABLES),28)
        self.assertEqual(w.ROOT.parent,Path('/root/oroconnect-backups'))
        self.assertIn('etc/oroconnect',w.ARCHIVE_PATHS);self.assertIn('var/www/oroconnect',w.ARCHIVE_PATHS)
    def test_private_client_has_no_default_socket_fallback(self):
        args=w.client(Path('/private-fixture/db.sock'))
        self.assertIn('--no-defaults',args);self.assertIn('--protocol=socket',args)
        self.assertIn('--socket='+str(Path('/private-fixture/db.sock')),args)
        self.assertFalse(any(x.startswith('--host=')for x in args));self.assertIn('--local-infile=0',args)
    def test_live_client_is_socket_only(self):
        self.assertIn('--protocol=socket',w.client());self.assertIn('--skip-password',w.client())
        self.assertFalse(any(x.startswith('--password=')for x in w.client()))
    def test_resource_limits_and_read_only_production(self):
        with patch.object(w.os,'sched_getaffinity',return_value={2,3},create=True):p=w.properties('backup')
        for value in('CPUQuota=100%','CPUAffinity=2','MemoryMax=2G','MemorySwapMax=0','SendSIGKILL=no',
            'ProtectSystem=strict','ProtectHome=read-only','RestrictAddressFamilies=AF_UNIX','IPAddressDeny=any'):
            self.assertIn(value,p)
        self.assertEqual([x for x in p if x.startswith('ReadWritePaths=')],['ReadWritePaths='+str(w.ROOT)])
    def test_restore_ram_storage_and_live_paths_inaccessible(self):
        with patch.object(w.os,'sched_getaffinity',return_value={0},create=True):p=w.properties('restore')
        self.assertIn('TemporaryFileSystem='+str(w.ROOT/'restore-runtime')+':rw,size=1280M,mode=0700',p)
        inaccessible=' '.join(x for x in p if x.startswith('InaccessiblePaths='))
        for path in('/var/lib/mysql','/run/mysqld','/etc/oroconnect','/var/www/oroconnect'):self.assertIn(path,inaccessible)
        self.assertTrue(any('BindReadOnlyPaths='in x and'database.sql.gz.gpg'in x for x in p))
    def test_unknown_mode_refused(self):
        with self.assertRaisesRegex(w.Stop,'RECOVERY_MODE_REQUIRED'):w.properties('production-restore')
    def test_network_restriction_checked_without_connections(self):
        with patch.object(w.socket,'socket',side_effect=OSError('FICTIONAL_BLOCKED')):w.network_admission()
        with patch.object(w.socket,'socket')as probe,self.assertRaisesRegex(w.Stop,'NETWORK_FAMILY_RESTRICTION_NOT_ENFORCED'):
            w.network_admission()
        probe.return_value.close.assert_called_once()
    def test_collected_unit_not_found_is_expected(self):
        result=subprocess.CompletedProcess([],1,'LoadState=not-found\nActiveState=inactive\nSubState=dead\n','')
        with patch.object(w.subprocess,'run',return_value=result):self.assertEqual(w.unit_state('fixture.service')['LoadState'],'not-found')
    def test_unit_metadata_error_is_not_treated_as_closed(self):
        for result in(subprocess.CompletedProcess([],1,'','Unit access denied'),subprocess.CompletedProcess([],1,'LoadState=loaded\n','')):
            with patch.object(w.subprocess,'run',return_value=result),self.assertRaises(w.Stop):w.unit_state('fixture.service')
    def test_cpu_pressure_and_counter_integrity(self):
        self.assertTrue(w.pressure([0]*8,[90,0,0,10,0,0,0,0]))
        self.assertFalse(w.pressure([0]*8,[20,0,0,80,0,0,0,0]))
        with self.assertRaisesRegex(w.Stop,'HOST_CPU_COUNTER_INVALID'):w.pressure([1]*8,[0]*8)
    def test_admission_below_four_gib_stops_before_thread(self):
        with patch.object(w,'resource_sample',return_value={'available':4*w.GIB-1}),self.assertRaisesRegex(w.Stop,'FOUR_GIB_AVAILABLE_REQUIRED'):
            w.Monitor('backup')
    def test_resource_fault_signals_only_the_current_worker(self):
        monitor=object.__new__(w.Monitor);monitor.mode='backup';monitor.stop=unittest.mock.Mock();monitor.stop.wait.return_value=False
        monitor.first={};monitor.last={};monitor.reason=None
        with patch.object(w,'resource_sample',side_effect=w.Stop('FICTIONAL_RESOURCE_STOP')),patch.object(w.os,'kill')as signal:
            monitor.watch()
        self.assertEqual(monitor.reason,'FICTIONAL_RESOURCE_STOP');signal.assert_called_once_with(os.getpid(),w.signal.SIGTERM)
    def test_password_never_in_argv_and_inherited_private_pipe(self):
        children=[]
        def start(*args,**kwargs):
            p=FakeChild(*args,**kwargs);children.append(p);return p
        phrase=bytearray(b'FICTIONAL-NONSECRET-RECOVERY-TEST')
        with tempfile.TemporaryDirectory()as directory,patch.object(w.subprocess,'Popen',side_effect=start),patch.object(w.os,'set_blocking'):
            output=Path(directory)/'fixture.gpg';w.pipeline([w.gpg(phrase)],output)
            self.assertTrue(output.is_file());self.assertEqual(children[0].captured_password,phrase+b'\n')
            self.assertNotIn(phrase.decode(),' '.join(children[0].args))
            self.assertIn('--cipher-algo',children[0].args);self.assertIn('AES256',children[0].args)
    def test_pipeline_failure_does_not_expose_private_diagnostic(self):
        with patch.object(w.subprocess,'Popen',side_effect=FakeChild),patch.object(w.os,'set_blocking'):
            with self.assertRaises(w.Stop)as caught:w.pipeline([['fictional-only','--fixture-fail']])
        self.assertEqual(str(caught.exception),'PIPELINE_EXIT_0_1_SQL_1062')
        self.assertNotIn('FICTIONAL_PRIVATE_VALUE',str(caught.exception))
    def test_output_cannot_overwrite_partial_ciphertext(self):
        with tempfile.TemporaryDirectory()as directory:
            target=Path(directory)/'partial.gpg';target.write_bytes(b'PRESERVED_SYNTHETIC_BYTES')
            with self.assertRaises(FileExistsError):w.pipeline([],target)
            self.assertEqual(target.read_bytes(),b'PRESERVED_SYNTHETIC_BYTES')
    def test_non_tty_password_input_refused(self):
        with patch.object(w.sys.stdin,'isatty',return_value=False),self.assertRaisesRegex(w.Stop,'HIDDEN_TERMINAL_INPUT_REQUIRED'):w.phrase()
    def test_short_or_unconfirmed_password_refused(self):
        with patch.object(w.sys.stdin,'isatty',return_value=True),patch.object(w.getpass,'getpass',return_value='FICTIONAL-SHORT'):
            with self.assertRaisesRegex(w.Stop,'BACKUP_PASSPHRASE_LENGTH_REQUIRED'):w.phrase()
        with patch.object(w.sys.stdin,'isatty',return_value=True),patch.object(w.getpass,'getpass',side_effect=['FICTIONAL-RECOVERY-PHRASE-A','FICTIONAL-RECOVERY-PHRASE-B']):
            with self.assertRaisesRegex(w.Stop,'BACKUP_PASSPHRASE_CONFIRMATION_MISMATCH'):w.phrase(True)
    def test_control_characters_in_hidden_input_refused(self):
        with patch.object(w.sys.stdin,'isatty',return_value=True),patch.object(w.getpass,'getpass',return_value='FICTIONAL-RECOVERY-KEY\x00-INVALID'):
            with self.assertRaisesRegex(w.Stop,'BACKUP_PASSPHRASE_CONTROL_CHARACTER'):w.phrase()
    def test_external_symlink_refused_without_following_it(self):
        with tempfile.TemporaryDirectory()as directory:
            root=Path(directory)
            with patch.object(w,'ARCHIVE_PATHS',(str(root),)),patch.object(w.os,'walk',return_value=[(str(root),[],['alias'])]),patch.object(w.Path,'is_symlink',autospec=True,side_effect=lambda p:p.name=='alias'),patch.object(w.Path,'resolve',autospec=True,side_effect=lambda p:root.parent if p.name=='alias'else p):
                with self.assertRaisesRegex(w.Stop,'EXTERNAL_BACKUP_SYMLINK_REVIEW_REQUIRED'):w.archive_scope()
    def test_internal_symlink_can_be_archived_without_dereference(self):
        with tempfile.TemporaryDirectory()as directory:
            root=Path(directory)
            with patch.object(w,'ARCHIVE_PATHS',(str(root),)),patch.object(w.os,'walk',return_value=[(str(root),[],['alias'])]),patch.object(w.Path,'is_symlink',autospec=True,side_effect=lambda p:p.name=='alias'),patch.object(w.Path,'resolve',autospec=True,side_effect=lambda p:root/'target'if p.name=='alias'else p):
                w.archive_scope()
    def test_source_cannot_restore_production_or_extract_over_live_files(self):
        source=Path(w.__file__).read_text()
        self.assertNotIn('shell=True',source);self.assertNotIn('SIGKILL,',source)
        self.assertNotIn("'-xzf'",source);self.assertNotIn('rm -rf',source)
        self.assertNotIn("'--force'",source);self.assertNotIn("'--ignore-mdc-error'",source)
        self.assertIn('RAM_ONLY_RESTORE_FILESYSTEM_REQUIRED',source)
    def test_gpg_socket_must_belong_to_private_home(self):
        with patch.object(w,'command',return_value=b'/run/user/0/gnupg/S.gpg-agent\n'):
            with self.assertRaisesRegex(w.Stop,'PRIVATE_GPG_SOCKET_SCOPE_REQUIRED'):w.crypto_preflight()
    def test_crypto_negative_timeouts_do_not_count_as_security_pass(self):
        with tempfile.TemporaryDirectory()as directory:
            root=Path(directory);home=root/'gnupg';home.mkdir()
            def perform(stages,output=None,**kwargs):
                if output:Path(output).write_bytes(b'FICTIONAL_CIPHERTEXT'*4)
                elif b'INCORRECT'in stages[0][1]:raise w.Stop('PIPELINE_DEADLINE')
            with patch.object(w,'ROOT',root),patch.object(w,'command',return_value=str(home/'S.gpg-agent').encode()),patch.object(w,'pipeline',side_effect=perform),patch.object(w,'saved')as saved:
                with self.assertRaisesRegex(w.Stop,'PIPELINE_DEADLINE'):w.crypto_preflight()
                saved.assert_not_called()
    def test_crypto_protocol_requires_positive_roundtrip_and_both_rejections(self):
        with tempfile.TemporaryDirectory()as directory:
            root=Path(directory);home=root/'gnupg';home.mkdir();calls=[]
            def perform(stages,output=None,**kwargs):
                calls.append((stages,output))
                if output:Path(output).write_bytes(b'FICTIONAL_CIPHERTEXT'*4)
                elif b'INCORRECT'in stages[0][1]or any(str(v).endswith('crypto-corrupted.gpg')for v in stages[0][0]):raise w.Stop('PIPELINE_EXIT_0_2')
            with patch.object(w,'ROOT',root),patch.object(w,'command',return_value=str(home/'S.gpg-agent').encode()),patch.object(w,'pipeline',side_effect=perform),patch.object(w,'saved')as saved,patch('builtins.print'):
                w.crypto_preflight();saved.assert_called_once();self.assertEqual(len(calls),4)

if __name__=='__main__':unittest.main()
