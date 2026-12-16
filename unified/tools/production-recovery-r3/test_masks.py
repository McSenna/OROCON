"""Fictional metadata regressions: no real systemd, devices, secrets or database."""
from pathlib import Path
from contextlib import contextmanager,ExitStack
from types import SimpleNamespace
import importlib.util,stat,unittest
from unittest.mock import patch

spec=importlib.util.spec_from_file_location('recovery_masks',Path(__file__).with_name('worker.py'))
w=importlib.util.module_from_spec(spec);spec.loader.exec_module(w)
MASK=Path('/etc/systemd/system/multipathd.service')
NULL=Path('/dev/null')

def metadata(**changes):
    values=dict(st_mode=stat.S_IFLNK|0o777,st_uid=0,st_gid=0,st_nlink=1,st_rdev=259)
    values.update(changes)
    return SimpleNamespace(**values)

@contextmanager
def fixture(link=None,device=None,literal='/dev/null',major=1,minor=3,parent_error=False,resolver=None):
    link=link or metadata()
    device=device or metadata(st_mode=stat.S_IFCHR|0o666)
    def ancestors(path,*_):
        if parent_error:raise w.Stop('ROOT_CANONICAL_CUSTODY_REQUIRED')
        return path
    with ExitStack() as stack:
        stack.enter_context(patch.object(w.Path,'lstat',autospec=True,side_effect=lambda p:device if p==NULL else link))
        stack.enter_context(patch.object(w.Path,'resolve',autospec=True,side_effect=resolver or (lambda p:p)))
        stack.enter_context(patch.object(w.os,'readlink',return_value=literal))
        stack.enter_context(patch.object(w.os,'major',return_value=major,create=True))
        stack.enter_context(patch.object(w.os,'minor',return_value=minor,create=True))
        custody=stack.enter_context(patch.object(w,'custody',side_effect=ancestors))
        yield custody

