"""Prepare a reviewed handoff from the offline sandbox to the actual lab owner.

Only this private fictional session receives that owner's access. No Everyone
grant,firewall change,service installation,database reset or production access.
"""
from pathlib import Path
import hashlib,json,os,re,subprocess,sys,time
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210';STATE=D/'LOCAL-SERVICES.json'
assert len(sys.argv)==3 and sys.argv[1]=='--prepare'and re.fullmatch(r'S-1-5-21-(?:\d+-){2}\d+-\d+',sys.argv[2])
sid=sys.argv[2];state=json.loads(STATE.read_text());root=Path(state['private_root'])
assert state['status']=='LOCAL_SERVICES_READY_FOR_USER_INSPECTION'and state['production']=='R11_PRESERVED'
assert root.parent==Path(os.environ['TEMP'])and re.fullmatch(r'oroconnect-unified-local-[a-f0-9]{16}',root.name)and root.resolve()==root and not root.is_junction()
c=json.loads((root/'configuration.json').read_text());assert c['environment']=='isolated-development'and c['production_enabled']is False and c['provider_dispatch_enabled']is False and c['mail_transport']=='fake'and c['db_port']==33975
request=D/'WINDOWS-OWNER-NETWORK-REQUEST.json';assert not request.exists(),'PRESERVE_OWNER_HANDOFF_REQUEST'
attempt=root/('network-rebind-owner-'+time.strftime('%Y%m%dT%H%M%SZ',time.gmtime()));assert not attempt.exists();attempt.mkdir()
(attempt/'before-configuration.json').write_bytes((root/'configuration.json').read_bytes());(attempt/'before-state.json').write_text(json.dumps(state,indent=2)+'\n');(attempt/'before-qr.svg').write_bytes((D/'EXPO-GO-QR.svg').read_bytes())
env=dict(os.environ,ORO_HANDOFF_ROOT=str(root))
p=subprocess.run(['powershell.exe','-NoProfile','-Command','(Get-Acl -LiteralPath $env:ORO_HANDOFF_ROOT).Sddl'],env=env,capture_output=True,timeout=15)
assert p.returncode==0,'PRIVATE_ACL_BACKUP_REQUIRED';(attempt/'before-root-acl.sddl').write_bytes(p.stdout)
# The original sandbox identity remains authorized. Add only the verified regular
# owner,so their browser helpers and user-context services can use this test lab.
p=subprocess.run(['icacls',str(root),'/grant:r','*'+sid+':(OI)(CI)F'],capture_output=True,timeout=20,creationflags=subprocess.CREATE_NO_WINDOW)
(attempt/'owner-acl-grant.log').write_bytes(p.stdout+p.stderr);assert p.returncode==0,'EXPLICIT_PRIVATE_OWNER_GRANT_FAILED'
assert not(root/'STOP').exists();(root/'STOP').write_text('EXPLICIT_OWNER_NETWORK_HANDOFF_PRESERVE_FICTIONAL_DATABASE')
end=time.monotonic()+45
while time.monotonic()<end:
 closed=json.loads(STATE.read_text())
 if closed['status']=='LOCAL_SERVICES_CLOSED_PRESERVE':break
 time.sleep(.25)
else:raise RuntimeError('OWNED_SESSION_CLOSURE_UNCONFIRMED_NO_LAUNCH')
assert closed['private_root']==str(root)
(root/'STOP').unlink()
request_value=dict(status='EXPLICIT_OWNER_NETWORK_LAUNCH_READY',private_root=str(root),attempt=str(attempt),
 owner_sid_sha256=hashlib.sha256(sid.encode()).hexdigest(),expires_at=int(time.time())+1200,
 source_sha256={name:hashlib.sha256((B/name).read_bytes()).hexdigest()for name in ['tools/local-development/session.py','tools/local-development/user-network-launch.py','tools/local-development/network.py','tools/local-development/metro-network-scope.cjs','tools/local-development/launch.py']},
 configuration_sha256=hashlib.sha256((root/'configuration.json').read_bytes()).hexdigest(),production_changed=False,new_eas_builds=0)
request.write_text(json.dumps(request_value,indent=2)+'\n')
print(json.dumps(dict(status=request_value['status'],private_owner_access_granted=True,original_sandbox_access_preserved=True,owned_session_closed=True,database_and_accounts_preserved=True,firewall_changed=False,production_changed=False,new_eas_builds=0)))
