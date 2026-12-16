"""Controlled corrected-path test; r2/r3 failures and fixtures remain preserved."""
from pathlib import Path
T=Path(__file__).parent
s=(T/'check-basic-registration-r3.cjs').read_text().replace('ACTUAL-HTTP-r3.json','ACTUAL-HTTP-r4.json').replace('basic-registration-http-r3','basic-registration-http-r4')
with(T/'check-basic-registration-r4.cjs').open('x',encoding='utf-8')as f:f.write(s)
s=(T/'run-basic-registration-r3.py').read_text().replace('RESOURCE-r3.json','RESOURCE-r4.json').replace('HTTP-r3.log','HTTP-r4.log').replace('check-basic-registration-r3.cjs','check-basic-registration-r4.cjs')
with(T/'run-basic-registration-r4.py').open('x',encoding='utf-8')as f:f.write(s)
print('CORRECTED_MANUAL_NOTIFICATION_CHECK_READY_NO_AUTOMATIC_RETRY')