class MaskTests(unittest.TestCase):
    def test_only_two_inspected_paths_are_allowlisted(self):
        self.assertEqual(w.REVIEWED_NULL_MASKS,('/etc/systemd/system/multipathd.service','/etc/systemd/system/ModemManager'))

    def test_both_observed_root_owned_masks_are_accepted_as_links(self):
        with fixture() as custody:
            for name in w.REVIEWED_NULL_MASKS:self.assertTrue(w.reviewed_systemd_mask(Path(name),NULL))
            self.assertEqual(custody.call_count,10)
            self.assertEqual({call.args[0].as_posix() for call in custody.call_args_list},{'/','/etc','/etc/systemd','/etc/systemd/system','/dev'})

    def test_unreviewed_mask_path_is_rejected_without_metadata_access(self):
        with patch.object(w.Path,'lstat',side_effect=AssertionError('Must not inspect an unapproved target')):
            for name in ('/etc/systemd/system/other.service','/var/www/oroconnect/null-link','/etc/systemd/system/subdir/multipathd.service'):
                self.assertFalse(w.reviewed_systemd_mask(Path(name),NULL))

    def test_other_external_target_is_rejected(self):
        self.assertFalse(w.reviewed_systemd_mask(MASK,Path('/etc/shadow')))

    def test_non_root_link_owner_is_rejected(self):
        with fixture(link=metadata(st_uid=1000)),self.assertRaisesRegex(w.Stop,'REVIEWED_SYSTEMD_MASK_CUSTODY_REQUIRED'):
            w.reviewed_systemd_mask(MASK,NULL)

    def test_non_root_link_group_is_rejected(self):
        with fixture(link=metadata(st_gid=33)),self.assertRaisesRegex(w.Stop,'REVIEWED_SYSTEMD_MASK_CUSTODY_REQUIRED'):
            w.reviewed_systemd_mask(MASK,NULL)

    def test_multiple_link_count_is_rejected(self):
        with fixture(link=metadata(st_nlink=2)),self.assertRaisesRegex(w.Stop,'REVIEWED_SYSTEMD_MASK_CUSTODY_REQUIRED'):
            w.reviewed_systemd_mask(MASK,NULL)

    def test_regular_file_cannot_masquerade_as_mask(self):
        with fixture(link=metadata(st_mode=stat.S_IFREG|0o644)),self.assertRaisesRegex(w.Stop,'REVIEWED_SYSTEMD_MASK_CUSTODY_REQUIRED'):
            w.reviewed_systemd_mask(MASK,NULL)

    def test_indirect_or_changed_literal_target_is_rejected(self):
        with fixture(literal='/some/other/link'),self.assertRaisesRegex(w.Stop,'REVIEWED_SYSTEMD_MASK_CUSTODY_REQUIRED'):
            w.reviewed_systemd_mask(MASK,NULL)

    def test_unsafe_or_noncanonical_parent_is_rejected(self):
        with fixture(parent_error=True),self.assertRaisesRegex(w.Stop,'ROOT_CANONICAL_CUSTODY_REQUIRED'):
            w.reviewed_systemd_mask(MASK,NULL)

    def test_null_must_be_exact_character_device(self):
        for mode in (stat.S_IFREG|0o666,stat.S_IFBLK|0o666,stat.S_IFCHR|0o644):
            with fixture(device=metadata(st_mode=mode)),self.assertRaisesRegex(w.Stop,'EXPECTED_NULL_DEVICE_CUSTODY_REQUIRED'):
                w.reviewed_systemd_mask(MASK,NULL)

    def test_null_owner_and_group_must_be_root(self):
        for changes in ({'st_uid':1000},{'st_gid':33}):
            with fixture(device=metadata(st_mode=stat.S_IFCHR|0o666,**changes)),self.assertRaisesRegex(w.Stop,'EXPECTED_NULL_DEVICE_CUSTODY_REQUIRED'):
                w.reviewed_systemd_mask(MASK,NULL)

    def test_other_character_device_major_or_minor_is_rejected(self):
        for major,minor in ((2,3),(1,5)):
            with fixture(major=major,minor=minor),self.assertRaisesRegex(w.Stop,'EXPECTED_NULL_DEVICE_CUSTODY_REQUIRED'):
                w.reviewed_systemd_mask(MASK,NULL)

    def test_null_symlink_alias_is_rejected(self):
        with fixture(resolver=lambda p:Path('/other/device') if p==NULL else p),self.assertRaisesRegex(w.Stop,'EXPECTED_NULL_DEVICE_CUSTODY_REQUIRED'):
            w.reviewed_systemd_mask(MASK,NULL)

    def test_archive_walk_accepts_only_reviewed_masks_and_keeps_other_external_gate(self):
        root=Path('/etc/systemd/system')
        for name,accepted in (('multipathd.service',True),('ModemManager',True),('unknown.service',False)):
            item=root/name
            with fixture(resolver=lambda p:NULL if p==item else p),patch.object(w,'ARCHIVE_PATHS',('etc/systemd/system',)),patch.object(w.Path,'is_dir',return_value=True),patch.object(w.Path,'is_symlink',return_value=True),patch.object(w.os,'walk',return_value=[(root,[],[name])]):
                if accepted:w.archive_scope()
                else:
                    with self.assertRaisesRegex(w.Stop,'EXTERNAL_BACKUP_SYMLINK_REVIEW_REQUIRED'):w.archive_scope()

    def test_failed_metadata_preflight_prevents_launch_and_hidden_input(self):
        with patch.object(w,'preflight',side_effect=w.Stop('EXTERNAL_BACKUP_SYMLINK_REVIEW_REQUIRED')),patch.object(w,'saved') as saved,patch.object(w,'phrase') as phrase:
            with self.assertRaisesRegex(w.Stop,'EXTERNAL_BACKUP_SYMLINK_REVIEW_REQUIRED'):w.launch('backup')
        saved.assert_not_called();phrase.assert_not_called()

    def test_actual_preflight_checks_archive_metadata_before_production_service_admission(self):
        with patch.object(w.sys,'platform','linux'),patch.object(w.os,'geteuid',return_value=0,create=True),patch.object(w.os,'uname',return_value=SimpleNamespace(nodename='srv2145834'),create=True),patch.object(w,'custody'),patch.object(w,'sha',side_effect=lambda p:w.PINS[p]),patch.object(w.Path,'is_file',return_value=True),patch.object(w.os,'access',return_value=True),patch.object(w,'memory',return_value=(5*w.GIB,0)),patch.object(w.os,'statvfs',return_value=SimpleNamespace(f_bavail=20*w.GIB,f_frsize=1),create=True),patch.object(w,'archive_scope',side_effect=w.Stop('EXTERNAL_BACKUP_SYMLINK_REVIEW_REQUIRED')),patch.object(w,'services') as services:
            with self.assertRaisesRegex(w.Stop,'EXTERNAL_BACKUP_SYMLINK_REVIEW_REQUIRED'):w.preflight()
        services.assert_not_called()

    def test_archive_command_never_dereferences_masks_or_adds_dev_null_contents(self):
        calls=[]
        with patch.object(w,'archive_scope'),patch.object(w,'schema',return_value='FICTIONAL_SCHEMA'),patch.object(w,'pipeline',side_effect=lambda stages,*args,**kwargs:calls.append(stages)),patch.object(w,'sha',return_value='FICTIONAL_CIPHERTEXT_HASH'),patch.object(w.Path,'stat',return_value=SimpleNamespace(st_size=64)):
            w.backup(bytearray(b'FICTIONAL_RECOVERY_PHRASE'))
        tar=next(stages[0] for stages in calls if stages[0][0]=='/usr/bin/tar' and '-czf' in stages[0])
        self.assertNotIn('--dereference',tar);self.assertNotIn('-h',tar);self.assertNotIn('/dev/null',tar)
        self.assertIn('etc/systemd/system',tar)

if __name__=='__main__':unittest.main()
