"""Offline synthetic credential regression; records no real key and sends nothing."""
from pathlib import Path
import hashlib,json,subprocess
B=Path(__file__).resolve().parents[1];O=B/'docs/verification/textbee-current-key-format-20261211-r1';O.mkdir(exist_ok=False)
rows=[]
for name,expected in [('textbee-current-key-format.tests.ps1',41),('textbee-current-private.tests.ps1',8)]:
 path=B/'tools/tests'/name
 quote=lambda value:"'"+str(value).replace("'","''")+"'"
 command="$oroTokens=$null;$oroErrors=$null;$oroAst=[Management.Automation.Language.Parser]::ParseFile("+quote(path)+",[ref]$oroTokens,[ref]$oroErrors);if($oroErrors.Count){throw 'TEST_SOURCE_SYNTAX_REQUIRED'};& ([ScriptBlock]::Create($oroAst.Extent.Text)) -SourceRoot "+quote(B)
 run=subprocess.run(['powershell.exe','-NoProfile','-NonInteractive','-Command',command],cwd=B,capture_output=True,text=True,timeout=60,creationflags=subprocess.CREATE_NO_WINDOW)
 (O/(name+'.log')).write_text(run.stdout+run.stderr,encoding='utf-8');receipt=None
 for line in run.stdout.splitlines():
  try:value=json.loads(line)
  except ValueError:continue
  if isinstance(value,dict):receipt=value
 ok=run.returncode==0 and receipt and receipt.get('status')=='PASS' and receipt.get('checks')==expected and receipt.get('network_requests')==0 and receipt.get('sms_sent')==0
 row={'test':name,'status':'PASS' if ok else 'FAIL_PRESERVE','exit_code':run.returncode,'receipt':receipt};rows.append(row);print(json.dumps(row),flush=True)
 if not ok:break
files=['tools/textbee-current-private.ps1','tools/tests/textbee-current-key-format.tests.ps1','tools/tests/textbee-current-private.tests.ps1']
r={'status':'PASS' if len(rows)==2 and all(row['status']=='PASS' for row in rows) else 'FAIL_PRESERVE','tests':rows,'checks':sum(row['receipt']['checks']for row in rows if row['status']=='PASS'),
 'source_sha256':{name:hashlib.sha256((B/name).read_bytes()).hexdigest() for name in files},'current_generator_format':'txb_ followed by32 case-sensitive ASCII alphanumerics;36 total characters',
 'primary_sources':['https://raw.githubusercontent.com/textbee/textbee/main/api/src/auth/auth.service.ts','https://textbee.dev/docs/getting-started/api-keys'],
 'real_credential_read':False,'real_private_store_performed':False,'live_authentication':'PENDING_PRIVATE_OWNER_INPUT','provider_requests':0,'sms_sent':0,'keys_revoked':0,'production_changed':False}
(O/'RESULT.json').write_text(json.dumps(r,indent=2)+'\n',encoding='utf-8');raise SystemExit(0 if r['status']=='PASS' else 1)
