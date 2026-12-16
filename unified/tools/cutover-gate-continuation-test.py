"""Focused offline checks; no server, database, or production filesystem access."""
from pathlib import Path
import ast,hashlib,stat,sys,types,unittest

HERE=Path(__file__).resolve().parent
ns={'__name__':'offline_continuation_review'}
exec(compile((HERE/'cutover-gate-continuation-r1.py').read_bytes(),'continuation','exec'),ns)
def directory(**changes):
    values={'st_uid':0,'st_gid':0,'st_mode':stat.S_IFDIR|0o700};values.update(changes);return types.SimpleNamespace(**values)
def marker(**changes):
    values={'st_uid':0,'st_gid':0,'st_mode':stat.S_IFREG|0o444,'st_nlink':1};values.update(changes);return types.SimpleNamespace(**values)

class Review(unittest.TestCase):
    def test_exact_isolated_flags(self):self.assertTrue(sys.flags.isolated and sys.flags.no_site and sys.flags.dont_write_bytecode)
    def test_confirmed_shape_accepted(self):self.assertTrue(ns['gate_shape'](directory(),marker(),{'active'}))
    def test_other_owner_rejected(self):self.assertFalse(ns['gate_shape'](directory(st_uid=33),marker(),{'active'}))
    def test_other_group_rejected(self):self.assertFalse(ns['gate_shape'](directory(st_gid=33),marker(),{'active'}))
    def test_directory_symlink_rejected(self):self.assertFalse(ns['gate_shape'](directory(st_mode=stat.S_IFLNK|0o777),marker(),{'active'}))
    def test_unexpected_target_rejected(self):self.assertFalse(ns['gate_shape'](directory(),marker(),{'active'},False))
    def test_unexpected_entries_rejected(self):self.assertFalse(ns['gate_shape'](directory(),marker(),{'active','loopback-tests'}))
    def test_already_corrected_state_rejected(self):self.assertFalse(ns['gate_shape'](directory(st_mode=stat.S_IFDIR|0o755),marker(),{'active'}))
    def test_writable_marker_rejected(self):self.assertFalse(ns['gate_shape'](directory(),marker(st_mode=stat.S_IFREG|0o644),{'active'}))
    def test_hardlinked_marker_rejected(self):self.assertFalse(ns['gate_shape'](directory(),marker(st_nlink=2),{'active'}))
    def test_marker_symlink_rejected(self):self.assertFalse(ns['gate_shape'](directory(),marker(st_mode=stat.S_IFLNK|0o777),{'active'}))
    def test_approved_tail_exact(self):
        raw=(HERE/'production-cutover-r1/control.py').read_bytes()
        self.assertEqual(hashlib.sha256(raw).hexdigest(),ns['CONTROL_PIN'])
        tree=ast.parse(raw);original=next(n for n in tree.body if isinstance(n,ast.FunctionDef) and n.name=='final_backup')
        tail=ns['approved_tail'](tree)
        self.assertEqual(ast.dump(tail.body[0].value.args[0]),ast.dump(ast.Constant(value='WRITE-WINDOW.json')))
        self.assertEqual([ast.dump(n) for n in tail.body],[ast.dump(n) for n in original.body[-len(tail.body):]])
        self.assertIn('FINAL_BACKUP_SAVED_RECEIPT_REQUIRED',ast.unparse(tail))
        self.assertNotIn('def migrate',ast.unparse(tail))
    def test_missing_or_ambiguous_tail_rejected(self):
        with self.assertRaises(RuntimeError):ns['approved_tail'](ast.parse('def final_backup(o): pass'))
        with self.assertRaises(RuntimeError):ns['approved_tail'](ast.parse("def final_backup(o):\n o['record']('WRITE-WINDOW.json',{})\n o['record']('WRITE-WINDOW.json',{})"))
    def test_descriptor_chmod_exact(self):
        tree=ast.parse((HERE/'cutover-gate-continuation-r1.py').read_bytes())
        calls=[n for n in ast.walk(tree) if isinstance(n,ast.Call) and isinstance(n.func,ast.Attribute) and isinstance(n.func.value,ast.Name) and n.func.value.id=='os' and n.func.attr in ('chmod','fchmod')]
        self.assertEqual(len(calls),1);self.assertEqual(ast.unparse(calls[0]),'os.fchmod(fd, 493)')
        # Linux creation masks intended0755 to0700; explicit fchmod is independent.
        self.assertEqual(0o755 & ~0o077,0o700)

if __name__=='__main__':unittest.main()
