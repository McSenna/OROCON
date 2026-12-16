from pathlib import Path
B=Path(__file__).resolve().parents[2];T=Path(__file__).parent
s=(T/'run-basic-registration-r4.py').read_text().replace("D=B/'docs/verification/local-development-20261210'","D=B/'docs/verification/v15-integration-20261210-r1'").replace('BASIC-REGISTRATION-HTTP-RESOURCE-r4.json','GMAIL-RESOURCE.json').replace('BASIC-REGISTRATION-HTTP-r4.log','GMAIL-HTTP.log').replace('check-basic-registration-r4.cjs','check-one-gmail-registration.cjs').replace('>240:', '>780:').replace("'native_or_real_email_tested':False","'native_camera_tested':False,'genuine_registration_email_test':True")
with(T/'run-one-gmail-registration.py').open('x',encoding='utf-8')as f:f.write(s)
print('GMAIL_REGISTRATION_BOUNDED_RUNNER_PREPARED_NO_DISPATCH')
