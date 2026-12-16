"""Scope the diagnostic asset hook to the application build, not Gradle tooling."""
from pathlib import Path
import json
B=Path(__file__).resolve().parents[1];D=B.parents[2]/'.build-exact-v11-x86'
E=B/'docs/verification/android-runtime-crash-20261209'
prior=json.loads((E/'EXACT-V11-X86-PREBUILT-NATIVE-ASSEMBLY-COMPILE-RESULT.json').read_bytes())
assert prior['exit_code']==1 and not prior['application_started']
assert "Project with path ':expo-constants' could not be found in project ':gradle-plugin'" in (E/'EXACT-V11-X86-PREBUILT-NATIVE-ASSEMBLY-COMPILE.log').read_text()
text=(D/'prebuilt-native-exact-public-config.gradle').read_text()
text=text.replace("gradle.rootProject.project(':expo-constants').tasks.named('createExpoConfig').configure {",
 "def constants = gradle.rootProject.findProject(':expo-constants')\n  if (constants != null) constants.tasks.named('createExpoConfig').configure {")
text=text.replace("project.layout.buildDirectory.file('generated/assets/expo-constants/app.config')", "constants.layout.buildDirectory.file('generated/assets/expo-constants/app.config')")
init=D/'prebuilt-native-scoped-public-config.gradle';assert not init.exists();init.write_text(text,encoding='utf-8')
source=(B/'tools/run-v11-prebuilt-native-assembly.py').read_text()
source=source.replace('PREBUILT-NATIVE-ASSEMBLY','PREBUILT-NATIVE-SCOPED-ASSEMBLY').replace('PREBUILT_NATIVE_ASSEMBLY','PREBUILT_NATIVE_SCOPED_ASSEMBLY')
source=source.replace('../prebuilt-native-exact-public-config.gradle','../prebuilt-native-scoped-public-config.gradle')
target=B/'tools/run-v11-scoped-native-assembly.py';assert not target.exists();target.write_text(source,encoding='utf-8')
print('DIAGNOSTIC_HOOK_SCOPED_TO_PRESENT_EXPO_MODULE_PRIOR_FAILURE_PRESERVED')
