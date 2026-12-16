"""Private desktop access to dedicated fictional accounts and captured test OTPs.
No HTTP listener,clipboard export,authentication bypass,SQL or external request.
"""
from pathlib import Path
import ctypes,datetime,json,os,re,subprocess,sys
from ctypes import wintypes
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210'

def require(value,code):
 if not value:raise RuntimeError(code)
def file_bytes(path,limit):
 s=path.lstat();require(path.resolve()==path and not path.is_symlink() and not path.is_junction() and path.is_file() and s.st_nlink==1 and s.st_size<=limit,'PRIVATE_REGULAR_FILE_REQUIRED');return path.read_bytes()
def private_acl(path):
 require(os.name=='nt','WINDOWS_PRIVATE_CONTEXT_REQUIRED')
 a=ctypes.WinDLL('advapi32',use_last_error=True);k=ctypes.WinDLL('kernel32',use_last_error=True)
 a.GetNamedSecurityInfoW.argtypes=[wintypes.LPWSTR,wintypes.DWORD,wintypes.DWORD,ctypes.c_void_p,ctypes.c_void_p,ctypes.POINTER(ctypes.c_void_p),ctypes.c_void_p,ctypes.POINTER(ctypes.c_void_p)]
 a.GetNamedSecurityInfoW.restype=wintypes.DWORD;a.GetAce.argtypes=[ctypes.c_void_p,wintypes.DWORD,ctypes.POINTER(ctypes.c_void_p)];a.GetAce.restype=wintypes.BOOL
 a.GetAclInformation.argtypes=[ctypes.c_void_p,ctypes.c_void_p,wintypes.DWORD,ctypes.c_int];a.GetAclInformation.restype=wintypes.BOOL
 a.ConvertSidToStringSidW.argtypes=[ctypes.c_void_p,ctypes.POINTER(wintypes.LPWSTR)];a.ConvertSidToStringSidW.restype=wintypes.BOOL
 k.LocalFree.argtypes=[ctypes.c_void_p];k.LocalFree.restype=ctypes.c_void_p
 acl=ctypes.c_void_p();descriptor=ctypes.c_void_p()
 require(a.GetNamedSecurityInfoW(str(path),1,4,None,None,ctypes.byref(acl),None,ctypes.byref(descriptor))==0 and acl.value,'PRIVATE_DACL_REQUIRED')
 try:
  info=(wintypes.DWORD*3)();require(a.GetAclInformation(acl,info,ctypes.sizeof(info),2),'PRIVATE_DACL_REQUIRED')
  for i in range(info[0]):
   ace=ctypes.c_void_p();require(a.GetAce(acl,i,ctypes.byref(ace)),'PRIVATE_ACE_REQUIRED');kind=ctypes.c_ubyte.from_address(ace.value).value
   require(kind in [0,1],'PRIVATE_STANDARD_ACE_REQUIRED')
   if kind==0:
    sid=wintypes.LPWSTR();require(a.ConvertSidToStringSidW(ace.value+8,ctypes.byref(sid)),'PRIVATE_SID_REQUIRED')
    try:require(sid.value not in ['S-1-1-0','S-1-5-11','S-1-5-32-545','S-1-5-32-546'],'BROAD_PRIVATE_ACCESS_REFUSED')
    finally:k.LocalFree(ctypes.cast(sid,ctypes.c_void_p))
 finally:k.LocalFree(descriptor)

