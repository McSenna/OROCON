"""Offline structural/process regression. No native MariaDB or Linux PASS claim."""
from pathlib import Path
import ast,hashlib,hmac,json,os,runpy,subprocess,sys,unittest
import sqlite3

HERE=Path(__file__).resolve().parent
class Review(unittest.TestCase):
    def setUp(self):
        self.w=runpy.run_path(str(HERE/'worker.py'),run_name='offline_migration_review')
    def test_exact_python_flags_and_compilation(self):
        self.assertTrue(sys.flags.isolated and sys.flags.no_site and sys.flags.dont_write_bytecode)
        for name in('worker.py','prepare_commands.py','offline_review.py'):ast.parse((HERE/name).read_bytes())
    def test_exact_statement_and_packet_integrity(self):
        raw=(HERE/'MIGRATIONS.json').read_bytes();p=json.loads(raw)
        self.assertEqual(hashlib.sha256(raw).hexdigest(),self.w['PACKET_PIN'])
        self.assertEqual(len(p['statements']),34);self.assertEqual(len(p['new_tables']),16)
        self.assertEqual(p['seed_operations'],0);self.assertEqual(p['historical_row_rewrites'],0)
        for i,s in enumerate(p['statements'],1):
            self.assertEqual(s['ordinal'],i);self.assertEqual(hashlib.sha256(s['sql'].encode()).hexdigest(),s['sha256'])
            self.assertRegex(s['sql'],r'^(CREATE TABLE|CREATE TRIGGER|CREATE (?:UNIQUE )?INDEX|ALTER TABLE)\b')
        self.assertEqual(sum(s['sql'].startswith('ALTER TABLE')for s in p['statements']),2)
        triggers=[s['sql']for s in p['statements']if s['sql'].startswith('CREATE TRIGGER')]
        self.assertEqual(len(triggers),12);self.assertTrue(all('FOR EACH ROW' in s for s in triggers))
        self.assertTrue(any('BEGIN' in s and 'END' in s for s in triggers))
    def test_actual_client_delimiter_capacity_without_database(self):
        # --help exits without authentication, networking or any DB connection.
        client='C:/xampp/mysql/bin/mysql.exe' if os.name=='nt' else '/usr/bin/mariadb'
        if not Path(client).is_file():self.skipTest('Existing client unavailable; no install attempted')
        old='ORO_DDL_'+hashlib.sha256(b'FICTIONAL').hexdigest()[:24]
        short='ORO_'+hashlib.sha256(b'FICTIONAL').hexdigest()[:8]
        def observed(delimiter):
            p=subprocess.run([client,'--no-defaults','--delimiter='+delimiter,'--help'],capture_output=True,text=True,timeout=10,check=True)
            return next(line.split()[1]for line in p.stdout.splitlines()if line.startswith('delimiter '))
        self.assertEqual(len(old),32);self.assertEqual(observed(old),old[:15])
        self.assertEqual(observed(short),short)
    def test_all_exact_sql_bodies_are_retained_with_bounded_terminators(self):
        p=json.loads((HERE/'MIGRATIONS.json').read_bytes())
        for step in p['statements']:
            payload=self.w['statement_input'](step).decode('utf-8')
            setup,body=payload.split('\nDELIMITER ',1)
            delimiter,framed=body.split('\n',1)
            self.assertLessEqual(len(delimiter.encode('ascii')),15)
            self.assertEqual(framed,step['sql']+'\n'+delimiter+'\n')
            self.assertNotIn(delimiter,step['sql'])
            self.assertIn('STRICT_ALL_TABLES',setup)
            self.assertIn('foreign_key_checks=1',setup)
            self.assertIn('check_constraint_checks=1',setup)
            self.assertEqual(hashlib.sha256(step['sql'].encode()).hexdigest(),step['sha256'])
    def test_delimiter_collision_rejected_without_executing_sql(self):
        with self.assertRaisesRegex(RuntimeError,'MIGRATION_DELIMITER_COLLISION'):
            self.w['statement_input']({'sha256':'a'*64,'sql':"SELECT 'ORO_aaaaaaaa';"})
    def test_verified_native_supervisor_reuse_and_production_exclusion(self):
        raw=(HERE.parent/'production-recovery-r5/worker.py').read_bytes()
        self.assertEqual(hashlib.sha256(raw).hexdigest(),self.w['LIBRARY_PIN'])
        self.w['load_library'].__globals__['trusted']=lambda *_:raw
        lib=self.w['load_library']()
        self.assertEqual(lib['ROOT'],self.w['ROOT']);self.assertIn('migration',lib['restore'].__code__.co_names)
        self.assertEqual(lib['restore'].__code__.co_filename,'PINNED_SUCCESSFUL_R5_SUPERVISOR')
        self.assertIn('-20261208-r3.service',lib['resource_sample'].__code__.co_consts)
        original=getattr(os,'sched_getaffinity',None)
        try:
            os.sched_getaffinity=lambda _: {0}
            props=lib['properties']('restore')
        finally:
            if original is None:del os.sched_getaffinity
            else:os.sched_getaffinity=original
        for v in('CPUQuota=100%','MemoryMax=2G','MemorySwapMax=0','IPAddressDeny=any','RestrictAddressFamilies=AF_UNIX'):
            self.assertIn(v,props)
        self.assertTrue(any('InaccessiblePaths=' in v and '/var/lib/mysql' in v and '/etc/oroconnect' in v for v in props))
        self.assertTrue(any(v.startswith('TemporaryFileSystem=')and 'size=1280M' in v for v in props))
    def test_source_mutation_fails_before_execution(self):
        raw=(HERE.parent/'production-recovery-r5/worker.py').read_bytes()+b'\n'
        self.w['load_library'].__globals__['trusted']=lambda *_:raw
        with self.assertRaisesRegex(RuntimeError,'SUCCESSFUL_R5_SOURCE_PIN_REQUIRED'):self.w['load_library']()
    def test_identifiers_cannot_inject_sql(self):
        for v in('users; DROP TABLE users','users`','../users','users users'):
            with self.assertRaises(RuntimeError):self.w['quote'](v)
        self.assertEqual(self.w['quote']('document_requests'),'`document_requests`')
    def test_zero_and_positive_epochs_are_preserved(self):
        with sqlite3.connect(':memory:')as db:
            db.executescript('CREATE TABLE users(auth_version INTEGER); INSERT INTO users VALUES(0),(0),(1),(9);')
            before=db.execute('SELECT auth_version FROM users').fetchall();queries=[]
            def query(sql):
                queries.append(sql)
                if 'information_schema' in sql:return ['bigint(20) unsigned\tNO']
                return [str(db.execute(sql).fetchone()[0])]
            self.w['validate_auth_versions'](query,RuntimeError)
            self.assertEqual(db.execute('SELECT auth_version FROM users').fetchall(),before)
            self.assertTrue(all(sql.startswith('SELECT ')for sql in queries))
    def test_null_or_negative_epochs_rejected_without_rewrite(self):
        for value in(None,-1):
            with self.subTest(value=value),sqlite3.connect(':memory:')as db:
                db.execute('CREATE TABLE users(auth_version INTEGER)');db.execute('INSERT INTO users VALUES(?)',(value,))
                def query(sql):
                    if 'information_schema' in sql:return ['bigint(20) unsigned\tNO']
                    return [str(db.execute(sql).fetchone()[0])]
                with self.assertRaisesRegex(RuntimeError,'EXISTING_AUTH_VERSION_INVALID_NO_REWRITE'):
                    self.w['validate_auth_versions'](query,RuntimeError)
                self.assertEqual(db.execute('SELECT auth_version FROM users').fetchone()[0],value)
    def test_incompatible_auth_schema_fails_before_data_query(self):
        for definition in('bigint(20) unsigned\tYES','bigint(20)\tNO','varchar(20)\tNO','int(10) unsigned\tNO'):
            calls=[]
            def query(sql):calls.append(sql);return [definition]
            with self.assertRaisesRegex(RuntimeError,'EXISTING_AUTH_VERSION_SCHEMA_INCOMPATIBLE_NO_REWRITE'):
                self.w['validate_auth_versions'](query,RuntimeError)
            self.assertEqual(len(calls),1)
    def test_migration_sql_and_authentication_helper_unchanged(self):
        prior=HERE.parent/'production-migration-rehearsal-r2'
        self.assertEqual((HERE/'MIGRATIONS.json').read_bytes(),(prior/'MIGRATIONS.json').read_bytes())
        self.assertNotIn('UPDATE users', (HERE/'MIGRATIONS.json').read_text())
    @unittest.skipIf(os.name=='nt','Linux selector pipe streaming requires native rehearsal; not claimed on Windows')
    def test_streamed_row_seal_detects_content_and_order_changes(self):
        key=b'FICTIONAL EPHEMERAL TEST KEY ONLY'
        def seal(payload):
            lib={'client':lambda _: [sys.executable,'-I','-S','-B','-c',f'import sys;sys.stdout.buffer.write({payload!r})'],'Stop':RuntimeError}
            return self.w['row_seal'](lib,'FICTIONAL_PRIVATE_SOCKET','users',['id','email'],['id'],key)
        original=b'31\t46494354494F4E414C\n32\t4E4F4E5245534944454E54\n'
        rows,digest=seal(original)
        self.assertEqual(rows,2);self.assertEqual(digest,hmac.new(key,original,'sha256').digest())
        self.assertEqual(seal(original),(rows,digest))
        self.assertNotEqual(seal(original.replace(b'31',b'33',1))[1],digest)
        self.assertNotEqual(seal(b'32\t4E4F4E5245534944454E54\n31\t46494354494F4E414C\n')[1],digest)
    def test_invalid_mode_cannot_launch_backup_or_deployment(self):
        r=subprocess.run([sys.executable,'-I','-S','-B',str(HERE/'worker.py'),'--launch-backup'],capture_output=True,text=True,timeout=5)
        self.assertEqual(r.returncode,1);self.assertIn('MIGRATION_REHEARSAL_ONLY_NO_PRODUCTION_EXECUTION',r.stdout)
    def test_readable_bash_and_embedded_python(self):
        for p in sorted(HERE.glob('*.COMMAND.txt')):
            r=subprocess.run(['C:/Program Files/Git/bin/bash.exe','-n',str(p)],capture_output=True,timeout=10)
            self.assertEqual(r.returncode,0,p.name)
        stage=(HERE/'00-STAGE.READABLE.COMMAND.txt').read_text()
        script=stage.split(" -c '\n",1)[1].split("\n'\nthen",1)[0]
        ast.parse(script)
        readback=(HERE/'03-READBACK.COMMAND.txt').read_text().split("<<'ORO_MIGRATION_READBACK'\n",1)[1].split('\nORO_MIGRATION_READBACK',1)[0]
        ast.parse(readback)

if __name__=='__main__':unittest.main()
