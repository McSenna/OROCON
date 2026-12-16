from pathlib import Path
import importlib.util,json,os,subprocess
B=Path(__file__).resolve().parents[2]
def load(n,p):
 s=importlib.util.spec_from_file_location(n,p);m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m
a=load('local_private',B/'tools/local-development/local-test-access.py');r,_,_=a.context();f=load('local_flags',B/'tools/local-development/launch.py')
env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','AWS_','EAS_','EXPO_'))};env.update(OROCONNECT_UNIFIED_CONFIG=str(r/'configuration.json'),OROCONNECT_LOCAL_PHOTO_TRIGGER_CORRECTION='1')
p=subprocess.run([str(f.PHP),*f.phpflags(r),str(Path(__file__).with_name('update-local-photo-retention-trigger.php'))],env=env,capture_output=True,timeout=20)
(r/'manual-photo-local/TRIGGER-CORRECTION.PRIVATE.log').write_bytes(p.stdout+p.stderr)
print(p.stdout.decode()if p.returncode==0 else'LOCAL_PHOTO_TRIGGER_CORRECTION_STOP_PRESERVE');raise SystemExit(p.returncode)
