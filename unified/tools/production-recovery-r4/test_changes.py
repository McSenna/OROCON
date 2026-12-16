"""Focused lost-key recovery changes; fictional inputs, no VPS or DB execution."""
from pathlib import Path
import ast,hashlib,importlib.util,shlex,subprocess,sys,tempfile,unittest
from unittest.mock import patch

ROOT=Path(__file__).resolve().parent
OLD=ROOT.with_name('production-recovery-r3')
def module(name,path):
    spec=importlib.util.spec_from_file_location(name,path)
    value=importlib.util.module_from_spec(spec);spec.loader.exec_module(value);return value
w=module('recovery_r4_review',ROOT/'worker.py')
previous=module('recovery_r3_preserved',OLD/'worker.py')

class ChangeTests(unittest.TestCase):
    def test_only_namespace_generation_and_prompt_changes(self):
        before=(OLD/'worker.py').read_bytes()
        self.assertEqual(hashlib.sha256(before).hexdigest(),'344d15ba078b8f1fb534549dc09cd5ac2d84dfb98e36077cc48ae9a2cab3f8b7')
        source=(ROOT/'worker.py').read_text().replace('20261208-r4','20261208-r3').replace('a7a00f0da0a447f0a5d4ed5f02bc6663','e87ce5eebe58490480805501aba4456d')
        source=source.replace("        prompt='Create NEW backup recovery passphrase (20-256 UTF-8 bytes; SAVE OFFLINE; hidden): 'if confirm else'Reuse the SAME R4 backup recovery passphrase saved offline (20-256 UTF-8 bytes; hidden): '\n        text=getpass.getpass(prompt)","        text=getpass.getpass('Backup passphrase (hidden; retain offline): ')")
        source=source.replace("'Confirm the SAME NEW backup recovery passphrase (hidden): '","'Confirm backup passphrase (hidden): '")
        self.assertEqual(source.encode(),before)

    def test_new_and_reuse_prompts_preserve_exact_input(self):
        fixture='  FICTIONAL-RECOVERY-FIXTURE-ONLY  '
        for confirm in (True,False):
            prompts=[]
            def input_only(prompt):prompts.append(prompt);return fixture
            with patch.object(w.sys.stdin,'isatty',return_value=True),patch.object(w.getpass,'getpass',side_effect=input_only):
                self.assertEqual(w.phrase(confirm),bytearray(fixture.encode()))
            self.assertIn('SAVE OFFLINE'if confirm else'Reuse the SAME R4',prompts[0])
            self.assertEqual(len(prompts),2 if confirm else 1)

    def test_existing_length_tty_and_confirmation_rules_are_enforced(self):
        with patch.object(w.sys.stdin,'isatty',return_value=False),self.assertRaises(w.Stop):w.phrase(True)
        for fixture in ('FICTIONAL-SHORT','x'*257):
            with patch.object(w.sys.stdin,'isatty',return_value=True),patch.object(w.getpass,'getpass',return_value=fixture),self.assertRaisesRegex(w.Stop,'BACKUP_PASSPHRASE_LENGTH_REQUIRED'):w.phrase(True)
        with patch.object(w.sys.stdin,'isatty',return_value=True),patch.object(w.getpass,'getpass',side_effect=['FICTIONAL-RECOVERY-FIXTURE-A','FICTIONAL-RECOVERY-FIXTURE-B']),self.assertRaisesRegex(w.Stop,'BACKUP_PASSPHRASE_CONFIRMATION_MISMATCH'):w.phrase(True)

    def test_all_security_properties_are_unchanged_except_namespace(self):
        with patch.object(w.os,'sched_getaffinity',return_value={0},create=True):
            for mode in ('backup','restore'):
                self.assertEqual([s.replace('20261208-r4','20261208-r3')for s in w.properties(mode)],previous.properties(mode))

    def test_exact_new_service_identity_is_enforced(self):
        def command(args,timeout=5):
            service=args[2];return ('ActiveState=active\nInvocationID='+w.GENERATIONS[service]+'\n').encode()
        with patch.object(w,'command',side_effect=command):self.assertEqual(len(w.services()),2)
        with patch.object(w,'command',return_value=b'ActiveState=active\nInvocationID=e87ce5eebe58490480805501aba4456d\n'),self.assertRaises(w.Stop):w.services()
        with patch.object(w,'command',return_value=b'ActiveState=inactive\nInvocationID=a7a00f0da0a447f0a5d4ed5f02bc6663\n'),self.assertRaises(w.Stop):w.services()

    def test_generator_reproduces_commands_under_isolated_flags(self):
        with tempfile.TemporaryDirectory()as directory:
            target=Path(directory)
            for name in ('worker.py','prepare_commands.py'):(target/name).write_bytes((ROOT/name).read_bytes())
            result=subprocess.run([sys.executable,'-I','-S','-B',str(target/'prepare_commands.py')],capture_output=True,text=True,timeout=10)
            self.assertEqual(result.returncode,0)
            for name in [p.name for p in ROOT.glob('*.COMMAND.txt')]+['SOURCE.json']:
                self.assertEqual((target/name).read_bytes(),(ROOT/name).read_bytes(),name)

    def test_all_commands_parse_and_interactive_timeouts_remain_foreground(self):
        for path in ROOT.glob('*.COMMAND.txt'):
            result=subprocess.run(['C:/Program Files/Git/bin/bash.exe','-n'],input=path.read_text(),capture_output=True,text=True,timeout=10)
            self.assertEqual(result.returncode,0,path.name)
        for name in ('02-BACKUP.COMMAND.txt','03-RESTORE-VERIFY.COMMAND.txt'):
            line=next(line for line in (ROOT/name).read_text().splitlines()if line.startswith('if /usr/bin/timeout'))
            self.assertEqual(shlex.split(line)[:8],['if','/usr/bin/timeout','--foreground','1150s','/usr/bin/python3','-I','-S','-B'])

    def test_embedded_python_has_no_import_mode_assumptions(self):
        stage=(ROOT/'00-STAGE.READABLE.COMMAND.txt').read_text()
        code=stage.split('/usr/bin/python3 -I -S -B -c ',1)[1].split("\nprintf '%s\\n' 'OFFICIAL_RECOVERY_STAGE_EXIT_CODE=0'",1)[0]
        tokens=shlex.split(code);self.assertEqual(len(tokens),1);ast.parse(tokens[0])
        readback=(ROOT/'04-READBACK.COMMAND.txt').read_text()
        ast.parse(readback.split("<<'OROCONNECT_RECOVERY_READBACK'\n",1)[1].split('\nOROCONNECT_RECOVERY_READBACK\n',1)[0])
        self.assertLess(stage.index('ns["preflight"]()'),stage.index('root.mkdir(mode=0o700)'))

if __name__=='__main__':unittest.main()
