from pathlib import Path
B=Path(__file__).resolve().parents[1]
s=(B/'tools/run-v15-client-regression.py').read_text().replace("folder='v15-'+client+'-integration-r1'","folder='v15-mobile-followup-r2'")
s=s.replace("tests=sorted((cwd/'tests').glob('*.test.cjs'))","tests=[cwd/'tests'/n for n in ['kycRegistrationHandoff.test.cjs','basicManualRegistration.test.cjs','releaseBuildConfig.test.cjs']]")
with(B/'tools/run-v15-mobile-followup.py').open('x',encoding='utf-8')as f:f.write(s)
print('V15_AFFECTED_REGRESSION_PREPARED')
