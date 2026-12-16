"""Append a correction to assumed diagnostic metadata; preserve prior receipts."""
from pathlib import Path
import hashlib,json,re
B=Path(__file__).resolve().parents[1];D=B.parents[2]/'.build-exact-v11-x86'
gradle=(D/'android/app/build.gradle').read_text()
assert re.search(r"applicationId 'com\.oroconnect\.mobile'",gradle)
assert re.search(r"namespace 'com\.oroconnect\.mobile\.kycdev'",gradle)
assert 'applicationIdSuffix' not in gradle
out=B/'docs/verification/android-runtime-crash-20261209/DIAGNOSTIC-PACKAGE-REPORT-CORRECTION.json'
assert not out.exists()
out.write_text(json.dumps({'status':'DIAGNOSTIC_REPORT_METADATA_CORRECTED',
 'prior_report_package_assumption':'com.oroconnect.mobile.kycdev','actual_native_application_id':'com.oroconnect.mobile',
 'namespace':'com.oroconnect.mobile.kycdev','version_code':11,'diagnostic_signer':'EXISTING_DEVELOPMENT_KEY_NOT_ORIGINAL_PRODUCTION_SIGNER',
 'native_gradle_sha256':hashlib.sha256((D/'android/app/build.gradle').read_bytes()).hexdigest(),
 'historical_receipts_preserved':True,'application_started':False,'apk_metadata_verification_required':True,
 'installation_scope':'FRESH_OWNED_OFFLINE_EMULATOR_ONLY_NEVER_A_PHONE_OR_PRODUCTION_UPDATE',
 'physical_crash_cause':'UNCONFIRMED'},indent=2)+'\n',encoding='utf-8')
print('DIAGNOSTIC_PACKAGE_METADATA_CORRECTED_PRIOR_RECEIPTS_PRESERVED_NO_APP_LAUNCHED')
