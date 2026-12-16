"""Select only the verified new local assets through the existing guarded local refresh."""
from pathlib import Path
import json
B=Path(__file__).resolve().parents[2];T=Path(__file__).parent;D=B/'docs/verification/local-development-20261210'
r=json.loads((D/'BASIC-REGISTRATION-COMPILE-RESOURCE-r7.json').read_bytes());assert r['status']=='PASS'
with(D/'LOCAL-FICTIONAL-IDENTITY-COMPILE-BOUND-r7.json').open('x')as f:json.dump(r,f,indent=2)
s=(T/'switch-admin-local-r3.py').read_text()
s=s.replace("assert sys.argv[1:]in [[],['--r4-layout'],['--r5-layout']]","assert sys.argv[1:]==['--r7-basic-manual']")
s=s.replace("revision='r5'if sys.argv[1:]==['--r5-layout']else'r4'if sys.argv[1:]else'r3'","revision='r7'")
s=s.replace("('R4'if revision=='r5'else'R3'if revision=='r4'else'R2')","'R5'")
with(T/'switch-admin-local-basic-r7.py').open('x',encoding='utf-8')as f:f.write(s)
print('LOCAL_BASIC_ADMIN_REFRESH_READY_PRESERVE_DATABASE_AND_ACCOUNTS')
