"""Derive one guarded local asset switch from the accepted document UI switch."""
from pathlib import Path
B=Path(__file__).resolve().parents[1]
p=B/'tools/local-development/static-admin.py';s=p.read_text(encoding='utf-8');needle="'docs/verification/local-baseline-20261209/DOCUMENT-PDF-LOCAL-R2-COMPILE.json'"
assert s.count(needle)==1;s=s.replace(needle,needle+",'docs/verification/local-baseline-20261209/RESIDENT-HISTORY-LOCAL-R1-COMPILE.json'");p.write_text(s,encoding='utf-8')
s=(B/'tools/local-development/switch-admin-document-pdf.py').read_text(encoding='utf-8')
replacements=[('--document-pdf-reviewed-local','--resident-history-reviewed-local'),("revision='document-pdf-r1'","revision='resident-history-r1'"),('DOCUMENT-PDF-LOCAL-R2-COMPILE.json','RESIDENT-HISTORY-LOCAL-R1-COMPILE.json'),('DOCUMENT-PDF-COMPILE-RESOURCE-r2.json','RESIDENT-HISTORY-COMPILE-RESOURCE-r1.json'),("'docs/verification/local-baseline-20261209/LOCALHOST-INSPECTION-'+'R7'+'-COMPILE.json'","'docs/verification/local-baseline-20261209/DOCUMENT-PDF-LOCAL-R2-COMPILE.json'")]
for old,new in replacements:assert old in s;s=s.replace(old,new)
with(B/'tools/local-development/switch-admin-resident-history.py').open('x',encoding='utf-8')as f:f.write(s)
print('GUARDED_LOCAL_HISTORY_SWITCH_PREPARED_NO_EXECUTION')
