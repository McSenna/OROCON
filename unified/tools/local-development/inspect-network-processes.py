"""Read the owned server token metadata;never print account SID values."""
from pathlib import Path
import ctypes,json
from ctypes import wintypes
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210';O=D/'REGULAR-OWNER-NETWORK-PROCESS-READONLY.json';assert not O.exists()
s=json.loads((D/'LOCAL-SERVICES.json').read_text())
k=ctypes.WinDLL('kernel32',use_last_error=True);a=ctypes.WinDLL('advapi32',use_last_error=True)
k.OpenProcess.argtypes=[wintypes.DWORD,wintypes.BOOL,wintypes.DWORD];k.OpenProcess.restype=wintypes.HANDLE;k.CloseHandle.argtypes=[wintypes.HANDLE]
a.OpenProcessToken.argtypes=[wintypes.HANDLE,wintypes.DWORD,ctypes.POINTER(wintypes.HANDLE)];a.GetTokenInformation.argtypes=[wintypes.HANDLE,ctypes.c_int,ctypes.c_void_p,wintypes.DWORD,ctypes.POINTER(wintypes.DWORD)]
records=[]
for item in s['processes']:
 if item['service']not in ['expo','api-lan']:continue
 h=k.OpenProcess(0x1000,False,item['pid']);token=wintypes.HANDLE();row=dict(service=item['service'],pid=item['pid'])
 if not h or not a.OpenProcessToken(h,8,ctypes.byref(token)):row['token_query_error']=ctypes.get_last_error()
 else:
  for label,kind in [('restricted_sid_count',11),('has_restrictions',21),('is_app_container',29)]:
   size=wintypes.DWORD();a.GetTokenInformation(token,kind,None,0,ctypes.byref(size));buf=ctypes.create_string_buffer(size.value)
   if a.GetTokenInformation(token,kind,buf,size,ctypes.byref(size)):row[label]=ctypes.cast(buf,ctypes.POINTER(wintypes.DWORD)).contents.value
   else:row[label+'_error']=ctypes.get_last_error()
  k.CloseHandle(token)
 if h:k.CloseHandle(h)
 records.append(row)
report=dict(status='REGULAR_OWNER_SERVER_TOKEN_READ_ONLY',processes=records,
 prior_offline_context_observation=dict(source='Earlier read-only token inspection of original api-lan2944 and expo10568',restricted_sid_count=5,has_restrictions=1,is_app_container=0),
 sid_values_printed=False,phone_connectivity_proven=False,configuration_changed=False,production_changed=False)
O.write_text(json.dumps(report,indent=2)+'\n');print(json.dumps(report))
