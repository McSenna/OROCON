"""Observed systemd layout as synthetic metadata; no real chown or VPS calls."""
from pathlib import Path,PurePosixPath
from types import SimpleNamespace
from unittest.mock import patch
from contextlib import ExitStack
import hashlib,importlib.util,json,stat,subprocess,sys,unittest

ROOT=Path(__file__).resolve().parents[2]
REVIEW=ROOT/'docs/verification/linux-native-runtime-custody-fix-20261207-r3'
HERE=REVIEW/'source/tools/linux-native'
def module(name):
    spec=importlib.util.spec_from_file_location('runtime_fix_'+name,HERE/(name+'.py'))
    value=importlib.util.module_from_spec(spec);spec.loader.exec_module(value);return value
c=module('common');owner=module('owner');guard=module('guard');plan=c.load('plan')
LAB='b1ad07d9a91d2c54' # Fictional fixture uses only prior public diagnostic ID.
PHYSICAL=plan.runtime(LAB);ALIAS=plan.runtime_alias(LAB);UID=GID=64858


def meta(mode,uid=0,gid=0,inode=10):
    return SimpleNamespace(st_mode=mode,st_uid=uid,st_gid=gid,st_nlink=1,st_dev=44,st_ino=inode)


class FakePath:
    entries={};links={};resolved={};accesses=[]
    def __init__(self,path):self.value=PurePosixPath(str(path))
    def __str__(self):return str(self.value)
    def __eq__(self,other):return isinstance(other,FakePath)and self.value==other.value
    def __hash__(self):return hash(self.value)
    def __truediv__(self,other):return type(self)(self.value/other)
    @property
    def name(self):return self.value.name
    @property
    def parent(self):return type(self)(self.value.parent)
    def lstat(self):
        self.accesses.append(str(self))
        if str(self)not in self.entries:raise FileNotFoundError()
        return self.entries[str(self)]
    def resolve(self,strict=False):return type(self)(self.resolved.get(str(self),str(self)))
    def exists(self):
        return str(self)in self.entries and (not self.is_symlink()or self.resolved.get(str(self))in self.entries)
    def is_symlink(self):return str(self)in self.entries and stat.S_ISLNK(self.entries[str(self)].st_mode)


