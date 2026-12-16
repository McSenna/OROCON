"""Read-only configuration probe, no database or HTTP service."""
import os,subprocess
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
env={**os.environ,'OROCONNECT_ENV':'testing','OROCONNECT_KYC_HTTP_FIXTURE':str(ROOT/'.test-infrastructure/kyc-http-985d561a04f179fb/connection.json'),'OROCONNECT_API_ORIGIN':'http://127.0.0.1:33961','OROCONNECT_TEST_SESSION_NAME':'oroconnect_kyc_unit'}
p=subprocess.run(['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql',str(ROOT/'backend/tests/KycHttpConfigTest.php')],cwd=ROOT,env=env,capture_output=True,text=True,timeout=30)
print(p.stdout,p.stderr);raise SystemExit(p.returncode)
