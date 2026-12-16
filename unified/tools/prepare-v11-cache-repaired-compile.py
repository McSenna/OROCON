"""Resume compilation only after the regenerated script configuration passed."""
from pathlib import Path
import hashlib,json
B=Path(__file__).resolve().parents[1]
E=B/'docs/verification/android-runtime-crash-20261209'
check=json.loads((E/'EXACT-V11-X86-CACHE-REPAIRED-CONFIGURATION-COMPILE-RESULT.json').read_bytes())
assert check['exit_code']==0 and check['configuration_only'] and not check['application_started']
source=(B/'tools/continue-v11-x86-low-memory.py').read_text(encoding='utf-8')
source=source.replace('EXACT-V11-X86-LOW-MEMORY','EXACT-V11-X86-CACHE-REPAIRED-ASSEMBLY')
source=source.replace('EXACT_V11_X86_LOW_MEMORY','EXACT_V11_X86_CACHE_REPAIRED_ASSEMBLY')
target=B/'tools/run-v11-cache-repaired-compile.py'
assert not target.exists(),'PRESERVE_EXISTING_PREPARATION'
target.write_text(source,encoding='utf-8')
print(json.dumps({'status':'OFFLINE_DIAGNOSTIC_COMPILATION_PREPARED_AFTER_CONFIGURATION_PASS',
 'sha256':hashlib.sha256(target.read_bytes()).hexdigest(),'eas_builds':0,'production_changed':False}))
