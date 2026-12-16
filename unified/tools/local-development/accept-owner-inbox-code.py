"""Hidden stdin handoff; never an argument, source constant or printed code."""
from pathlib import Path
import getpass,importlib.util,json,re,sys
T=Path(__file__).parent
spec=importlib.util.spec_from_file_location('private_local',T/'local-test-access.py');h=importlib.util.module_from_spec(spec);spec.loader.exec_module(h);root,_,_=h.context()
target=root/'genuine-registration-mail-r1/OWNER-INBOX-CODE.PRIVATE.txt'
assert not target.exists()
value=getpass.getpass('Registration code: ')if sys.stdin.isatty()else sys.stdin.readline().strip()
assert re.fullmatch('[0-9]{6}',value)
with target.open('xb')as f:f.write(value.encode('ascii'));f.flush()
h.private_acl(target);value=None
print(json.dumps({'status':'OWNER_INBOX_CODE_STORED_PRIVATELY','code_printed':False}))
