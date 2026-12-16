"""Focused mocked UI checks; copy no Android/Gradle/dependency files."""
import json,shutil,subprocess,time
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1];HOST=ROOT/'.build/kyc-recovery-host';REPORT=ROOT/'reports/module01b-build-recovery'
for name in ['App.tsx','src/features/module01aIntegration/IntegrationScreen.tsx','tests/kycCaptureScreen.test.cjs','tests/kycRegistrationHandoff.test.cjs']:shutil.copy2(ROOT/'mobile'/name,HOST/name)
command=['node','--test','--test-concurrency=1','tests/kycRegistrationHandoff.test.cjs','tests/kycCaptureScreen.test.cjs']
with (REPORT/'HANDOFF-FOCUSED.txt').open('xb') as log:
    start=time.monotonic();p=subprocess.run(command,cwd=HOST,stdout=log,stderr=log,timeout=180,creationflags=subprocess.CREATE_NO_WINDOW)
r={'command':command,'exit_code':p.returncode,'seconds':round(time.monotonic()-start,2),'real_network_calls':0,'physical_device':'NOT TESTED'}
(REPORT/'HANDOFF-FOCUSED.json').write_text(json.dumps(r,indent=2)+'\n');print(json.dumps(r));raise SystemExit(p.returncode)
