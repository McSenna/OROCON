"""Discover one active RFC1918 Windows LAN with a same-subnet IPv4 gateway.

Fail closed on ambiguous adapters or unsupported broad subnets. No network IO,
DNS lookup,public probe,credentials,SSID or adapter configuration change.
"""
import ipaddress,os,re,subprocess

def parse_ipconfig(text):
    candidates=[]
    blocks=re.split(r'(?m)^(?=\S[^\r\n]*:\s*$)',text)
    for block in blocks:
        host=re.search(r'IPv4 Address[^:\r\n]*:\s*(\d+\.\d+\.\d+\.\d+)',block)
        mask=re.search(r'Subnet Mask[^:\r\n]*:\s*(\d+\.\d+\.\d+\.\d+)',block)
        gateway=re.search(r'Default Gateway[^:\r\n]*:\s*([^\r\n]*(?:\r?\n[ \t]+[^\r\n]+)*)',block)
        if not(host and mask and gateway):continue
        try:
            address=ipaddress.IPv4Address(host[1]);network=ipaddress.IPv4Network(host[1]+'/'+mask[1],strict=False)
            gateways=[ipaddress.IPv4Address(v) for v in re.findall(r'(?<![\d.])\d+\.\d+\.\d+\.\d+(?![\d.])',gateway[1])]
        except ValueError:continue
        private=any(address in ipaddress.IPv4Network(v) for v in ['10.0.0.0/8','172.16.0.0/12','192.168.0.0/16'])
        eligible=[v for v in gateways if v in network and v not in [address,network.network_address,network.broadcast_address]]
        if private and 24<=network.prefixlen<=30 and eligible:
            candidates.append(dict(host=str(address),prefix=network.prefixlen,gateway=str(eligible[0])))
    unique={tuple(sorted(v.items())):v for v in candidates}
    if len(unique)!=1:raise RuntimeError('ONE_ACTIVE_PRIVATE_LAN_WITH_PREFIX_24_TO_30_REQUIRED')
    return next(iter(unique.values()))

def current_network():
    command=os.path.join(os.environ.get('SystemRoot','C:/Windows'),'System32','ipconfig.exe')
    result=subprocess.run([command],capture_output=True,timeout=10,creationflags=subprocess.CREATE_NO_WINDOW)
    if result.returncode!=0:raise RuntimeError('LOCAL_NETWORK_DISCOVERY_FAILED')
    return parse_ipconfig(result.stdout.decode('utf-8','replace'))

if __name__=='__main__':
    import json
    print(json.dumps(dict(status='CURRENT_PRIVATE_LAN_DISCOVERED',**current_network(),configuration_changed=False)))
