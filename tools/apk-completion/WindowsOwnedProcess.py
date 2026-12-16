"""Read identity/generation of one explicitly selected owned Windows process.
No enumeration, remote access, credential reading, memory modification or stop."""
import ctypes
from ctypes import wintypes as w
def identity(pid):
    k=ctypes.WinDLL('kernel32',use_last_error=True);n=ctypes.WinDLL('ntdll')
    k.OpenProcess.argtypes=[w.DWORD,w.BOOL,w.DWORD];k.OpenProcess.restype=w.HANDLE
    k.CloseHandle.argtypes=[w.HANDLE];k.QueryFullProcessImageNameW.argtypes=[w.HANDLE,w.DWORD,w.LPWSTR,ctypes.POINTER(w.DWORD)]
    k.GetExitCodeProcess.argtypes=[w.HANDLE,ctypes.POINTER(w.DWORD)]
    k.GetProcessTimes.argtypes=[w.HANDLE,ctypes.POINTER(w.FILETIME),ctypes.POINTER(w.FILETIME),ctypes.POINTER(w.FILETIME),ctypes.POINTER(w.FILETIME)]
    n.NtQueryInformationProcess.argtypes=[w.HANDLE,w.ULONG,ctypes.c_void_p,w.ULONG,ctypes.POINTER(w.ULONG)];n.NtQueryInformationProcess.restype=w.LONG
    handle=k.OpenProcess(0x1000,False,int(pid))
    if not handle:
        if ctypes.get_last_error()==87:return None
        raise OSError('OWNED_PROCESS_QUERY_REFUSED')
    try:
        exit_code=w.DWORD()
        if not k.GetExitCodeProcess(handle,ctypes.byref(exit_code)):raise OSError('OWNED_EXIT_QUERY_FAILED')
        if exit_code.value!=259:return None
        path=ctypes.create_unicode_buffer(32768);size=w.DWORD(len(path))
        if not k.QueryFullProcessImageNameW(handle,0,path,ctypes.byref(size)):
            if k.GetExitCodeProcess(handle,ctypes.byref(exit_code)) and exit_code.value!=259:return None
            raise OSError('OWNED_EXECUTABLE_QUERY_FAILED')
        times=[w.FILETIME() for _ in range(4)]
        if not k.GetProcessTimes(handle,*[ctypes.byref(x) for x in times]):raise OSError('OWNED_GENERATION_QUERY_FAILED')
        length=w.ULONG();n.NtQueryInformationProcess(handle,60,None,0,ctypes.byref(length))
        if not 1<=length.value<=131072:raise OSError('OWNED_COMMAND_BOUND_FAILED')
        buf=ctypes.create_string_buffer(length.value)
        if n.NtQueryInformationProcess(handle,60,buf,length,ctypes.byref(length))!=0:raise OSError('OWNED_COMMAND_QUERY_FAILED')
        class U(ctypes.Structure):_fields_=[('Length',w.USHORT),('MaximumLength',w.USHORT),('Buffer',ctypes.c_void_p)]
        value=ctypes.cast(buf,ctypes.POINTER(U)).contents;start=ctypes.addressof(buf)
        if value.Length%2 or not start<=value.Buffer<=start+len(buf)-value.Length:raise OSError('OWNED_COMMAND_POINTER_FAILED')
        return {'ProcessId':int(pid),'ExecutablePath':path.value,'CommandLine':ctypes.wstring_at(value.Buffer,value.Length//2),'CreationTicks':(times[0].dwHighDateTime<<32)+times[0].dwLowDateTime+504911232000000000}
    finally:k.CloseHandle(handle)
