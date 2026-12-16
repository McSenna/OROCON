"""Meaningful adapter selection/admission checks,without network requests."""
from pathlib import Path
import importlib.util,json
s=importlib.util.spec_from_file_location('network',Path(__file__).with_name('network.py'));m=importlib.util.module_from_spec(s);s.loader.exec_module(m)
def adapter(host='10.120.27.32',mask='255.255.255.0',gateway='10.120.27.214'):
 return '\nWireless LAN adapter Wi-Fi:\n\n   IPv4 Address. . . . . . . . . . . : '+host+'\n   Subnet Mask . . . . . . . . . . . : '+mask+'\n   Default Gateway . . . . . . . . . : fe80::f42f%8\n                                       '+gateway+'\n\n'
assert m.parse_ipconfig(adapter())==dict(host='10.120.27.32',prefix=24,gateway='10.120.27.214')
assert m.parse_ipconfig(adapter('172.20.10.2','255.255.255.240','172.20.10.1'))['prefix']==28
count=2
for value in [adapter('8.8.8.8'),adapter(mask='255.255.0.0'),adapter(gateway='192.168.1.1'),
              adapter(gateway='10.120.27.32'),adapter(gateway='10.120.27.255'),
              adapter()+adapter('192.168.1.2','255.255.255.0','192.168.1.1'),'Media disconnected']:
 try:m.parse_ipconfig(value)
 except RuntimeError:count+=1
 else:raise AssertionError('UNSAFE_OR_AMBIGUOUS_NETWORK_ADMITTED')
print(json.dumps(dict(status='PASS',checks=count,network_requests=0)))
