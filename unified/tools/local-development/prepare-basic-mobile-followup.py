"""New affected receipts after server capability admission and enhanced-route separation."""
from pathlib import Path
T=Path(__file__).parent
for kind in ['regression','types']:
 s=(T/('run-basic-mobile-'+kind+'.py')).read_text().replace('RESOURCE-r1.json','RESOURCE-r2.json').replace('-r1.log','-r2.log').replace('NETWORK-r1.jsonl','NETWORK-r2.jsonl')
 with(T/('run-basic-mobile-'+kind+'-r2.py')).open('x',encoding='utf-8')as f:f.write(s)
print('BASIC_MOBILE_CAPABILITY_FOLLOWUP_READY')
