from pathlib import Path
B=Path(__file__).resolve().parents[1]
s=(B/'tools/local-development/run-basic-registration-r4.py').read_text(encoding='utf-8')
for old,new in [('BASIC-REGISTRATION-HTTP-RESOURCE-r4.json','BASIC-OTP-REGRESSION-RESOURCE-20261211-r1.json'),('BASIC-REGISTRATION-HTTP-r4.log','BASIC-OTP-REGRESSION-20261211-r1.log'),('check-basic-registration-r4.cjs','check-basic-otp-regression.cjs')]:assert old in s;s=s.replace(old,new)
with(B/'tools/local-development/run-basic-otp-regression.py').open('x',encoding='utf-8')as f:f.write(s)
print('AFFECTED_LOCAL_CAPTURED_OTP_REGRESSION_PREPARED_NO_PROVIDER_CALL')
