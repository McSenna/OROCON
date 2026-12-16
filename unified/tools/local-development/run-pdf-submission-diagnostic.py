from pathlib import Path
import importlib.util,json,os,subprocess
B=Path(__file__).resolve().parents[2];T=Path(__file__).parent
spec=importlib.util.spec_from_file_location('local_private',T/'local-test-access.py');h=importlib.util.module_from_spec(spec);spec.loader.exec_module(h);root,_,_=h.context()
env=dict(os.environ);env['OROCONNECT_UNIFIED_CONFIG']=str(root/'configuration.json');r=subprocess.run(['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql',str(T/'diagnose-document-pdf-submission.php')],env=env,capture_output=True,timeout=10,creationflags=subprocess.CREATE_NO_WINDOW);assert r.returncode==0;v=json.loads(r.stdout);out=B/'docs/verification/document-pdf-20261210-r1/INITIAL-MOBILE-SUBMISSION-DIAGNOSTIC.json';assert not out.exists();out.write_text(json.dumps(v,indent=2)+'\n');print(json.dumps(v))