def context():
 state=json.loads((D/'LOCAL-SERVICES.json').read_text());root=Path(state['private_root'])
 require(root.parent==Path(os.environ['TEMP']) and re.fullmatch(r'oroconnect-unified-local-[a-f0-9]{16}',root.name) and root.resolve()==root and not root.is_junction(),'PRIVATE_ROOT_REQUIRED')
 private_acl(root)
 c=json.loads(file_bytes(root/'configuration.json',16384))
 require(c['environment']=='isolated-development' and c['production_enabled']is False and c['provider_dispatch_enabled']is False and c['mail_transport']=='fake' and c['db_host']=='127.0.0.1' and c['db_port']==33975 and re.fullmatch(r'oroconnect_defense2_unified_[a-f0-9]{16}',c['db_name']) and Path(c['private_root'])==root,'FICTIONAL_LOCAL_CONTEXT_REQUIRED')
 accounts=json.loads(file_bytes(root/'accounts.json',8192));private_acl(root/'accounts.json')
 for role in ['admin','resident']:
  v=accounts[role];require(v['email']==role+'@fixture.invalid' and isinstance(v['password'],str) and len(v['password'])>=24 and isinstance(v['id'],int) and v['id']>0,'DEDICATED_FICTIONAL_ACCOUNT_REQUIRED')
 require(accounts['admin']['password']!=accounts['resident']['password'],'DISTINCT_PASSWORDS_REQUIRED')
 inbox=root/'inbox';require(inbox.is_dir() and inbox.resolve()==inbox and not inbox.is_junction(),'PRIVATE_INBOX_REQUIRED');private_acl(inbox)
 return root,accounts,state

def main():
 require(sys.argv[1:] in [[],['--validate']] or len(sys.argv)==3 and sys.argv[1]=='--inbox','EXPLICIT_LOCAL_ACCESS_MODE_REQUIRED')
 root,accounts,state=context()
 if sys.argv[1:]==['--validate']:
  print(json.dumps({'status':'PRIVATE_LOCAL_TEST_ACCESS_VALIDATED','accounts':2,'passwords_distinct':True,'broad_acl_grants':False,'credentials_printed':False,'production_changed':False}));return
 if sys.argv[1:]:
  recipient=sys.argv[2].strip().lower();require(re.fullmatch(r'[a-z0-9._+-]+@fixture\.invalid',recipient),'FICTIONAL_RECIPIENT_REQUIRED')
  lines=['OROCONNECT PRIVATE LOCAL EMAIL - FICTIONAL ONLY','Recipient: '+recipient,'Newest first. Use only your latest request. Normal expiry/attempt limits apply.','']
  for file in sorted((root/'inbox').glob('*.json'),key=lambda p:p.stat().st_mtime,reverse=True)[:100]:
   body=json.loads(file_bytes(file,4096))
   if body.get('email')==recipient and re.fullmatch('[0-9]{6}',str(body.get('code',''))):lines.append(datetime.datetime.fromtimestamp(file.stat().st_mtime).strftime('%Y-%m-%d %H:%M:%S')+' | '+body['code'])
  name='LOCAL-INBOX-VIEW.PRIVATE.txt'
 else:
  lines=['OROCONNECT PRIVATE LOCAL TEST ACCOUNTS','FICTIONAL ONLY - Never use on oroconnect.tech.','Admin web: http://127.0.0.1:33940/login','Local API: http://127.0.0.1:33939/api/index.php','']
  for role in ['admin','resident']:
   account=accounts[role];lines += [role.upper(),'Email: '+account['email'],'Password: '+account['password'],'']
  lines += ['Sign in normally. Admin login still requires a captured local OTP.','Run this helper with --inbox admin@fixture.invalid after requesting the code.','For registration use a unique @fixture.invalid address and --inbox that address.','Resident screens require the local mobile client; web portal is administrator-only.','Native Android startup and physical mobile acceptance remain pending.','No real email,identity evidence,payments or official documents.']
  name='LOCAL-TEST-ACCESS.PRIVATE.txt'
 target=root/name
 if target.exists():file_bytes(target,32768);private_acl(target)
 target.write_text('\n'.join(lines)+'\n',encoding='utf-8');private_acl(target)
 subprocess.Popen([str(Path(os.environ['SystemRoot'])/'System32/notepad.exe'),str(target)],creationflags=subprocess.CREATE_NO_WINDOW,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
 print(json.dumps({'status':'PRIVATE_LOCAL_ACCESS_OPENED_IN_NOTEPAD','credentials_printed':False,'clipboard_writes':0,'production_changed':False}))
if __name__=='__main__':
 try:main()
 except Exception as e:print(json.dumps({'status':'PRIVATE_ACCESS_STOP','code':str(e)if re.fullmatch('[A-Z_]+',str(e))else'PRIVATE_ACCESS_UNAVAILABLE_NO_SECRET_OUTPUT','credentials_printed':False}));raise SystemExit(1)
