"""Private-namespace TCP closure evidence. No writes or process/network actions."""
import errno,re
from pathlib import Path

def tcp_port_states(port,read_text=None):
    if not isinstance(port,int)or isinstance(port,bool)or not 1024<=port<=65535:
        raise RuntimeError('PRIVATE_PORT_REQUIRED')
    reader=read_text or (lambda name:Path(name).read_text(encoding='ascii'))
    found=[]
    for name,width in (('/proc/self/net/tcp',8),('/proc/self/net/tcp6',32)):
        lines=reader(name).splitlines()
        if not lines or 'local_address'not in lines[0]:raise RuntimeError('TCP_METADATA_STOP')
        for line in lines[1:]:
            fields=line.split()
            if len(fields)<10:raise RuntimeError('TCP_METADATA_STOP')
            if not re.fullmatch('[A-Fa-f0-9]{'+str(width)+'}:[A-Fa-f0-9]{4}',fields[1])or not re.fullmatch('[A-Fa-f0-9]{2}',fields[3]):
                raise RuntimeError('TCP_METADATA_STOP')
            if int(fields[1].split(':')[1],16)==port:found.append(fields[3].upper())
    return found

def closed_port_check(port,bind,read_text=None):
    # The caller has already waited for EVERY tracked child and is still inside
    # its admitted PrivateNetwork namespace. Do not inspect host ports/PIDs.
    states=tcp_port_states(port,read_text)
    if any(state!='06'for state in states):
        return {'port':port,'closed':False,'tcp_states':states,'reason':'NON_TIME_WAIT_SOCKET_PRESENT'}
    try:bind(port)
    except OSError as error:
        # EADDRINUSE alone proves nothing. Require actual kernel TIME_WAIT rows,
        # no LISTEN/other state, and prior owned-process closure as above.
        okay=error.errno==errno.EADDRINUSE and bool(states)
        return {'port':port,'closed':okay,'tcp_states':states,'bind_errno':error.errno,
            'reason':'TIME_WAIT_ONLY_NO_LISTENER'if okay else'PORT_CLOSURE_UNCONFIRMED'}
    return {'port':port,'closed':True,'tcp_states':states,'reason':'BIND_AND_SOCKET_STATE_CONFIRMED'}
