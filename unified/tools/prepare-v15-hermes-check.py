from pathlib import Path
B=Path(__file__).resolve().parents[1]
s=(B/'tools/run-v14-hermes-export.py').read_text().replace("D=B/'docs/verification/mobile-v14-20261210'","D=B/'docs/verification/v15-integration-20261210-r1'")
s=s.replace("assert sys.argv[1:]in [[],['--camera-return-correction'],['--consolidated-calendar-r3']]","assert sys.argv[1:]==[]")
s=s.replace("'.build-private/v14-local-hermes-r1'","'.build-private/v15-local-hermes-r1'").replace("OROCONNECT_RELEASE_VERSION_CODE='14'","OROCONNECT_RELEASE_VERSION_CODE='15'").replace("EXPO_PUBLIC_RELEASE_SCOPE='core-services-kyc-disabled'","EXPO_PUBLIC_RELEASE_SCOPE='basic-ocr-manual-review'").replace("'version_code_context':14","'version_code_context':15").replace("'policy_scope':'core-services-kyc-disabled'","'policy_scope':'basic-ocr-manual-review'").replace('V14_','V15_')
with(B/'tools/run-v15-hermes-export.py').open('x',encoding='utf-8')as f:f.write(s)
print('V15_HERMES_RUNNER_PREPARED_NO_BUILD')
