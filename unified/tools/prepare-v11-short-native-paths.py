"""Shorten generated CMake directories after the captured Ninja mkdir failure."""
from pathlib import Path
import json
B=Path(__file__).resolve().parents[1];D=B.parents[2]/'.build-exact-v11-x86'
E=B/'docs/verification/android-runtime-crash-20261209'
prior=json.loads((E/'EXACT-V11-X86-LOW-OPTIMIZATION-COMPILE-RESULT.json').read_bytes())
assert prior['exit_code']==1 and not prior['application_started']
log=(E/'EXACT-V11-X86-LOW-OPTIMIZATION-COMPILE.log').read_text(encoding='utf-8',errors='replace')
assert 'ninja: error: mkdir(CMakeFiles/reanimated.dir/' in log
root=B.parents[2]/'.native-diagnostic-cxx'
assert root.resolve().is_relative_to(B.parents[2].resolve()) and not root.is_symlink()
init=D/'short-path-native-diagnostic.gradle';assert not init.exists()
text=(D/'low-optimization-native-diagnostic.gradle').read_text(encoding='utf-8')
needle='''    p.plugins.withId(pluginName) {
'''
assert text.count(needle)==1
text=text.replace(needle,needle+'''      // Worklets already compiled successfully; preserve that exact cache.
      if (p.name != "react-native-worklets") {
        def shortId = Integer.toUnsignedString(p.path.hashCode(), 16)
        p.android.externalNativeBuild.cmake.buildStagingDirectory = new File("'''+root.as_posix()+'''", shortId)
      }
''')
init.write_text(text,encoding='utf-8')
source=(B/'tools/run-v11-low-optimization-diagnostic.py').read_text(encoding='utf-8')
source=source.replace('EXACT-V11-X86-LOW-OPTIMIZATION','EXACT-V11-X86-SHORT-NATIVE-PATHS')
source=source.replace('EXACT_V11_X86_LOW_OPTIMIZATION','EXACT_V11_X86_SHORT_NATIVE_PATHS')
source=source.replace('../low-optimization-native-diagnostic.gradle','../short-path-native-diagnostic.gradle')
target=B/'tools/run-v11-short-native-paths.py';assert not target.exists()
target.write_text(source,encoding='utf-8')
print('SHORT_GENERATED_NATIVE_PATH_DIAGNOSTIC_PREPARED_SOURCE_UNCHANGED_NO_EAS')