class RuntimeCustodyTests(unittest.TestCase):
    def setUp(self):
        FakePath.entries={'/run':meta(stat.S_IFDIR|0o755),'/run/private':meta(stat.S_IFDIR|0o700),
            ALIAS:meta(stat.S_IFLNK|0o777),PHYSICAL:meta(stat.S_IFDIR|0o700,UID,GID,12345)}
        FakePath.links={ALIAS:PHYSICAL};FakePath.resolved={ALIAS:PHYSICAL};FakePath.accesses=[]
        self.stack=ExitStack();self.addCleanup(self.stack.close)
        self.stack.enter_context(patch.object(c,'Path',FakePath))
        self.readlink=self.stack.enter_context(patch.object(c.os,'readlink',side_effect=lambda p:FakePath.links[str(p)]))

    def check(self,host=True,uid=UID,gid=GID):return c.runtime_custody(FakePath(PHYSICAL),uid,gid,host=host)

    def test_observed_root_symlink_0777_and_owned_physical_directory_0700_pass(self):
        proof=self.check()
        self.assertEqual(proof['runtime'],PHYSICAL)
        self.assertEqual(proof['runtime_alias'],ALIAS)
        self.assertEqual((proof['uid'],proof['gid'],proof['mode']),(64858,64858,'0700'))

    def test_exact_relative_systemd_alias_passes(self):
        FakePath.links[ALIAS]='private/'+PurePosixPath(PHYSICAL).name
        self.check()

    def test_unexpected_targets_traversal_and_sibling_names_rejected(self):
        for target in ('/etc/mysql','/run/private/other','../private/'+PurePosixPath(PHYSICAL).name,PHYSICAL+'-other'):
            FakePath.links[ALIAS]=target
            with self.subTest(target=target),self.assertRaisesRegex(RuntimeError,'ALIAS_TARGET_STOP'):self.check()

    def test_alias_resolution_mismatch_rejected(self):
        FakePath.resolved[ALIAS]='/run/private/other'
        with self.assertRaisesRegex(RuntimeError,'ALIAS_TARGET_STOP'):self.check()

    def test_nonroot_or_group_owned_alias_rejected(self):
        for uid,gid in ((UID,0),(0,GID)):
            FakePath.entries[ALIAS]=meta(stat.S_IFLNK|0o777,uid,gid)
            with self.assertRaisesRegex(RuntimeError,'ALIAS_CUSTODY_STOP'):self.check()

    def test_nonsymlink_or_multilink_alias_rejected(self):
        FakePath.entries[ALIAS]=meta(stat.S_IFDIR|0o700)
        with self.assertRaisesRegex(RuntimeError,'ALIAS_CUSTODY_STOP'):self.check()
        FakePath.entries[ALIAS]=meta(stat.S_IFLNK|0o777);FakePath.entries[ALIAS].st_nlink=2
        with self.assertRaisesRegex(RuntimeError,'ALIAS_CUSTODY_STOP'):self.check()

    def test_physical_directory_wrong_uid_or_gid_rejected(self):
        for uid,gid in ((0,GID),(UID,0),(65534,GID)):
            FakePath.entries[PHYSICAL]=meta(stat.S_IFDIR|0o700,uid,gid)
            with self.assertRaisesRegex(RuntimeError,'DIRECTORY_OWNER_STOP'):self.check()

    def test_physical_directory_loose_permissions_or_special_bits_rejected(self):
        for mode in (0o755,0o750,0o777,0o4700):
            FakePath.entries[PHYSICAL]=meta(stat.S_IFDIR|mode,UID,GID)
            with self.assertRaisesRegex(RuntimeError,'DIRECTORY_MODE_STOP'):self.check()

    def test_physical_symlink_or_other_file_type_rejected(self):
        for kind in (stat.S_IFLNK,stat.S_IFREG):
            FakePath.entries[PHYSICAL]=meta(kind|0o700,UID,GID)
            with self.assertRaisesRegex(RuntimeError,'CANONICAL_DIRECTORY_STOP'):self.check()

    def test_physical_resolution_mismatch_rejected(self):
        FakePath.resolved[PHYSICAL]='/run/private/other'
        with self.assertRaisesRegex(RuntimeError,'CANONICAL_DIRECTORY_STOP'):self.check()

    def test_host_private_parent_must_remain_root_0700(self):
        FakePath.entries['/run/private']=meta(stat.S_IFDIR|0o755)
        with self.assertRaisesRegex(RuntimeError,'HOST_PARENT_MODE_STOP'):self.check()
        # systemd's root-controlled unit-namespace tmpfs is deliberately traversable.
        self.check(host=False)

    def test_writable_unowned_or_redirected_parents_rejected(self):
        for entry in (meta(stat.S_IFDIR|0o777),meta(stat.S_IFDIR|0o700,UID,GID)):
            FakePath.entries['/run/private']=entry
            with self.assertRaisesRegex(RuntimeError,'PARENT_CUSTODY_STOP'):self.check()
        FakePath.entries['/run/private']=meta(stat.S_IFDIR|0o700)
        FakePath.resolved['/run/private']='/other'
        with self.assertRaisesRegex(RuntimeError,'PARENT_CUSTODY_STOP'):self.check()

    def test_payload_alias_wrong_prefix_and_invalid_token_rejected(self):
        for path in (ALIAS,PHYSICAL.replace('-r3-','-r2-'),PHYSICAL[:-1],PHYSICAL.upper()):
            with self.assertRaisesRegex(RuntimeError,'LAYOUT_STOP'):c.runtime_custody(FakePath(path),UID,GID,host=True)

    def test_existing_physical_or_dangling_alias_reserves_attempt(self):
        with self.assertRaisesRegex(RuntimeError,'RUNTIME_TARGET_EXISTS'):c.runtime_unused(FakePath(PHYSICAL))
        del FakePath.entries[PHYSICAL]
        with self.assertRaisesRegex(RuntimeError,'RUNTIME_TARGET_EXISTS'):c.runtime_unused(FakePath(PHYSICAL))
        del FakePath.entries[ALIAS]
        c.runtime_unused(FakePath(PHYSICAL))

    def descriptor_mocks(self,changed=False):
        events=[]
        for name,value in [('O_DIRECTORY',0x10000),('O_NOFOLLOW',0x20000),('O_CLOEXEC',0x40000)]:
            self.stack.enter_context(patch.object(c.os,name,value,create=True))
        def open_(path,flags):events.append(('open',str(path),flags));return 41
        def fstat(fd):
            s=FakePath.entries[PHYSICAL]
            return meta(s.st_mode,s.st_uid,s.st_gid,s.st_ino+1)if changed else s
        def chown(fd,uid,gid):
            events.append(('chown',uid,gid));s=FakePath.entries[PHYSICAL];s.st_uid=uid;s.st_gid=gid
        def chmod(fd,mode):events.append(('chmod',mode));FakePath.entries[PHYSICAL].st_mode=stat.S_IFDIR|mode
        for name,fn in [('open',open_),('fstat',fstat),('fchown',chown),('fchmod',chmod),('close',lambda fd:events.append(('close',fd)))]:
            self.stack.enter_context(patch.object(c.os,name,side_effect=fn,create=True))
        return events

    def test_descriptor_handoff_secures_only_bound_physical_directory(self):
        events=self.descriptor_mocks()
        proof=c.secure_runtime(FakePath(PHYSICAL),UID,GID)
        self.assertEqual((proof['uid'],proof['gid']),(0,0))
        self.assertEqual(events[0][1],PHYSICAL)
        self.assertEqual(events[0][2]&(0x10000|0x20000|0x40000),0x70000)
        self.assertEqual([e[0]for e in events],['open','chown','chmod','close'])

    def test_descriptor_inode_swap_stops_without_chown_or_chmod(self):
        events=self.descriptor_mocks(changed=True)
        with self.assertRaisesRegex(RuntimeError,'DESCRIPTOR_CUSTODY_STOP'):c.secure_runtime(FakePath(PHYSICAL),UID,GID)
        self.assertEqual([e[0]for e in events],['open','close'])

    def test_historical_runtime_cannot_be_secured_or_opened(self):
        with patch.object(c.os,'open')as open_:
            with self.assertRaisesRegex(RuntimeError,'LAYOUT_STOP'):
                c.secure_runtime(FakePath(PHYSICAL.replace('-r3-','-r2-')),UID,GID)
            open_.assert_not_called()

    def test_new_custody_error_codes_survive_sanitized_reporting(self):
        for code in ('RUNTIME_ALIAS_TARGET_STOP','RUNTIME_DIRECTORY_OWNER_STOP','RUNTIME_DIRECTORY_MODE_STOP'):
            self.assertEqual(c.failure(RuntimeError(code))['safe_reason'],code)
            with patch.object(guard,'c',c):self.assertEqual(guard.safe_reason(RuntimeError(code)),code)
        with patch.object(guard,'c',c):self.assertEqual(guard.safe_reason(RuntimeError('FICTIONAL_SECRET')),'UNRECOGNIZED_FAILURE_REDACTED')


