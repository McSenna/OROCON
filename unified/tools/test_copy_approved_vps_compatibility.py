"""Synthetic integrity/copy checks. Never changes the actual clipboard."""
from pathlib import Path
from unittest.mock import patch
import contextlib,importlib.util,io,subprocess,sys,unittest

spec=importlib.util.spec_from_file_location('copy_review',Path(__file__).with_name('copy_approved_vps_compatibility.py'))
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)

class CopyTests(unittest.TestCase):
    def fixture(self):
        files={m.COMMAND_NAME:b'PUBLIC BASH DATA\n'}
        files.update({'public/'+str(i):str(i).encode()for i in range(10)})
        manifest=''.join(m.sha(data)+'  '+name+'\n'for name,data in files.items()).encode()
        files[m.REVIEW+'SHA256SUMS.txt']=manifest
        return files,manifest

    def test_exact_eleven_files_and_command_pin(self):
        files,manifest=self.fixture()
        with patch.object(m,'reviewed_bytes',side_effect=files.__getitem__),\
            patch.object(m,'MANIFEST_PIN',m.sha(manifest)),patch.object(m,'COMMAND_PIN',m.sha(files[m.COMMAND_NAME])):
            self.assertEqual(m.verified_command(),'PUBLIC BASH DATA\n')
            files['public/1']=b'changed'
            with self.assertRaisesRegex(RuntimeError,'MEMBER'):m.verified_command()

    def test_manifest_and_count_mismatch_stop(self):
        with patch.object(m,'reviewed_bytes',return_value=b'bad'):
            with self.assertRaisesRegex(RuntimeError,'MANIFEST'):m.verified_command()
        with patch.object(m,'reviewed_bytes',return_value=b''),patch.object(m,'MANIFEST_PIN',m.sha(b'')):
            with self.assertRaisesRegex(RuntimeError,'COUNT'):m.verified_command()

    def test_traversal_and_absolute_paths_stop(self):
        for name in ['../secret','/absolute','C:/secret','public\\escape']:
            with self.assertRaises(RuntimeError):m.reviewed_bytes(name)

    def test_check_only_cannot_invoke_clipboard_or_vps(self):
        with patch.object(m.sys,'argv',['copy','--check-only']),patch.object(m,'verified_command',return_value='PUBLIC'),\
            patch.object(m.subprocess,'run',side_effect=AssertionError('subprocess forbidden')),\
            contextlib.redirect_stdout(io.StringIO()):
            self.assertEqual(m.main(),0)

    def test_copy_uses_stdin_data_not_bash_evaluation(self):
        data='PUBLIC BASH $(do-not-evaluate)\n'
        with patch.object(m.sys,'argv',['copy','--copy']),patch.object(m,'verified_command',return_value=data),\
            patch.object(m.os,'name','nt'),patch.object(m.subprocess,'run',return_value=subprocess.CompletedProcess([],0,'',''))as run,\
            contextlib.redirect_stdout(io.StringIO()):
            self.assertEqual(m.main(),0)
        argv=run.call_args.args[0];kw=run.call_args.kwargs
        self.assertEqual(argv[:3],['powershell.exe','-NoProfile','-NonInteractive'])
        self.assertEqual(kw['input'],data);self.assertNotIn(data,argv[-1]);self.assertNotIn('shell',kw)
        self.assertIn('Set-Clipboard',argv[-1]);self.assertIn('Get-Clipboard',argv[-1])
        self.assertNotIn('ExecutionPolicy',argv);self.assertNotIn('Invoke-Expression',argv[-1])

    def test_exact_isolated_entrypoint_check_only(self):
        p=subprocess.run([sys.executable,'-I','-S','-B',str(Path(m.__file__)),'--check-only'],capture_output=True,text=True,timeout=15)
        self.assertEqual(p.returncode,0,p.stdout+p.stderr)
        self.assertIn('11_HASHES_VERIFIED_NO_COPY_NO_EXECUTION',p.stdout)

if __name__=='__main__':unittest.main(verbosity=2)
