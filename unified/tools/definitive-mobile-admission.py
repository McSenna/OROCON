"""Source-only genuine official UI admission; synthetic-only screens stay gated."""
from pathlib import Path
import zipfile
r=Path(__file__).resolve().parents[1]/'mobile'
files=[('src/features/registrationIntake/CaptureDraftProvider.tsx','../../config/registrationRelease'),
('src/features/registrationIntake/IdSelectionScreen.tsx','../../config/registrationRelease'),
('src/features/registrationIntake/IdCaptureScreen.tsx','../../config/registrationRelease'),
('src/features/registrationIntake/IdCaptureReviewScreen.tsx','../../config/registrationRelease'),
('src/features/registrationIntake/review/RegistrationDetailsReviewScreen.tsx','../../../config/registrationRelease'),
('src/features/module01aIntegration/CapturedRegistrationScreen.tsx','../../config/registrationRelease'),
('src/features/module01aIntegration/client.ts','../../config/registrationRelease'),
('src/features/kycFoundation/client.ts','../../config/registrationRelease'),
('src/features/kycFoundation/nativeProvider.ts','../../config/registrationRelease'),
('src/features/kycFoundation/KycScreen.tsx','../../config/registrationRelease'),
('src/navigation/AppNavigator.tsx','../config/registrationRelease')]
for name,imp in files:
    p=r/name;t=p.read_text(encoding='utf-8')
    if "import { registrationRuntimeAllowed }"in t:
        # Only the four capture files processed before the recorded codec error.
        assert name in [s[0]for s in files[:4]],'Unexpected previously edited file'
        with zipfile.ZipFile(r.parent/'docs/checkpoints/unified-1526-20261203.zip')as z:t=z.read('mobile/'+name).decode('utf-8')
    assert '__DEV__'in t,name
    t=t.replace('__DEV__','registrationRuntimeAllowed()')
    p.write_text("import { registrationRuntimeAllowed } from '"+imp+"';\n"+t,encoding='utf-8',newline='\n')
print('OFFICIAL_UI_ADMISSION_SOURCE_PREPARED_NOT_ENABLED')
