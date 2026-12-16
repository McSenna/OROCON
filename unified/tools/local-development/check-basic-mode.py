from pathlib import Path
import importlib.util,os,subprocess
T=Path(__file__).parent;spec=importlib.util.spec_from_file_location('private_local',T/'local-test-access.py');helper=importlib.util.module_from_spec(spec);spec.loader.exec_module(helper);root,_,_=helper.context()
env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','AWS_','EXPO_PUBLIC_','EAS_','VITE_'))};env['OROCONNECT_UNIFIED_CONFIG']=str(root/'configuration.json')
p=subprocess.run(['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql','-d','extension=mbstring',str(T/'check-basic-mode.php')],env=env,capture_output=True,timeout=15,creationflags=subprocess.CREATE_NO_WINDOW)
print(p.stdout.decode());raise SystemExit(p.returncode)
