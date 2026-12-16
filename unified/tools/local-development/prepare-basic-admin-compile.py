"""Compile a separate local review; preserve previous assets and the sealed v14 candidate."""
from pathlib import Path
B=Path(__file__).resolve().parents[2];T=Path(__file__).parent
s=(B/'tools/build-consolidated-local-website.cjs').read_text().replace('fictional-identity-r5','fictional-identity-r6').replace("latestLayout?'r5'","latestLayout?'r6'").replace('LOCALHOST-INSPECTION-R5-','LOCALHOST-INSPECTION-R6-')
with(B/'tools/build-basic-manual-local-website.cjs').open('x',encoding='utf-8')as f:f.write(s)
s=(T/'run-basic-registration.py').read_text().replace('BASIC-REGISTRATION-HTTP-RESOURCE-r1.json','BASIC-REGISTRATION-COMPILE-RESOURCE-r6.json').replace('BASIC-REGISTRATION-HTTP-r1.log','BASIC-REGISTRATION-COMPILE-r6.log')
s=s.replace("'--max-old-space-size=192',str(Path(__file__).with_name('check-basic-registration.cjs'))", "'--max-old-space-size=384',str(B/'tools/build-basic-manual-local-website.cjs'),'--local-inspection','--fictional-identity-r6'").replace("cwd=B/'mobile'","cwd=B/'frontend'")
with(T/'run-basic-admin-compile.py').open('x',encoding='utf-8')as f:f.write(s)
print('BASIC_MANUAL_LOCAL_ADMIN_COMPILE_PREPARED')
