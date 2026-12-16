"""Preserve failed r6; use the previously validated 768MiB website build cap."""
from pathlib import Path
B=Path(__file__).resolve().parents[2];T=Path(__file__).parent
s=(B/'tools/build-basic-manual-local-website.cjs').read_text().replace('fictional-identity-r6','fictional-identity-r7').replace("latestLayout?'r6'","latestLayout?'r7'").replace('LOCALHOST-INSPECTION-R6-','LOCALHOST-INSPECTION-R7-')
with(B/'tools/build-basic-manual-local-website-r7.cjs').open('x',encoding='utf-8')as f:f.write(s)
s=(T/'run-basic-admin-compile.py').read_text().replace('RESOURCE-r6.json','RESOURCE-r7.json').replace('COMPILE-r6.log','COMPILE-r7.log').replace('build-basic-manual-local-website.cjs','build-basic-manual-local-website-r7.cjs').replace('fictional-identity-r6','fictional-identity-r7').replace('limit.job_memory=512*1024**2','limit.job_memory=768*1024**2')
with(T/'run-basic-admin-compile-r7.py').open('x',encoding='utf-8')as f:f.write(s)
print('BOUNDED_COMPILE_MEMORY_CORRECTION_READY_FAILED_OUTPUT_PRESERVED')
