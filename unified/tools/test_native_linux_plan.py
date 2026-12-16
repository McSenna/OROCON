"""Pure synthetic command/config tests; never imports a launcher or connects SQL."""
from pathlib import Path
import importlib.util,unittest

spec=importlib.util.spec_from_file_location('linux_plan',Path(__file__).with_name('native_linux_plan.py'))
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
LAB='a'*16;PIN='b'*64;SECRET='c'*64

class LinuxPlanTests(unittest.TestCase):
    def test_fixed_single_unit_and_resource_namespace_guards(self):
        argv=m.unit_command(LAB,PIN);p=m.properties(LAB)
        for required in ['DynamicUser=yes','PrivateNetwork=yes','ProtectHome=yes','ProtectSystem=strict',
            'CPUQuota=100%','CPUAffinity=0','MemoryMax=2G','MemorySwapMax=0','SendSIGKILL=no',
            'Restart=no','RuntimeDirectoryPreserve=yes']:
            self.assertIn(required,p)
        self.assertIn('--unit='+m.UNIT,argv);self.assertIn('-I',argv);self.assertIn('-S',argv);self.assertIn('-B',argv)
        self.assertEqual(m.MIN_AVAILABLE,4*1024**3);self.assertEqual(m.RESERVE,2*1024**3)
        self.assertLessEqual(m.TESTING_SECONDS+m.CLEANUP_SECONDS,m.RUNTIME_SECONDS)

    def test_private_daemon_no_host_defaults_or_live_ports(self):
        argv=m.daemon(LAB)
        self.assertEqual(argv[:2],['/usr/sbin/mariadbd','--no-defaults'])
        self.assertIn('--datadir='+m.runtime(LAB)+'/data',argv)
        self.assertIn('--port=33965',argv);self.assertIn('--bind-address=127.0.0.1',argv)
        for bad in ['--skip-grant-tables','--port=3306','--bind-address=0.0.0.0']:
            self.assertNotIn(bad,argv)

    def test_socket_only_bootstrap_same_unprivileged_identity(self):
        init=m.initialize(LAB,'oroconnect-unified-acceptance')
        self.assertEqual(init[1],'--no-defaults');self.assertIn('--skip-networking',init)
        self.assertIn('--auth-root-authentication-method=socket',init)
        client=m.bootstrap_client(LAB,'oroconnect-unified-acceptance')
        self.assertEqual(client[1],'--no-defaults');self.assertIn('--protocol=socket',client)
        for account in ['root','mysql','www-data','name;injection','']:
            with self.assertRaises(ValueError):m.initialize(LAB,account)

    def test_sql_only_new_owned_schema_no_secrets_on_argv(self):
        sql=m.provisioning_sql(LAB,SECRET,PIN)
        self.assertIn('GRANT ALL ON oroconnect_defense2_unified_'+LAB+'.*',sql)
        self.assertNotIn('GRANT ALL ON *.*',sql)
        self.assertIn('GRANT SHUTDOWN ON *.*',sql)
        for argv in [m.daemon(LAB),m.bootstrap_client(LAB,'oroconnect-unified-acceptance'),m.shutdown(LAB)]:
            self.assertNotIn(SECRET,' '.join(argv))
        with self.assertRaises(ValueError):m.provisioning_sql(LAB,"bad'password",PIN)

    def test_shutdown_uses_exact_private_defaults_first(self):
        self.assertEqual(m.shutdown(LAB),['/usr/bin/mariadb-admin','--defaults-file='+m.runtime(LAB)+'/stop.ini','shutdown'])

    def test_php_modules_bound_and_ordered_with_security_flags(self):
        flags=m.php_flags('/usr/lib/php/20230831',['mysqlnd','pdo','pdo_mysql','fileinfo'],LAB)
        self.assertEqual(flags[0],'-n');self.assertIn('extension=/usr/lib/php/20230831/fileinfo.so',flags)
        self.assertIn('memory_limit=128M',flags);self.assertIn('allow_url_fopen=0',flags)
        for directory,modules in [('/etc',['fileinfo']),('/usr/lib/php/20230831',['pdo_mysql','pdo']),('/usr/lib/php/20230831',['unknown'])]:
            with self.assertRaises(ValueError):m.php_flags(directory,modules,LAB)

    def test_configuration_exact_existing_contract_fake_only(self):
        c=m.configuration(LAB,SECRET,PIN,PIN,'/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',PIN)
        self.assertEqual(c['mail_transport'],'fake');self.assertFalse(c['production_enabled'])
        self.assertFalse(c['provider_dispatch_enabled']);self.assertFalse(c['synthetic_approval']['enabled'])
        self.assertEqual(c['db_port'],33965);self.assertEqual(c['db_host'],'127.0.0.1')
        self.assertTrue(c['private_datadir'].startswith(c['private_root']+'/'))
        with self.assertRaises(ValueError):m.configuration(LAB,SECRET,PIN,PIN,'/etc/private',PIN)

    def test_environment_has_no_inherited_provider_credentials(self):
        env=m.application_environment(LAB,PIN)
        self.assertNotIn('OROCONNECT_GENUINE_TRIAL_ENABLED',env)
        self.assertNotIn('OROCONNECT_LINUX_ACCEPTANCE_PROFILE',env)
        self.assertFalse(any(k.startswith('AWS_')for k in env))
        self.assertNotIn('OROCONNECT_UNIFIED_NATIVE_SETUP',m.application_environment(LAB))

    def test_ids_and_pins_cannot_inject_paths_or_shell(self):
        for value in ['../escape','A'*16,'a'*15,'a'*16+';']:
            with self.assertRaises(ValueError):m.runtime(value)
        with self.assertRaises(ValueError):m.source('0'*63)

if __name__=='__main__':unittest.main(verbosity=2)
