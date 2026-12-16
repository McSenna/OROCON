from pathlib import Path
import ast,hashlib,sys,unittest

HERE=Path(__file__).resolve().parent
BASE=HERE.parent.parent
ns={'__name__':'offline_location_review'}
exec(compile((HERE/'continue.py').read_bytes(),'location_review','exec'),ns)

class Review(unittest.TestCase):
    def test_isolated_flags(self):self.assertTrue(sys.flags.isolated and sys.flags.no_site and sys.flags.dont_write_bytecode)
    def test_renderer_is_exact_two_changes(self):
        original=(BASE/'tools/official-release-config/OfficialCoreRuntimeConfiguration.php').read_bytes()
        new=ns['renderer_bytes'](original)
        self.assertEqual(new,(HERE/'OfficialCoreRuntimeConfiguration.php').read_bytes())
        self.assertEqual(new.count(b"public const PRIVATE_ROOT='/etc/oroconnect/release-20261209-r1';"),1)
        self.assertIn(b"'lock_directory'=>'/var/lib/oroconnect/release-20261208-r1/ai-lock'",new)
        self.assertEqual(new.count(b'/var/lib/oroconnect/release-20261208-r1'),1)
    def test_unknown_renderer_rejected(self):
        with self.assertRaises(RuntimeError):ns['renderer_bytes'](b'<?php /* unknown */')
    def test_original_operator_unchanged(self):
        raw=(BASE/'tools/production-cutover-r1/control.py').read_bytes()
        self.assertEqual(hashlib.sha256(raw).hexdigest(),ns['CONTROL_PIN'])
        manifest=(BASE/'tools/production-cutover-r1/REVIEW-SHA256SUMS.txt').read_bytes()
        self.assertEqual(hashlib.sha256(manifest).hexdigest(),ns['REVIEW'])
    def test_exact_tail_excludes_consumed_attempt_only(self):
        tree=ast.parse((BASE/'tools/production-cutover-r1/control.py').read_bytes())
        original=next(n for n in tree.body if isinstance(n,ast.FunctionDef) and n.name=='switch')
        tail=ns['approved_switch_tail'](tree)
        self.assertEqual(ast.unparse(tail.body[0]),'install_runtime(o, pin)')
        self.assertEqual([ast.dump(n) for n in tail.body],[ast.dump(n) for n in original.body[-len(tail.body):]])
        self.assertNotIn('SWITCH-ATTEMPT.json',ast.unparse(tail))
        for required in ('SWITCH-RESULT.json','SWITCH-CONFIGURATION.json','gate_closed','KYC_RESTRICTION_NOT_OBSERVED','HTTPS_CSRF_BOOTSTRAP_UNCONFIRMED'):
            self.assertIn(required,ast.unparse(tail))
    def test_unknown_or_ambiguous_tail_rejected(self):
        with self.assertRaises(RuntimeError):ns['approved_switch_tail'](ast.parse('def switch(o,pin): pass'))
        with self.assertRaises(RuntimeError):ns['approved_switch_tail'](ast.parse('def switch(o,pin):\n install_runtime(o,pin)\n install_runtime(o,pin)'))
    def test_existing_ai_isolation_covers_new_configuration(self):
        unit=(BASE/'local-ai/oroconnect-orobot.service.in').read_text()
        denied=[v.lstrip('-') for line in unit.splitlines() if line.startswith('InaccessiblePaths=') for v in line.split('=',1)[1].split()]
        self.assertIn('/etc/oroconnect',denied)
        self.assertTrue(ns['NEW_PRIVATE'].as_posix().startswith('/etc/oroconnect/'))
    def test_only_new_work_directories_change_ownership(self):
        tree=ast.parse((HERE/'continue.py').read_bytes())
        calls=[n for n in ast.walk(tree) if isinstance(n,ast.Call) and isinstance(n.func,ast.Attribute) and isinstance(n.func.value,ast.Name) and n.func.value.id=='os' and n.func.attr in ('chown','chmod')]
        targets={ast.unparse(n.args[0]) for n in calls}
        self.assertEqual(targets,{'supplementary','OLD_PRIVATE','lock'})

if __name__=='__main__':unittest.main()
