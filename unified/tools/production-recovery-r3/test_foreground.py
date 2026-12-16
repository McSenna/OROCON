"""Focused R2 wrapper regressions. Fictional local fixtures; no VPS or database."""
from pathlib import Path
import ast,hashlib,importlib.util,json,shlex,subprocess,sys,tempfile,unittest,warnings
from unittest.mock import patch

ROOT=Path(__file__).resolve().parent
OLD=ROOT.with_name('production-recovery-r2')
spec=importlib.util.spec_from_file_location('recovery_r2',ROOT/'worker.py')
w=importlib.util.module_from_spec(spec);spec.loader.exec_module(w)

class ForegroundTests(unittest.TestCase):
    def test_only_reviewed_mask_admission_changes_worker_logic(self):
        original=(OLD/'worker.py').read_bytes()
        self.assertEqual(hashlib.sha256(original).hexdigest(),'5cb93a374ffe278225acfc26e3ae0c88c68df47ae8e1b31ac1ccf70ec5a204e4')
        before=ast.parse(original)
        after=ast.parse((ROOT/'worker.py').read_text().replace('20261208-r3','20261208-r2'))
        functions={n.name:n for n in before.body if isinstance(n,ast.FunctionDef)}
        normalized=[]
        for node in after.body:
            if isinstance(node,ast.Assign) and any(isinstance(t,ast.Name) and t.id=='REVIEWED_NULL_MASKS' for t in node.targets):continue
            if isinstance(node,ast.FunctionDef) and node.name=='reviewed_systemd_mask':continue
            if isinstance(node,ast.FunctionDef) and node.name in ('preflight','archive_scope'):node=functions[node.name]
            normalized.append(node)
        after.body=normalized
        self.assertEqual(ast.dump(before),ast.dump(after))

    def test_interactive_wrappers_use_foreground_with_original_deadline_and_flags(self):
        for name,mode in (('02-BACKUP.COMMAND.txt','--launch-backup'),('03-RESTORE-VERIFY.COMMAND.txt','--launch-restore')):
            tokens=shlex.split(next(line for line in (ROOT/name).read_text().splitlines() if line.startswith('if /usr/bin/timeout')))
            self.assertEqual(tokens[:7],['if','/usr/bin/timeout','--foreground','1150s','/usr/bin/python3','-I','-S'])
            self.assertEqual(tokens[7:10],['-B',(w.ROOT/'worker.py').as_posix(),mode])
            self.assertNotIn('--kill-after',tokens)

    def test_noninteractive_preflight_keeps_original_short_deadline(self):
        tokens=shlex.split(next(line for line in (ROOT/'01-CHECK-ONLY.COMMAND.txt').read_text().splitlines() if line.startswith('if /usr/bin/timeout')))
        self.assertEqual(tokens[:7],['if','/usr/bin/timeout','30s','/usr/bin/python3','-I','-S','-B'])
        self.assertEqual(tokens[-1],'--check-only')

    def test_new_commands_cannot_execute_consumed_remote_source(self):
        for path in ROOT.glob('0*.COMMAND.txt'):
            source=path.read_text()
            self.assertNotIn('/root/oroconnect-backups/official-upgrade-20261208-r1',source)
            self.assertIn(w.ROOT.as_posix(),source)
            self.assertIn(hashlib.sha256((ROOT/'worker.py').read_bytes()).hexdigest(),source)

    def test_security_limits_unchanged_despite_outer_foreground_option(self):
        with patch.object(w.os,'sched_getaffinity',return_value={0},create=True):
            for mode in ('backup','restore'):
                properties=w.properties(mode)
                for setting in ('CPUQuota=100%','MemoryMax=2G','MemorySwapMax=0','RuntimeMaxSec=1000','TimeoutStopSec=30','SendSIGKILL=no','KillMode=control-group'):
                    self.assertIn(setting,properties)

    def test_hidden_input_does_not_fall_back_to_visible_echo(self):
        with patch.object(w.sys.stdin,'isatty',return_value=True),patch.object(w.getpass,'getpass',side_effect=lambda *_:warnings.warn('FICTIONAL_ECHO_WARNING',w.getpass.GetPassWarning)):
            with self.assertRaises(w.getpass.GetPassWarning):w.phrase(True)

    def test_generator_reproduces_pinned_commands_under_exact_python_flags(self):
        with tempfile.TemporaryDirectory() as directory:
            fixture=Path(directory)
            for name in ('worker.py','prepare_commands.py'):(fixture/name).write_bytes((ROOT/name).read_bytes())
            result=subprocess.run([sys.executable,'-I','-S','-B',str(fixture/'prepare_commands.py')],stdin=subprocess.DEVNULL,capture_output=True,text=True,timeout=10)
            self.assertEqual(result.returncode,0,result.stderr)
            for name in ('00-STAGE.READABLE.COMMAND.txt','01-CHECK-ONLY.COMMAND.txt','02-BACKUP.COMMAND.txt','03-RESTORE-VERIFY.COMMAND.txt','04-READBACK.COMMAND.txt','SOURCE.json'):
                self.assertEqual((fixture/name).read_bytes(),(ROOT/name).read_bytes(),name)

    def test_all_python_sources_parse_without_site_or_relative_import_assumptions(self):
        for path in ROOT.glob('*.py'):ast.parse(path.read_text(),filename=path.name)
        receipt=json.loads((ROOT/'SOURCE.json').read_text())
        self.assertEqual(receipt['source_sha256'],hashlib.sha256((ROOT/'worker.py').read_bytes()).hexdigest())
        self.assertFalse(receipt['deployment_authorized'])
        self.assertFalse(receipt['production_restore_authorized'])

if __name__=='__main__':unittest.main()