class IntegrationContractTests(unittest.TestCase):
    def test_all_consumers_use_canonical_private_root_and_short_unix_socket(self):
        root=plan.runtime('a'*16);alias=plan.runtime_alias('a'*16)
        self.assertTrue(root.startswith('/run/private/'))
        props=plan.properties('a'*16)
        self.assertIn('WorkingDirectory='+root,props)
        self.assertIn('RuntimeDirectory='+PurePosixPath(root).name,props)
        self.assertIn('RuntimeDirectoryPreserve=yes',props)
        cfg=plan.configuration('a'*16,'b'*64,'c'*64,'d'*64,'/usr/share/fonts/test.ttf','e'*64)
        self.assertEqual(cfg['private_root'],root);self.assertEqual(cfg['private_datadir'],root+'/data')
        self.assertIn('--datadir='+root+'/data',plan.daemon('a'*16))
        self.assertIn('--defaults-file='+root+'/stop.ini',plan.shutdown('a'*16))
        self.assertNotEqual(alias,root);self.assertLess(len((root+'/database.sock').encode()),108)

    def test_no_resource_security_or_preservation_properties_weakened(self):
        old_spec=importlib.util.spec_from_file_location('r2_plan',ROOT/'docs/verification/linux-native-campaign-correction-20261207-r2/source/tools/native_linux_plan.py')
        old=importlib.util.module_from_spec(old_spec);old_spec.loader.exec_module(old)
        keep=lambda values:[v for v in values if not v.startswith(('WorkingDirectory=','RuntimeDirectory='))]
        self.assertEqual(keep(old.properties('a'*16)),keep(plan.properties('a'*16)))
        self.assertEqual((plan.MIN_AVAILABLE,plan.RESERVE,plan.MEMORY_MAX),(4*c.GIB,2*c.GIB,2*c.GIB))

    def test_dynamic_username_fits_existing_account_policy_without_relaxation(self):
        name=plan.UNIT.removesuffix('.service')
        self.assertLessEqual(len(name),31)
        self.assertEqual(plan.account(name),name)

    def test_handoff_generation_and_members_guards_precede_mutation(self):
        state={'InvocationID':'a'*32,'MainPID':'12'}
        with patch.object(owner.c,'unit_state',return_value=state),patch.object(owner,'members',return_value=[12,13]),\
            patch.object(owner.c,'secure_runtime')as secure:
            with self.assertRaisesRegex(RuntimeError,'OWNED_CHILD_CLOSURE'):owner.handoff('a'*32,Path(PHYSICAL))
            secure.assert_not_called()

    def test_handoff_root_receipt_precedes_signal_and_binds_inode(self):
        events=[];state={'InvocationID':'a'*32,'MainPID':'12'}
        identity={'uid':UID,'gid':GID,'argv':[str(owner.c.ROOT/'tools/linux-native/guard.py')]}
        proof={'runtime_alias':ALIAS,'device':44,'inode':12345}
        def receipt(path,data):
            self.assertEqual((data['device'],data['inode']),(44,12345));events.append('receipt')
        with patch.object(owner.c,'unit_state',return_value=state),patch.object(owner,'members',return_value=[12]),\
            patch.object(owner.c,'proc_identity',return_value=identity),patch.object(owner.c,'secure_runtime',side_effect=lambda *args:(events.append('secure')or proof)),\
            patch.object(owner.c,'exclusive',side_effect=receipt),patch.object(owner,'signal_own',side_effect=lambda *args:events.append('ack')):
            owner.handoff('a'*32,Path(PHYSICAL))
        self.assertEqual(events,['secure','receipt','ack'])

    def test_backend_and_all_1176_other_source_files_unchanged(self):
        original={name:pin for pin,name in (row.split('  ',1)for row in(REVIEW/'BASE-LINUX-SHA256SUMS.txt').read_text().splitlines())}
        changed=[]
        for row in(REVIEW/'LINUX-SHA256SUMS.txt').read_text().splitlines():
            pin,name=row.split('  ',1)
            self.assertEqual(hashlib.sha256((REVIEW/'source'/name).read_bytes()).hexdigest(),pin)
            if pin!=original[name]:changed.append(name)
        self.assertEqual(len(original),1180);self.assertEqual(len(changed),4)
        self.assertFalse(any(name.startswith('backend/')for name in changed))

    def test_exact_isolated_entrypoints_on_windows_do_not_start_services(self):
        if sys.platform=='linux':self.skipTest('Windows negative admission only')
        for name in ('owner','guard','driver'):
            run=subprocess.run([sys.executable,'-I','-S','-B',str(HERE/(name+'.py'))],capture_output=True,text=True,timeout=15)
            self.assertEqual(run.returncode,1,run.stdout+run.stderr)
            self.assertNotIn('PASS',run.stdout)


if __name__=='__main__':unittest.main(verbosity=2)
