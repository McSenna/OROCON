"""Prepare config only. No Expo authentication/upload/build/settings call."""
from pathlib import Path
import json,zipfile
r=Path(__file__).resolve().parents[1];m=r/'mobile';p=m/'eas.json';v=json.loads(p.read_text())
v['build']['consolidated-release']={'distribution':'internal','developmentClient':False,'credentialsSource':'remote','autoIncrement':False,
    'node':'22.15.0','android':{'image':'ubuntu-24.04-jdk-17-ndk-r27b','resourceClass':'medium','gradleCommand':':app:assembleRelease --no-daemon --no-parallel --max-workers=1 -PreactNativeArchitectures=arm64-v8a',
    'applicationArchivePath':'android/app/build/outputs/apk/release/app-release.apk'},'environment':'production',
    'env':{'OROCONNECT_OFFICIAL_RELEASE_BUILD':'1','EXPO_PUBLIC_REGISTRATION_MODE':'official-release','EXPO_PUBLIC_UNIFIED_API_BASE':'https://oroconnect.tech/api/index.php',
    'EXPO_PUBLIC_RELEASE_APPROVAL_SHA256':'UNAPPROVED_REQUIRED_BEFORE_BUILD','OROCONNECT_RELEASE_VERSION_CODE':'11','EXPO_NO_DOTENV':'1','EXPO_NO_TELEMETRY':'1'}}
p.write_text(json.dumps(v,indent=2)+'\n',encoding='utf-8')
# Synthetic sample-only routes remain development-only. The integrated capture
# flow has its own stack/provider and is the official registration route.
with zipfile.ZipFile(r/'docs/checkpoints/unified-1526-20261203.zip')as z:
    for name in ['src/features/registrationIntake/IdCaptureReviewScreen.tsx','src/features/registrationIntake/review/RegistrationDetailsReviewScreen.tsx','src/navigation/AppNavigator.tsx']:
        (m/name).write_bytes(z.read('mobile/'+name))
print('CONSOLIDATED_BUILD_PROFILE_PREPARED_NOT_AUTHORIZED')
