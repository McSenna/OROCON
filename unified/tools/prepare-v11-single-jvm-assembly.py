"""Avoid the captured JavaCompile worker JVM overlap; keep all resource caps."""
from pathlib import Path
import json
B=Path(__file__).resolve().parents[1];D=B.parents[2]/'.build-exact-v11-x86'
E=B/'docs/verification/android-runtime-crash-20261209'
prior=json.loads((E/'EXACT-V11-X86-KOTLIN-HEAP-ASSEMBLY-COMPILE-RESULT.json').read_bytes())
assert prior['exit_code']==1 and not prior['application_started']
log=(E/'EXACT-V11-X86-KOTLIN-HEAP-ASSEMBLY-COMPILE.log').read_text(errors='replace')
assert ':react-native-gesture-handler:compileReleaseJavaWithJavac FAILED' in log
assert 'Failed to run Gradle Worker Daemon' in log and 'paging file is too small' in log
init=D/'single-jvm-public-config.gradle';assert not init.exists()
text=(D/'prebuilt-native-scoped-public-config.gradle').read_text()
text+='''
// Compilation-only diagnostic: reuse the bounded Gradle JVM for javac.
gradle.projectsEvaluated {
  gradle.rootProject.allprojects { p ->
    p.tasks.withType(org.gradle.api.tasks.compile.JavaCompile).configureEach {
      options.fork = false
    }
  }
}
'''
init.write_text(text,encoding='utf-8')
source=(B/'tools/run-v11-kotlin-heap-assembly.py').read_text()
source=source.replace('KOTLIN-HEAP-ASSEMBLY','SINGLE-JVM-ASSEMBLY').replace('KOTLIN_HEAP_ASSEMBLY','SINGLE_JVM_ASSEMBLY')
source=source.replace('../prebuilt-native-scoped-public-config.gradle','../single-jvm-public-config.gradle')
target=B/'tools/run-v11-single-jvm-assembly.py';assert not target.exists();target.write_text(source,encoding='utf-8')
print('DIAGNOSED_JAVA_WORKER_OVERLAP_CORRECTION_PREPARED_NATIVE_AND_KOTLIN_RESULTS_REUSED')
