"""Exclude native project variants from the dependency-only download task."""
from pathlib import Path
import json
B=Path(__file__).resolve().parents[1];D=B.parents[2]/'.build-exact-v11-x86'
E=B/'docs/verification/android-runtime-crash-20261209'
previous=json.loads((E/'EXACT-V11-X86-DEPENDENCY-RESOLUTION-COMPILE-RESULT.json').read_bytes())
assert previous['exit_code']==1 and previous['dependency_download_only']
log=(E/'EXACT-V11-X86-DEPENDENCY-RESOLUTION-COMPILE.log').read_text(encoding='utf-8',errors='replace')
assert 'cannot choose between the following variants of project' in log
init=D/'resolve-external-diagnostic-artifacts.gradle';assert not init.exists()
init.write_text('''// https://docs.gradle.org/current/userguide/artifact_views.html
gradle.projectsEvaluated {
  rootProject.tasks.register("resolveExternalDiagnosticArtifacts") {
    doLast {
      def artifacts = rootProject.project(":app").configurations.getByName("runtimeDiagnosticRuntimeClasspath").incoming.artifactView {
        componentFilter { it instanceof org.gradle.api.artifacts.component.ModuleComponentIdentifier }
      }.files
      println("DIAGNOSTIC_EXTERNAL_ARTIFACTS_RESOLVED_COUNT=" + artifacts.files.size())
    }
  }
}
''',encoding='utf-8')
source=(B/'tools/run-v11-dependency-resolution.py').read_text(encoding='utf-8')
source=source.replace('EXACT-V11-X86-DEPENDENCY-RESOLUTION','EXACT-V11-X86-EXTERNAL-ARTIFACTS')
source=source.replace('EXACT_V11_X86_DEPENDENCY_RESOLUTION','EXACT_V11_X86_EXTERNAL_ARTIFACTS')
source=source.replace("'resolveRuntimeDiagnosticArtifacts','-I','../resolve-diagnostic-artifacts.gradle'", "'resolveExternalDiagnosticArtifacts','-I','../resolve-external-diagnostic-artifacts.gradle'")
target=B/'tools/run-v11-external-artifacts.py';assert not target.exists()
target.write_text(source,encoding='utf-8')
print('EXTERNAL_MODULE_ONLY_DEPENDENCY_RESOLUTION_PREPARED_NO_COMPILE_NO_EAS')
