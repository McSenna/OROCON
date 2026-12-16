from pathlib import Path
import ast,hashlib,sys,unittest

HERE=Path(__file__).resolve().parent
ns={'__name__':'offline_website_review'}
exec(compile((HERE/'cutover-website-rewrite-r1.py').read_bytes(),'website_review','exec'),ns)
PUBLIC='/opt/oroconnect-official-release-20261209-r2/public'
FIXTURE=('<VirtualHost *:443>\n# BEGIN OROCONNECT_RELEASE_WINDOW\nRewriteEngine On\n'
    '<Directory "'+PUBLIC+'">\nOptions -Indexes -FollowSymLinks\nAllowOverride None\nRequire all granted\nRewriteEngine On\n'
    'RewriteRule ^ /index.html [END]\n</Directory>\n'
    '<Directory "/opt/oroconnect-official-release-20261209-r2/backend">\nOptions -Indexes -FollowSymLinks\nRequire all denied\n</Directory>\n'
    'SSLCertificateFile /etc/letsencrypt/live/oroconnect.tech/fullchain.pem\n</VirtualHost>\n').encode()

class Review(unittest.TestCase):
    def test_isolated_flags(self):self.assertTrue(sys.flags.isolated and sys.flags.no_site and sys.flags.dont_write_bytecode)
    def test_only_public_options_changes(self):
        corrected=ns['public_options'](FIXTURE,PUBLIC)
        self.assertEqual(corrected.count(b'+SymLinksIfOwnerMatch'),1)
        self.assertEqual(corrected.replace(b' -FollowSymLinks +SymLinksIfOwnerMatch\n',b' -FollowSymLinks\n'),FIXTURE)
        self.assertIn(b'backend">\nOptions -Indexes -FollowSymLinks\nRequire all denied',corrected)
    def test_unknown_public_path_rejected(self):
        with self.assertRaises(RuntimeError):ns['public_options'](FIXTURE,'/var/www/other')
    def test_duplicate_public_block_rejected(self):
        with self.assertRaises(RuntimeError):ns['public_options'](FIXTURE+FIXTURE,PUBLIC)
    def test_consumed_patch_rejected(self):
        with self.assertRaises(RuntimeError):ns['public_options'](ns['public_options'](FIXTURE,PUBLIC),PUBLIC)
    def test_pinned_unmodified_http_tail(self):
        raw=(HERE/'production-cutover-r1/control.py').read_bytes()
        self.assertEqual(hashlib.sha256(raw).hexdigest(),ns['CONTROL_PIN'])
        tree=ast.parse(raw);original=next(n for n in tree.body if isinstance(n,ast.FunctionDef) and n.name=='switch')
        tail=ns['approved_smoke_tail'](tree)
        self.assertEqual([ast.dump(n) for n in tail.body],[ast.dump(n) for n in original.body[-len(tail.body):]])
        for value in ('SWITCH-RESULT.json','KYC_RESTRICTION_NOT_OBSERVED','HTTPS_CSRF_BOOTSTRAP_UNCONFIRMED','/api/index.php/me'):
            self.assertIn(value,ast.unparse(tail))
        for value in ('install_runtime','MIGRATION-LAUNCH.json','SWITCH-ATTEMPT.json'):
            self.assertNotIn(value,ast.unparse(tail))
    def test_missing_tail_rejected(self):
        with self.assertRaises(RuntimeError):ns['approved_smoke_tail'](ast.parse('def switch(o,pin): pass'))
    def test_guarded_rollback_refuses_unknown_and_keeps_database(self):
        tree=ast.parse((HERE/'cutover-website-rewrite-r1.py').read_bytes())
        rollback=next(n for n in tree.body if isinstance(n,ast.FunctionDef) and n.name=='rollback')
        text=ast.unparse(rollback)
        self.assertIn('UNKNOWN_VHOST_EDIT_PRESERVE_NO_ROLLBACK',text)
        self.assertIn('POST_OPEN_ROLLBACK_REQUIRES_NEW_RECORD_RECONCILIATION',text)
        self.assertIn("c['rollback'](o)",text)
        self.assertNotIn('mariadb',text)

if __name__=='__main__':unittest.main()
