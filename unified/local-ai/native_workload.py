"""Reuse r3 inference functions, not its heartbeat-based main/supervisor.
No CLI phase is authorized until a new root launcher is reviewed and approved.
"""
from pathlib import Path
import hashlib,json,os,sys,time
BUNDLE=Path('/opt/oroconnect-local-ai-benchmark-20261207-r3/bundle')
PIN='97b3082a9c777821e32bf956d450c764e556239069e1f90264f2100e6cb3c13e'

def main():
    if sys.argv[1:]not in (['vision'],['orobot'])or not sys.flags.isolated or not sys.flags.dont_write_bytecode:raise RuntimeError('WORKLOAD_ARGUMENTS_OR_FLAGS_STOP')
    manifest=(BUNDLE/'SHA256SUMS.txt').read_bytes()
    if hashlib.sha256(manifest).hexdigest()!=PIN:raise RuntimeError('ORIGINAL_BUNDLE_MANIFEST_CHANGED')
    for line in manifest.decode().splitlines():
        pin,name=line.split('  ',1);p=BUNDLE/name
        if p.is_symlink()or not p.is_file()or hashlib.sha256(p.read_bytes()).hexdigest()!=pin:raise RuntimeError('ORIGINAL_BUNDLE_CHANGED')
    sys.path.insert(0,str(BUNDLE))
    import benchmark,common
    # Actual native limits remain mandatory. Never invoke old watchdog/main.
    common.cgroup_self();benchmark.gate()
    if set(os.listdir('/sys/class/net'))!={'lo'}:raise RuntimeError('PRIVATE_NETWORK_REQUIRED')
    if os.getuid()==0:raise RuntimeError('UNPRIVILEGED_WORKER_REQUIRED')
    runtime=Path('/run/oroconnect-local-inference-test')
    if runtime.resolve()!=runtime or runtime.stat().st_uid!=os.getuid():raise RuntimeError('PRIVATE_RUNTIME_CUSTODY')
    start=time.monotonic()
    if sys.argv[1]=='vision':benchmark.vision()
    else:benchmark.orobot(runtime)
    print(json.dumps({'phase':sys.argv[1],'inference_seconds':round(time.monotonic()-start,4),
        'biometric_verified':False,'automatic_activation':False}),flush=True)
    print('ISOLATED_WORKLOAD_COMPLETE',flush=True)
if __name__=='__main__':
    try:main()
    except Exception as e:
        print(json.dumps({'status':'WORKLOAD_FAILED_NO_RETRY','safe_reason':str(e)if isinstance(e,RuntimeError)else type(e).__name__}),flush=True);raise SystemExit(1)
