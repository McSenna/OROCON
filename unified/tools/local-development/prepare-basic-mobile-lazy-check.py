"""Preserve r2 import regression; verify deferred basic transport import and final types."""
from pathlib import Path
T=Path(__file__).parent
for kind in ['regression','types']:
 s=(T/('run-basic-mobile-'+kind+'-r2.py')).read_text().replace('RESOURCE-r2.json','RESOURCE-r3.json').replace('-r2.log','-r3.log').replace('NETWORK-r2.jsonl','NETWORK-r3.jsonl')
 with(T/('run-basic-mobile-'+kind+'-r3.py')).open('x',encoding='utf-8')as f:f.write(s)
print('BASIC_MOBILE_LAZY_IMPORT_CORRECTION_CHECK_READY')
