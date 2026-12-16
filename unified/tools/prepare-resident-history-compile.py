"""Prepare distinct local compilation receipts; preserve every prior build."""
from pathlib import Path
B=Path(__file__).resolve().parents[1]
source=(B/'tools/build-document-pdf-followup-local.cjs').read_text(encoding='utf-8')
for old,new in [('document-pdf-followup-20261210-','resident-history-20261211-'),('DOCUMENT-PDF-LOCAL-R2-COMPILE.json','RESIDENT-HISTORY-LOCAL-R1-COMPILE.json')]:
 assert old in source;source=source.replace(old,new)
with (B/'tools/build-resident-history-local.cjs').open('x',encoding='utf-8') as f:f.write(source)
source=(B/'tools/local-development/run-document-pdf-followup-compile.py').read_text(encoding='utf-8')
for old,new in [('DOCUMENT-PDF-COMPILE-RESOURCE-r2.json','RESIDENT-HISTORY-COMPILE-RESOURCE-r1.json'),('DOCUMENT-PDF-COMPILE-r2.log','RESIDENT-HISTORY-COMPILE-r1.log'),('build-document-pdf-followup-local.cjs','build-resident-history-local.cjs')]:
 assert old in source;source=source.replace(old,new)
with (B/'tools/local-development/run-resident-history-compile.py').open('x',encoding='utf-8') as f:f.write(source)
print('SEPARATE_LOCAL_HISTORY_COMPILE_PREPARED_NO_BUILD_STARTED')
