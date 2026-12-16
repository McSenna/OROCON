"""One instrumented follow-up; retain the failed r2 transaction and receipts."""
from pathlib import Path
T=Path(__file__).parent
s=(T/'check-basic-registration-r2.cjs').read_text().replace('ACTUAL-HTTP-r2.json','ACTUAL-HTTP-r3.json').replace('basic-registration-http-r2','basic-registration-http-r3')
with(T/'check-basic-registration-r3.cjs').open('x',encoding='utf-8')as f:f.write(s)
s=(T/'run-basic-registration-r2.py').read_text().replace('RESOURCE-r2.json','RESOURCE-r3.json').replace('HTTP-r2.log','HTTP-r3.log').replace('check-basic-registration-r2.cjs','check-basic-registration-r3.cjs')
with(T/'run-basic-registration-r3.py').open('x',encoding='utf-8')as f:f.write(s)
print('INSTRUMENTED_LOCAL_DIAGNOSTIC_READY_PRIOR_FAILURE_PRESERVED')
