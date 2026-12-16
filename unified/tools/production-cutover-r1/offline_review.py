"""Test actual release transformations under -I -S -B; never contacts a server."""
from pathlib import Path
import ast,hashlib,json,sys,unittest
ROOT=Path(__file__).resolve().parent
def load(name):
    ns={'__name__':'offline_reviewed_module','__file__':str(ROOT/name)}
    exec(compile((ROOT/name).read_bytes(),name,'exec'),ns);return ns
class ReleaseSafety(unittest.TestCase):
    def setUp(self):self.o=load('release_ops.py')
    def fixture(self,secure=True):
        port='443'if secure else'80';api='/var/www/oroconnect/backend-next/index.php'if secure else'/home/oroconnect/oroconnect/backend/index.php'
        return '<VirtualHost *:'+port+'>\nServerName oroconnect.tech\nDocumentRoot /var/www/oroconnect/public\nAlias /api/index.php '+api+'\nSSLCertificateFile /etc/letsencrypt/live/oroconnect.tech/fullchain.pem\nHeader always set X-Content-Type-Options nosniff\n</VirtualHost>\n'
    def environment(self):return {'OROCONNECT_UNIFIED_CONFIG':'/var/lib/oroconnect/release-20261208-r1/runtime.json','OROCONNECT_UNIFIED_CONFIG_SHA256':'a'*64,'OROCONNECT_RELEASE_APPROVAL_SHA256':'b'*64,'OROCONNECT_RELEASE_EXECUTION_ENABLED':'1','OROCONNECT_LOCAL_APPLICATION_ENABLED':'1'}
    def test_exact_invocation(self):self.assertTrue(sys.flags.isolated and sys.flags.no_site and sys.flags.dont_write_bytecode)
    def test_maintenance_does_not_switch_routes(self):
        before=self.fixture();after=self.o['maintenance_text'](before)
        self.assertIn('DocumentRoot /var/www/oroconnect/public',after);self.assertIn('backend-next/index.php',after)
        self.assertIn('RewriteCond %{REMOTE_ADDR} !^127\\.0\\.0\\.1$ [OR]',after)
        self.assertIn('loopback-tests !-f',after);self.assertIn('[R=503,L]',after)
    def test_duplicate_window_rejected(self):
        with self.assertRaises(self.o['Stop']):self.o['maintenance_text'](self.o['maintenance_text'](self.fixture()))
    def test_two_vhost_scopes_rejected(self):
        with self.assertRaises(self.o['Stop']):self.o['maintenance_text'](self.fixture()+self.fixture())
    def test_active_https_switch_preserves_tls_and_security(self):
        result=self.o['active_text'](self.o['maintenance_text'](self.fixture()),self.environment())
        self.assertIn('SSLCertificateFile /etc/letsencrypt/live/oroconnect.tech/fullchain.pem',result)
        self.assertIn('Header always set X-Content-Type-Options nosniff',result)
        self.assertIn('/backend/unified-router.php',result);self.assertIn('Require all denied',result)
        self.assertIn('<Files "unified-router.php">\nRequire all granted',result)
        self.assertIn('OROCONNECT_CORE_VHOST '+hashlib.sha256(b'oroconnect-core-release:oro_live_v2:https://oroconnect.tech').hexdigest(),result)
    def test_http_old_alias_switches_to_same_router(self):
        result=self.o['active_text'](self.o['maintenance_text'](self.fixture(False)),self.environment())
        self.assertNotIn('/home/oroconnect/oroconnect/backend/index.php',result)
    def test_unrecognized_docroot_denied(self):
        with self.assertRaises(self.o['Stop']):self.o['active_text'](self.fixture().replace('/var/www/oroconnect/public','/other'),self.environment())
    def test_unrecognized_alias_denied(self):
        with self.assertRaises(self.o['Stop']):self.o['active_text'](self.fixture().replace('backend-next/index.php','unknown/index.php'),self.environment())
    def test_duplicate_alias_denied(self):
        with self.assertRaises(self.o['Stop']):self.o['active_text'](self.fixture().replace('</VirtualHost>','Alias /api/index.php /var/www/oroconnect/backend-next/index.php\n</VirtualHost>'),self.environment())
    def test_config_injection_denied(self):
        env=self.environment();env['OROCONNECT_UNIFIED_CONFIG']='x\nRequire all granted'
        with self.assertRaises(self.o['Stop']):self.o['active_text'](self.fixture(),env)
    def test_extra_environment_denied(self):
        env=self.environment();env['OROCONNECT_TEST_DB_NAME']='wrong'
        with self.assertRaises(self.o['Stop']):self.o['active_text'](self.fixture(),env)
    def test_backup_does_not_offer_restore(self):
        module=load('final_backup_worker.py');self.assertIn('FINAL_BACKUP_ONLY_NO_RESTORE_OR_DEPLOY',(ROOT/'final_backup_worker.py').read_text())
        self.assertEqual(module['PIN'],'e91d0ade4df16ff632c5556fe7b8f272316854f40d75f2b8760c55249399ac36')
    def test_migration_reuses_passed_delimiter_and_auth_logic(self):
        ns=load('migration_worker.py');self.assertEqual(ns['R3'].name,'worker.py')
        raw=(ROOT.parent/'production-migration-rehearsal-r3/worker.py').read_bytes()
        self.assertEqual(hashlib.sha256(raw).hexdigest(),'7197d0be418e342eaea448c98687da7baba6158e9c2942358954bfcb95691746')
        approved={'__name__':'offline_passed_migration'};exec(compile(raw,'PINNED_R3','exec'),approved)
        packet=json.loads((ROOT.parent/'production-migration-rehearsal-r3/MIGRATIONS.json').read_bytes())
        for step in packet['statements']:
            payload=approved['statement_input'](step);self.assertIn(step['sql'].encode(),payload)
            self.assertLessEqual(len(payload.split(b'DELIMITER ')[1].split(b'\n')[0]),15)
    def test_modules_import_without_io_or_execution(self):
        for name in ('control.py','migration_worker.py','final_backup_worker.py'):
            ast.parse((ROOT/name).read_bytes());load(name)
    def test_rollback_refuses_after_open_attempt(self):
        calls=[];o=dict(self.o);o['ROOT']=Path('/not-used')
        module=load('control.py');previous=module['os'].path.lexists;module['os'].path.lexists=lambda _:True
        try:
            with self.assertRaises(self.o['Stop']):module['rollback'](o)
        finally:module['os'].path.lexists=previous
        self.assertEqual(calls,[])
    def test_partial_switch_rollback_preserves_schema_and_closed_gate(self):
        module=load('control.py');o=dict(self.o);events=[]
        originals={'oroconnect.conf':self.fixture(False),'oroconnect-ssl.conf':self.fixture()}
        hashes={n:hashlib.sha256(v.encode()).hexdigest()for n,v in originals.items()}
        maintenance={n:self.o['maintenance_text'](v).encode()for n,v in originals.items()}
        newer={n:self.o['active_text'](v.decode(),self.environment()).encode()for n,v in maintenance.items()}
        current={'oroconnect.conf':newer['oroconnect.conf'],'oroconnect-ssl.conf':maintenance['oroconnect-ssl.conf']}
        o['VHOSTS']=hashes;o['record']=lambda name,value:events.append((name,value))
        o['vhost_path']=lambda name:Path('/fixture')/name
        def trusted(path,*args,**kw):
            name=Path(path).name
            raw=originals[name[:-7]].encode()if name.endswith('.before')else current[name]if name in current else b'closed\n'
            if kw.get('pin'):self.assertEqual(hashlib.sha256(raw).hexdigest(),kw['pin'])
            return raw
        o['trusted']=trusted
        def atomic(name,raw,pin):
            self.assertEqual(hashlib.sha256(current[name]).hexdigest(),pin);current[name]=raw;events.append(('atomic',name))
        o['atomic_vhost']=atomic
        o['read']=lambda name:{'new_vhost_hashes':{n:hashlib.sha256(v).hexdigest()for n,v in newer.items()}}if name=='SWITCH-CONFIGURATION.json'else{'maintenance_vhost_hashes':{n:hashlib.sha256(v).hexdigest()for n,v in maintenance.items()}}
        for name in ('configtest','reload_apache','gate_closed'):o[name]=lambda name=name:events.append((name,True))
        previous=module['os'].path.lexists;module['os'].path.lexists=lambda p:Path(p).name=='SWITCH-CONFIGURATION.json'
        try:module['rollback'](o)
        finally:module['os'].path.lexists=previous
        self.assertEqual(current,maintenance)
        receipt=events[-1][1];self.assertIs(receipt['database_restored'],False)
        self.assertIs(receipt['additive_schema_preserved'],True);self.assertIs(receipt['requires_compatibility_review_before_reopening'],True)
if __name__=='__main__':
    result=unittest.TextTestRunner(verbosity=1).run(unittest.defaultTestLoader.loadTestsFromTestCase(ReleaseSafety))
    print(json.dumps({'status':'CUTOVER_OFFLINE_REVIEW_PASS'if result.wasSuccessful()else'CUTOVER_OFFLINE_REVIEW_FAIL','tests':result.testsRun,'production_connections':0,'models_executed':0,'services_started':False}))
    raise SystemExit(0 if result.wasSuccessful()else 1)
