"""Offline failure checks for the new flag-preservation step only; no host access."""
from pathlib import Path
from types import SimpleNamespace
import hashlib, stat, unittest

P = Path(__file__).with_name('continue-v17-core-after-legacy-gate.py')


class GateContinuation(unittest.TestCase):
    def fixture(self):
        ns = {'__name__': 'offline_fixture'}
        exec(compile(P.read_bytes(), str(P), 'exec'), ns)
        data = b'fictional-marker\n'
        ns['FLAG_SHA'] = hashlib.sha256(data).hexdigest()
        marker = dict(st_dev=1, st_ino=20, st_uid=0, st_gid=0,
                      st_mode=stat.S_IFREG | 0o444, st_size=17, st_mtime_ns=123, st_nlink=1)
        entries = {'flag': marker}
        events = []
        directory = SimpleNamespace(st_uid=0, st_gid=0, st_mode=stat.S_IFDIR | 0o755)

        class FakePath:
            def __init__(self, name): self.name = name
            def resolve(self): return self
            def lstat(self): return directory if self.name == 'gate' else SimpleNamespace(**entries[self.name])
            def __truediv__(self, name): return FakePath(name)

        gate, flag, saved = FakePath('gate'), FakePath('flag'), FakePath('saved')
        ns.update(GATE=gate, FLAG=flag, PRESERVED=saved, fsync_gate=lambda: events.append('fsync'))

        def link(src, dst, follow_symlinks):
            self.assertFalse(follow_symlinks)
            if dst.name in entries: raise FileExistsError()
            entries[dst.name] = entries[src.name]
            entries[src.name]['st_nlink'] += 1
            events.append('link')

        def unlink(path):
            entries[path.name]['st_nlink'] -= 1
            del entries[path.name]
            events.append('unlink')

        ns['os'] = SimpleNamespace(path=SimpleNamespace(lexists=lambda p: p.name in entries),
                                   link=link, unlink=unlink)

        def admission():
            if 'active' in entries or 'flag' in entries: raise RuntimeError('gate still closed')

        core = dict(read=lambda p, **kw: data, sha=lambda raw: hashlib.sha256(raw).hexdigest(),
                    verify_routes=lambda _: events.append('verify_routes'), OLD={}, gate_admission=admission)
        return ns, entries, events, core

    def test_success_preserves_original_inode_mode_bytes_before_removal(self):
        ns, entries, events, core = self.fixture()
        ns['preserve_exact_flag'](core)
        self.assertNotIn('flag', entries)
        self.assertEqual(entries['saved']['st_ino'], 20)
        self.assertEqual(entries['saved']['st_mode'], stat.S_IFREG | 0o444)
        self.assertEqual(entries['saved']['st_nlink'], 1)
        self.assertLess(events.index('link'), events.index('unlink'))
        self.assertLess(events.index('verify_routes'), events.index('unlink'))

    def test_wrong_contents_leave_flag_untouched(self):
        ns, entries, events, core = self.fixture();core['read'] = lambda *a, **k: b'other-marker-value'
        with self.assertRaisesRegex(RuntimeError, 'EXACT_OBSERVED'): ns['preserve_exact_flag'](core)
        self.assertEqual(events, []);self.assertIn('flag', entries)

    def test_wrong_mode_is_refused(self):
        ns, entries, events, core = self.fixture();entries['flag']['st_mode'] = stat.S_IFREG | 0o644
        with self.assertRaises(RuntimeError): ns['preserve_exact_flag'](core)
        self.assertEqual(events, [])

    def test_active_maintenance_owner_is_preserved(self):
        ns, entries, events, core = self.fixture();entries['active'] = {}
        with self.assertRaises(RuntimeError): ns['preserve_exact_flag'](core)
        self.assertEqual(events, [])

    def test_existing_preserved_destination_is_not_overwritten(self):
        ns, entries, events, core = self.fixture();entries['saved'] = dict(entries['flag'], st_ino=30)
        with self.assertRaises(RuntimeError): ns['preserve_exact_flag'](core)
        self.assertEqual(events, []);self.assertEqual(entries['saved']['st_ino'], 30)

    def test_symlink_marker_is_refused(self):
        ns, entries, events, core = self.fixture();entries['flag']['st_mode'] = stat.S_IFLNK | 0o777
        with self.assertRaises(RuntimeError): ns['preserve_exact_flag'](core)
        self.assertEqual(events, [])

    def test_changed_inode_after_link_keeps_original_flag(self):
        ns, entries, events, core = self.fixture();link = ns['os'].link
        def changed(*a, **k):
            link(*a, **k);entries['flag'] = dict(entries['flag'], st_ino=99)
        ns['os'].link = changed
        with self.assertRaisesRegex(RuntimeError, 'INODE_CHANGED'): ns['preserve_exact_flag'](core)
        self.assertNotIn('unlink', events);self.assertIn('flag', entries)

    def test_new_maintenance_after_link_keeps_both_names(self):
        ns, entries, events, core = self.fixture();link = ns['os'].link
        def changed(*a, **k):
            link(*a, **k);entries['active'] = {}
        ns['os'].link = changed
        with self.assertRaisesRegex(RuntimeError, 'NEW_MAINTENANCE'): ns['preserve_exact_flag'](core)
        self.assertNotIn('unlink', events);self.assertIn('flag', entries);self.assertIn('saved', entries)

    def test_changed_route_after_link_stops_before_removal(self):
        ns, entries, events, core = self.fixture()
        core['verify_routes'] = lambda _: (_ for _ in ()).throw(RuntimeError('unknown routes'))
        with self.assertRaisesRegex(RuntimeError, 'unknown routes'): ns['preserve_exact_flag'](core)
        self.assertNotIn('unlink', events);self.assertIn('flag', entries)

    def test_atomic_destination_collision_stops_before_removal(self):
        ns, entries, events, core = self.fixture()
        ns['os'].link = lambda *a, **k: (_ for _ in ()).throw(FileExistsError())
        with self.assertRaises(FileExistsError): ns['preserve_exact_flag'](core)
        self.assertNotIn('unlink', events);self.assertIn('flag', entries)


if __name__ == '__main__':
    unittest.main(verbosity=1)
