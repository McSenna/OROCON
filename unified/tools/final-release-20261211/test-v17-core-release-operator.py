"""Offline failure-path checks of the actual operator functions; no host access."""
from pathlib import Path
import hashlib,json,unittest

P=Path(__file__).with_name('v17-core-release-operator.py')
def load():
    ns={'__name__':'offline_only','__file__':str(P)}
    exec(compile(P.read_bytes(),str(P),'exec'),ns)
    return ns

class ReleaseSafety(unittest.TestCase):
    def fixture(self,current=('new','old')):
        ns=load();names=list(ns['OLD']);old={n:('old-'+n).encode()for n in names};new={n:('new-'+n).encode()for n in names}
        ns['OLD']={n:ns['sha'](v)for n,v in old.items()};ns['NEW']={n:ns['sha'](v)for n,v in new.items()}
        fs={n:({'new':new,'old':old}[v][n])for n,v in zip(names,current)};events=[]
        ns['paths']=lambda n:Path('/fictional-sites')/n
        def read(p,**kwargs):
            if str(p).endswith('.before'):return old[Path(p).name.removesuffix('.before')]
            return fs[Path(p).name]
        ns['read']=read
        def replace(n,raw,expected):
            self.assertEqual(ns['sha'](fs[n]),expected);fs[n]=raw;events.append('replace:'+n)
        ns['replace_vhost']=replace
        ns['configtest_reload']=lambda:events.append('syntax-and-reload')
        ns['verify_routes']=lambda pins:self.assertEqual({n:ns['sha'](v)for n,v in fs.items()},pins)
        ns['remove_owned_flag']=lambda name:events.append('remove:'+name)
        class Public:
            def request(self,path):events.append('https:'+path);return 200,b'fictional'
        ns['Client']=Public
        return ns,names,old,fs,events
    def test_partial_switch_restores_only_source_then_opens(self):
        ns,names,old,fs,events=self.fixture();ns['rollback']()
        self.assertEqual(fs,old)
        self.assertLess(events.index('syntax-and-reload'),events.index('remove:active'))
        self.assertEqual(sum(v.startswith('replace:')for v in events),1)
    def test_full_switch_restores_both_vhosts(self):
        ns,names,old,fs,events=self.fixture(('new','new'));ns['rollback']()
        self.assertEqual(fs,old);self.assertEqual(sum(v.startswith('replace:')for v in events),2)
    def test_unknown_route_keeps_gate_and_unknown_bytes(self):
        ns,names,old,fs,events=self.fixture();fs[names[0]]=b'unknown-third-party-change'
        with self.assertRaisesRegex(RuntimeError,'UNKNOWN_ROUTE'):ns['rollback']()
        self.assertEqual(fs[names[0]],b'unknown-third-party-change');self.assertEqual(events,[])
    def test_failed_reload_never_opens_gate(self):
        ns,names,old,fs,events=self.fixture()
        ns['configtest_reload']=lambda:(_ for _ in()).throw(RuntimeError('fixture configtest failed'))
        with self.assertRaises(RuntimeError):ns['rollback']()
        self.assertFalse(any(v.startswith('remove:')for v in events))
    def test_mismatched_route_refused_before_temporary_file(self):
        ns=load();ns['paths']=lambda n:Path('/fictional-not-created')/n
        ns['read']=lambda *a,**k:b'wrong-current-generation'
        with self.assertRaisesRegex(RuntimeError,'ROUTE_CHANGED_BEFORE_REPLACE'):
            ns['replace_vhost']('oroconnect.conf',b'fixture','0'*64)
    def login_fixture(self,otp='123456',kind='ADMIN',role='admin'):
        ns=load();calls=[];ns['private_input']=lambda _:otp
        class C:
            def api(self,route,label,expected=200,body=None):
                calls.append((route,label))
                if route=='login'and kind=='ADMIN':return {'data':{'pending_2fa':True}}
                return {'data':{'user':{'id':77,'role':role}}}
        return ns,C(),calls
    def test_normal_admin_otp_and_repeated_session_read(self):
        ns,c,calls=self.login_fixture()
        self.assertEqual(ns['login'](c,'ADMIN','fictional@example.invalid','fictional-password'),77)
        self.assertEqual([v[0]for v in calls],['login','admin/auth/verify-otp','me','me'])
    def test_bad_otp_format_does_not_send_verification(self):
        ns,c,calls=self.login_fixture(otp='invalid')
        with self.assertRaisesRegex(RuntimeError,'SIX_DIGIT'):ns['login'](c,'ADMIN','fictional@example.invalid','fictional-password')
        self.assertEqual(len(calls),1)
    def test_wrong_account_role_never_runs_privileged_smoke(self):
        ns,c,calls=self.login_fixture(kind='RESIDENT',role='admin')
        with self.assertRaisesRegex(RuntimeError,'EXPECTED_EXISTING_ACCOUNT_ROLE'):ns['login'](c,'RESIDENT','fictional@example.invalid','fictional-password')
        self.assertEqual([v[0]for v in calls],['login'])
    def test_operator_has_no_migration_runtime_write_or_publish(self):
        text=P.read_text()
        for forbidden in('ALTER TABLE','CREATE TABLE','DROP TABLE','INSERT INTO','--data-dir','gpg','OroConnect.apk','db_password'):
            self.assertNotIn(forbidden,text)
        self.assertIn("['/usr/bin/systemctl','reload','apache2.service']",text)
        self.assertNotIn("'restart'",text)
    def test_private_input_cannot_fall_back_to_echo(self):
        ns=load();module=ns['getpass'];events=[]
        def unavailable(_):
            ns['warnings'].warn('fictional hidden console unavailable',module.GetPassWarning)
            events.append('unsafe-fallback-reached')
        ns['getpass']=type('Fixture',(),{'GetPassWarning':module.GetPassWarning,'getpass':staticmethod(unavailable)})
        with self.assertRaises(module.GetPassWarning):ns['private_input']('fictional prompt')
        self.assertEqual(events,[])

if __name__=='__main__':
    suite=unittest.defaultTestLoader.loadTestsFromTestCase(ReleaseSafety)
    result=unittest.TextTestRunner(verbosity=0).run(suite)
    print(json.dumps(dict(status='PASS'if result.wasSuccessful()else'FAIL',tests=result.testsRun,
        fixture_scope='OFFLINE_FUNCTION_AND_FAILURE_PATH_ONLY',network_requests=0,production_changed=False)))
    raise SystemExit(0 if result.wasSuccessful()else 1)
