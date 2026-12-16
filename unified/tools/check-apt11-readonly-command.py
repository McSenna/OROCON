from pathlib import Path
import ast,hashlib,json,subprocess
B=Path(__file__).resolve().parents[1];p=B/'tools/PRODUCTION-APT11.READONLY.COMMAND.txt'
raw=p.read_text(encoding='utf-8');python=raw.split("<<'ORO_EXISTING_APT11_READ_ONLY'\n",1)[1].split('\nORO_EXISTING_APT11_READ_ONLY\n',1)[0]
tree=ast.parse(python);php=next(ast.literal_eval(n.value)for n in tree.body if isinstance(n,ast.Assign)and any(isinstance(t,ast.Name)and t.id=='php'for t in n.targets))
D=B/'docs/verification/mobile-v14-20261210';out=D/'APT11-READER-PHP-SYNTAX.php';assert not out.exists();out.write_text(php,encoding='utf-8')
r=subprocess.run(['C:/xampp/php/php.exe','-n','-l',str(out)],capture_output=True,text=True,timeout=15)
assert r.returncode==0
report={'status':'READONLY_APT11_COMMAND_PYTHON_AND_PHP_SYNTAX_PASS','sha256':hashlib.sha256(p.read_bytes()).hexdigest(),'production_executed':False,'database_connections':0,'limits':'Static syntax only; production schema and record checks still require root execution'}
(D/'APT11-READER-CHECK.json').write_text(json.dumps(report,indent=2)+'\n');print(json.dumps(report))
