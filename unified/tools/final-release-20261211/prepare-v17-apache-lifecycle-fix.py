"""Prepare a tooling-only draft; do not mutate the sealed r2 source or run it."""
from pathlib import Path
import hashlib

T=Path(__file__).resolve().parent
B=T.parents[1]
old=B/'releases/v17-closed-apache-20261211-r2/worker.py'
raw=old.read_bytes()
assert hashlib.sha256(raw).hexdigest()=='cfb057ccbf22781dfa8344656927d1bda37bca39149dca755e26bdf085d8ef51'
helper=r'''
def finish_component(result,child):
    # Capture the original outcome BEFORE cleanup. A late unit stop must not
    # replace it with a second exception and leave no component receipt.
    value=dict(result or dict(status='V17_NATIVE_CLOSED_APACHE_STOP_PRESERVE',
                             worker_safe_code='COMPONENT_RESULT_MISSING'))
    value.update(production_changed=False,cleanup_complete=False)
    def save(name):
        with (ROOT/name).open('x') as f:
            json.dump(value,f);f.flush();os.fsync(f.fileno())
    save('PENDING-COMPONENT-RESULT.json')
    previous={s:signal.getsignal(s) for s in (signal.SIGTERM,signal.SIGINT)}
    for s in previous:signal.signal(s,signal.SIG_IGN)
    outcome='PARENT_ALREADY_CLOSED'
    try:
        if child is not None and child.poll() is None:
            # Only the exact Popen child created by this worker, never a PID
            # lookup, process group, system service or unrelated Apache.
            child.send_signal(signal.SIGWINCH)
            try:
                child.wait(timeout=3);outcome='GRACEFUL_PARENT_CLOSE'
            except subprocess.TimeoutExpired:
                child.terminate()
                try:
                    child.wait(timeout=3);outcome='TERMINATED_OWNED_PARENT'
                except subprocess.TimeoutExpired:
                    child.kill();child.wait(timeout=2);outcome='KILLED_OWNED_PARENT'
    except Exception as e:
        value['cleanup_error_class']=type(e).__name__
        value['status']='V17_NATIVE_CLOSED_APACHE_STOP_PRESERVE'
        outcome='OWNED_PARENT_CLEANUP_STOP'
    finally:
        value['private_apache_parent_closed']=child is None or child.poll() is not None
        value['cleanup_complete']=value['private_apache_parent_closed']
        value['cleanup_outcome']=outcome
        value['sapi_identity_uid']=os.geteuid()
        if not value['cleanup_complete']:
            value['status']='V17_NATIVE_CLOSED_APACHE_STOP_PRESERVE'
        try:save('RESULT.json')
        finally:
            for s,handler in previous.items():signal.signal(s,handler)
    print(json.dumps(value),flush=True)
    return value

'''
source=raw.decode()
start=source.index('    finally:\n        if child is not None and child.poll()is None:')
end=source.index('    return 0 if result',start)
source=source[:start]+"    finally:\n        result=finish_component(result,child)\n"+source[end:]
source=source.replace('\ndef main():','\n'+helper+'def main():',1)
# New names are only a draft for a separately reviewed bounded test generation.
source=source.replace('/run/oroconnect-v17-closed-apache-r1','/run/oroconnect-v17-closed-apache-r2')
source=source.replace('/opt/oroconnect-v17-closed-apache-20261211-r1','/opt/oroconnect-v17-closed-apache-20261211-r2')
source=source.replace('oroconnect-v17-closed-apache-20261211-r1.service','oroconnect-v17-closed-apache-20261211-r2.service')
compile(source,'lifecycle-draft','exec')
target=T/'v17-closed-apache-worker-lifecycle-draft.py'
assert not target.exists(),'PRESERVE_LIFECYCLE_DRAFT'
target.write_bytes(source.encode())
print('LIFECYCLE_DRAFT_PREPARED_NOT_DEPLOYED_OR_EXECUTED')
