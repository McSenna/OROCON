"""Read-only observation of identity-bound private build JVMs, not other processes."""
import ctypes,json,subprocess,sys,time
from ctypes import wintypes as w
from NativeAcceptanceBuild import REPORT,JAVA,CACHE,daemons,identity,resources,environment
def cpu(pid):
    k=ctypes.WinDLL('kernel32',use_last_error=True);k.OpenProcess.argtypes=[w.DWORD,w.BOOL,w.DWORD];k.OpenProcess.restype=w.HANDLE;k.CloseHandle.argtypes=[w.HANDLE]
    k.GetProcessTimes.argtypes=[w.HANDLE,*([ctypes.POINTER(w.FILETIME)]*4)]
    handle=k.OpenProcess(0x1000,False,pid)
    if not handle:raise OSError('OWNED_QUERY_REFUSED')
    try:
        values=[w.FILETIME() for _ in range(4)];assert k.GetProcessTimes(handle,*[ctypes.byref(x) for x in values])
        ticks=lambda v:(v.dwHighDateTime<<32)+v.dwLowDateTime
        return {'kernel_seconds':ticks(values[2])/10000000,'user_seconds':ticks(values[3])/10000000}
    finally:k.CloseHandle(handle)
def main():
    label=sys.argv[1]
    if not label.replace('-','').isalnum():raise ValueError('LABEL_INVALID')
    target=REPORT/(label+'.json');assert not target.exists()
    before=daemons();observed=[]
    for d in before:
        p=identity(d['pid']);assert p and p['CreationTicks']==d['creation_ticks']
        a=cpu(d['pid']);time.sleep(5);b=cpu(d['pid']);after=identity(d['pid']);assert after and after['CreationTicks']==d['creation_ticks']
        row={**d,'cpu_start':a,'cpu_after_five_seconds':b,'cpu_delta_seconds':b['user_seconds']+b['kernel_seconds']-a['user_seconds']-a['kernel_seconds']}
        r=subprocess.run([str(JAVA/'bin/jcmd.exe'),str(d['pid']),'Thread.print','-l'],env=environment(),capture_output=True,timeout=15)
        with (REPORT/(label+'-'+str(d['pid'])+'-THREADS.txt')).open('xb') as f:f.write(r.stdout[:2097152]+r.stderr[:65536])
        row['thread_print_exit_code']=r.returncode;observed.append(row)
    result={'owned_jvms':observed,'resources':resources(),'process_control_operations':0,'provider_calls':0}
    with target.open('x') as f:json.dump(result,f,indent=2)
    print(json.dumps(result))
if __name__=='__main__':main()
