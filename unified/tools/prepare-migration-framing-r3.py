"""Prepare a fresh reviewed packet locally; never executes staging or MariaDB."""
from pathlib import Path
import difflib, hashlib, json, subprocess, sys

BASE=Path(__file__).resolve().parent
OLD=BASE/'production-migration-rehearsal-r2'
NEW=BASE/'production-migration-rehearsal-r3'
assert hashlib.sha256((OLD/'REVIEW-SHA256SUMS.txt').read_bytes()).hexdigest()=='6bdaeeab84d7865a0ced9b58fc48bcb8ad19c1167dce06d3c2de3d3a18cbc6f3'
for line in (OLD/'REVIEW-SHA256SUMS.txt').read_text().splitlines():
    pin,name=line.split('  ',1)
    assert hashlib.sha256((OLD/name).read_bytes()).hexdigest()==pin,name
NEW.mkdir()
for name in ('MIGRATIONS.json','R5-RECOVERY-EVIDENCE.json','prepare_commands.py','offline_review.py','RUN-SHEET.txt'):
    data=(OLD/name).read_text(encoding='utf-8').replace('20261208-r2','20261208-r3')
    if name in ('MIGRATIONS.json','R5-RECOVERY-EVIDENCE.json'):
        (NEW/name).write_bytes((OLD/name).read_bytes())
    else:
        with (NEW/name).open('w',encoding='utf-8',newline='\n')as f:f.write(data)
old=(OLD/'worker.py').read_text(encoding='utf-8')
new=old.replace('20261208-r2','20261208-r3')
anchor='\ndef migrate(lib,socket):\n'
assert new.count(anchor)==1
new=new.replace(anchor,'''
def statement_input(step):
    # MariaDB 10.11 client/mysql.cc stores delimiter in char[16], including NUL.
    # Do not let the client truncate our terminator into executable suffix text.
    delimiter='ORO_'+step['sha256'][:8]
    if not 1<=len(delimiter.encode('ascii'))<=15:
        raise RuntimeError('MIGRATION_CLIENT_DELIMITER_LENGTH_REQUIRED')
    if delimiter in step['sql']:
        raise RuntimeError('MIGRATION_DELIMITER_COLLISION')
    setup="SET SESSION sql_mode='STRICT_ALL_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'; SET SESSION foreign_key_checks=1; SET SESSION check_constraint_checks=1;\\n"
    return (setup+'DELIMITER '+delimiter+'\\n'+step['sql']+'\\n'+delimiter+'\\n').encode('utf-8')

def migrate(lib,socket):
''')
start=new.index("            delimiter='ORO_DDL_'")
end=new.index("            except Stop as e:",start)
new=new[:start]+'''            # Submit the unchanged complete body, including internal semicolons.
            payload=statement_input(step)
            try:lib['pipeline']([lib['client'](socket)+['--database=oro_live_v2']],input_bytes=payload,deadline=45)
'''+new[end:]
with (NEW/'worker.py').open('w',encoding='utf-8',newline='\n')as f:f.write(new)
with (NEW/'SOURCE.diff').open('w',encoding='utf-8',newline='\n')as f:
    f.writelines(difflib.unified_diff(old.splitlines(True),new.splitlines(True),fromfile='consumed-r2/worker.py',tofile='fresh-r3/worker.py'))
review=(NEW/'offline_review.py').read_text(encoding='utf-8')
review=review.replace("prior=HERE.parent/'production-migration-rehearsal-r1'","prior=HERE.parent/'production-migration-rehearsal-r2'")
anchor="    def test_verified_native_supervisor_reuse_and_production_exclusion(self):"
assert review.count(anchor)==1
review=review.replace(anchor,'''    def test_actual_client_delimiter_capacity_without_database(self):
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
            setup,body=payload.split('\\nDELIMITER ',1)
            delimiter,framed=body.split('\\n',1)
            self.assertLessEqual(len(delimiter.encode('ascii')),15)
            self.assertEqual(framed,step['sql']+'\\n'+delimiter+'\\n')
            self.assertNotIn(delimiter,step['sql'])
            self.assertIn('STRICT_ALL_TABLES',setup)
            self.assertIn('foreign_key_checks=1',setup)
            self.assertIn('check_constraint_checks=1',setup)
            self.assertEqual(hashlib.sha256(step['sql'].encode()).hexdigest(),step['sha256'])
    def test_delimiter_collision_rejected_without_executing_sql(self):
        with self.assertRaisesRegex(RuntimeError,'MIGRATION_DELIMITER_COLLISION'):
            self.w['statement_input']({'sha256':'a'*64,'sql':"SELECT 'ORO_aaaaaaaa';"})
'''+anchor)
with (NEW/'offline_review.py').open('w',encoding='utf-8',newline='\n')as f:f.write(review)
correction='''R3 CORRECTION: migration client framing only; all34 SQL statements unchanged.

Consumed R2 failed at migration step1 with client exit1 / server SQL1064.
Its delimiter ORO_DDL_ +24 digest characters is32 bytes. MariaDB 10.11
client/mysql.cc defines char delimiter[16] and strmake_buf truncates it to15.
The remaining17 terminator characters are parsed as further SQL. Therefore a
table may already have been created in the disposable snapshot before failure;
do not assume DDL was rolled back or retry R2. No production DDL occurred.
The owner reports worker/parent closed, private runtime empty, original R5
artifacts preserved and production service generations unchanged.

R3 uses ORO_ +8 digest characters (12 ASCII bytes), rejects delimiter collision,
and leaves the complete original CREATE TABLE/TRIGGER/INDEX/ALTER bodies intact.
All34 SQL hashes and packet SHA remain unchanged. No security check, resource
limit, account data, encrypted backup, production config or app code is changed.
No --force, ignored errors, trigger splitting or authentication rewrite added.
Fresh private attempt namespace only; consumed R1/R2 stay unchanged.

Primary source reviewed:
https://raw.githubusercontent.com/MariaDB/server/10.11/client/mysql.cc
delimiter[16] and com_delimiter strmake_buf confirm the capacity/truncation.
Existing Windows MariaDB10.4.32 client --no-defaults --delimiter=... --help
independently reproduced32-to15 truncation with no DB connection; this does not
claim successful execution of the SQL on MariaDB10.11. Actual native R3 is still
required to verify allDDL, old-row preservation and graceful unit closure.
'''
with (NEW/'CORRECTION.txt').open('w',encoding='utf-8',newline='\n')as f:f.write(correction)
run=(NEW/'RUN-SHEET.txt').read_text(encoding='utf-8')
run=run[run.index('OFFICIAL MIGRATION REHEARSAL'):]
with (NEW/'RUN-SHEET.txt').open('w',encoding='utf-8',newline='\n')as f:
    f.write('R3: bounded MariaDB client delimiter; see CORRECTION.txt. AllSQL unchanged.\nNo native attempt authorized by local preparation alone.\n\n'+run)
subprocess.run([sys.executable,'-I','-S','-B',str(NEW/'prepare_commands.py')],check=True)
print(json.dumps({'status':'FRESH_R3_PREPARED_NOT_EXECUTED','production_operations':0}))
