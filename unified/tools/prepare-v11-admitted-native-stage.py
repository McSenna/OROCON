"""Preserve the sandbox-denied standalone invocation before admitted execution."""
from pathlib import Path
import json
B=Path(__file__).resolve().parents[1];E=B/'docs/verification/android-runtime-crash-20261209'
r=json.loads((E/'EXACT-V11-X86-STANDALONE-REANIMATED-COMPILE-RESULT.json').read_bytes())
assert r['exit_code']==1 and not r['application_started']
assert 'clang++.exe: Permission denied' in (E/'EXACT-V11-X86-STANDALONE-REANIMATED-COMPILE.log').read_text()
source=(B/'tools/run-v11-standalone-reanimated.py').read_text()
source=source.replace('STANDALONE-REANIMATED','STANDALONE-REANIMATED-ADMITTED').replace('STANDALONE_REANIMATED','STANDALONE_REANIMATED_ADMITTED')
target=B/'tools/run-v11-admitted-native-stage.py';assert not target.exists();target.write_text(source,encoding='utf-8')
print('SANDBOX_DENIED_NATIVE_INVOCATION_PRESERVED_NO_COMPILER_STARTED')
