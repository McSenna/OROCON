"""Offline R8 preservation, archive, admission and actual PHP-branch tests."""
from pathlib import Path
import ast,hashlib,json,subprocess,sys,tarfile,unittest
ROOT=Path(__file__).resolve().parents[2]
BASE=ROOT/'docs/verification/linux-native-pressure-evidence-20261208-r7'
OUT=ROOT/'docs/verification/linux-native-constraint-assertions-20261208-r8'
class ConstraintCampaignTests(unittest.TestCase):
    def test_sealed_r7_unchanged(self):
        p=BASE/'APPROVAL-SHA256SUMS.txt'
        self.assertEqual(hashlib.sha256(p.read_bytes()).hexdigest(),'54421d0b0725ea35c3b58297e26f65de6ab8a6134f159154d8bd5ad581508cf5')
        for pin,name in (row.split('  ',1)for row in p.read_text().splitlines()):self.assertEqual(hashlib.sha256((BASE/name).read_bytes()).hexdigest(),pin)
    def test_actual_php_branch_and_failure_paths(self):
        r=subprocess.run(['C:/xampp/php/php.exe','-n',str(ROOT/'backend/tests/NativeSchemaConstraintsTest.php')],capture_output=True,text=True,timeout=15)
        self.assertEqual(r.returncode,0,r.stdout+r.stderr);value=json.loads(r.stdout)
        self.assertEqual(value['checks'],72);self.assertEqual(value['database_connections'],0)
        self.assertEqual((OUT/'source/tools/registration-native.php').read_bytes(),(ROOT/'tools/registration-native.php').read_bytes())
    def test_only_reviewed_four_files_change(self):
        inventory=json.loads((OUT/'INVENTORY.json').read_text());changed=[]
        for pin,name in (row.split('  ',1)for row in (OUT/'LINUX-SHA256SUMS.txt').read_text().splitlines()):
            data=(OUT/'source'/name).read_bytes();self.assertEqual(hashlib.sha256(data).hexdigest(),pin)
            if data!=(BASE/'source'/name).read_bytes():changed.append(name)
        self.assertEqual(changed,inventory['changed_files']);self.assertEqual(len(changed),4)
        self.assertEqual(inventory['source_entries'],1181);self.assertEqual(inventory['unchanged_files'],1177)
        self.assertFalse(any(n.startswith(('backend/','mobile/'))for n in changed))
    def test_resource_supervision_and_lifecycle_unchanged(self):
        for name in ('tools/linux-native/common.py','tools/linux-native/owner.py','tools/native_linux_plan.py'):
            text=(OUT/'source'/name).read_text().replace('oroconnect-unified-native-r8','oroconnect-unified-native-r7').replace('oroconnect-unified-acceptance-r8-','oroconnect-unified-acceptance-r7-').replace('oroconnect-unified-acceptance-20261208-r8','oroconnect-unified-acceptance-20261208-r7')
            self.assertEqual(text,(BASE/'source'/name).read_text())
        for name in ('tools/linux-native/guard.py','tools/linux-native/driver.py','tools/linux-native/campaign.py','tools/registration_http_scenario.py'):
            self.assertEqual((BASE/'source'/name).read_bytes(),(OUT/'source'/name).read_bytes())
    def test_php_only_constraint_branch_changes(self):
        a=(BASE/'source/tools/registration-native.php').read_text();b=(OUT/'source/tools/registration-native.php').read_text()
        head="    if($mode==='schema-constraints'){";tail="    if($mode==='retention'){"
        self.assertEqual(a[:a.index(head)],b[:b.index(head)]);self.assertEqual(a[a.index(tail):],b[b.index(tail):])
    def test_archive_scope_hashes_and_permissions(self):
        inventory=json.loads((OUT/'INVENTORY.json').read_text());p=OUT/'CONSTRAINT-ASSERTIONS.tar'
        self.assertEqual(p.stat().st_size,194560);self.assertEqual(hashlib.sha256(p.read_bytes()).hexdigest(),inventory['archive_sha256'])
        with tarfile.open(p)as tar:
            self.assertEqual(set(tar.getnames()),set(inventory['changed_files'])|{'LINUX-SHA256SUMS.txt'})
            for m in tar:
                self.assertTrue(m.isfile());self.assertEqual(m.uid,0);self.assertEqual(m.gid,0);self.assertEqual(m.mode,0o444)
                local=OUT/'LINUX-SHA256SUMS.txt'if m.name=='LINUX-SHA256SUMS.txt'else OUT/'source'/m.name
                self.assertEqual(tar.extractfile(m).read(),local.read_bytes())
    def test_command_syntax_and_exact_isolated_negative_admission(self):
        for p in sorted(OUT.glob('*.COMMAND.txt')):
            r=subprocess.run(['C:/Program Files/Git/bin/bash.exe','-n',str(p)],capture_output=True,text=True,timeout=15);self.assertEqual(r.returncode,0,r.stderr)
        text=(OUT/'00-STAGE.READABLE.COMMAND.txt').read_text();body=text.split("<<'ORO_NATIVE_R8_STAGE'\n",1)[1].split('\nORO_NATIVE_R8_STAGE',1)[0];ast.parse(body)
        # Windows has no getuid: supply a non-root UID, then run the real stage
        # with the exact approved interpreter flags. No path or socket reached.
        code='import os;os.getuid=lambda:1000;exec(compile('+repr(body)+',"reviewed-stage","exec"))'
        r=subprocess.run([sys.executable,'-I','-S','-B','-c',code],capture_output=True,text=True,timeout=15)
        self.assertEqual(r.returncode,1);self.assertIn('AUTHORIZED_ROOT_HOST_REQUIRED',r.stderr)
    def test_correlation_receipt_confirms_closed_prior_attempt(self):
        d=json.loads((BASE/'OWNER-SUPPLIED-READBACK.json').read_text());r=d['RESULT.json'];c=d['CAMPAIGN-RESULT.json']
        self.assertEqual(c['lab_id'],r['lab_id']);self.assertEqual(c['unit_invocation_id'],r['unit_invocation_id'])
        self.assertTrue(r['unit_closed']and r['custody_handoff_verified']and r['production_service_generations_unchanged'])
        self.assertEqual(c['mysqladmin_exit_code'],0);self.assertTrue(c['owned_processes_absent']);self.assertEqual(c['cleanup_errors'],[])
        self.assertTrue(all(p['closed']for p in c['port_closure']));self.assertEqual(len(c['http_checks']),78)
        self.assertTrue(all(x['status']=='PASS'for x in c['http_checks']));self.assertEqual(c['cli_failure']['sqlstate'],'45000')
if __name__=='__main__':unittest.main(verbosity=2)
