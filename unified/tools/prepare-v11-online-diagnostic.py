"""Allow declared tooling downloads during the same bounded local diagnostic."""
from pathlib import Path
import json
B=Path(__file__).resolve().parents[1];E=B/'docs/verification/android-runtime-crash-20261209'
prior=json.loads((E/'EXACT-V11-X86-DEPENDENCIES-READY-ASSEMBLY-COMPILE-RESULT.json').read_bytes())
assert prior['exit_code']==1 and not prior['application_started']
log=(E/'EXACT-V11-X86-DEPENDENCIES-READY-ASSEMBLY-COMPILE.log').read_text(encoding='utf-8',errors='replace')
assert 'No cached version of com.android.tools.lint:lint-gradle:31.11.0' in log
source=(B/'tools/run-v11-dependencies-ready-compile.py').read_text(encoding='utf-8')
source=source.replace('EXACT-V11-X86-DEPENDENCIES-READY-ASSEMBLY','EXACT-V11-X86-ONLINE-DIAGNOSTIC')
source=source.replace('EXACT_V11_X86_DEPENDENCIES_READY_ASSEMBLY','EXACT_V11_X86_ONLINE_DIAGNOSTIC')
assert source.count("'--offline',")==1
source=source.replace("'--offline',",'')
target=B/'tools/run-v11-online-diagnostic.py';assert not target.exists()
target.write_text(source,encoding='utf-8')
print('BOUNDED_LOCAL_DIAGNOSTIC_WITH_DECLARED_TOOLING_DOWNLOADS_PREPARED_NO_EAS')
