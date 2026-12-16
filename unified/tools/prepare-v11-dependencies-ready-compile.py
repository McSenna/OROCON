"""Resume the offline diagnostic after external artifact resolution succeeded."""
from pathlib import Path
import json
B=Path(__file__).resolve().parents[1];E=B/'docs/verification/android-runtime-crash-20261209'
check=json.loads((E/'EXACT-V11-X86-EXTERNAL-ARTIFACTS-COMPILE-RESULT.json').read_bytes())
assert check['exit_code']==0 and check['dependency_download_only'] and not check['application_started']
source=(B/'tools/run-v11-cache-repaired-compile.py').read_text(encoding='utf-8')
source=source.replace('EXACT-V11-X86-CACHE-REPAIRED-ASSEMBLY','EXACT-V11-X86-DEPENDENCIES-READY-ASSEMBLY')
source=source.replace('EXACT_V11_X86_CACHE_REPAIRED_ASSEMBLY','EXACT_V11_X86_DEPENDENCIES_READY_ASSEMBLY')
target=B/'tools/run-v11-dependencies-ready-compile.py';assert not target.exists()
target.write_text(source,encoding='utf-8')
print('DEPENDENCIES_READY_OFFLINE_DIAGNOSTIC_PREPARED_NO_EAS')
