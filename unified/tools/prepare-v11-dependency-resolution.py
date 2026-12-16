"""Resolve declared Gradle artifacts only; no compilation or cloud build."""
from pathlib import Path
import hashlib,json
B=Path(__file__).resolve().parents[1];D=B.parents[2]/'.build-exact-v11-x86'
E=B/'docs/verification/android-runtime-crash-20261209'
prior=json.loads((E/'EXACT-V11-X86-CACHE-REPAIRED-ASSEMBLY-COMPILE-RESULT.json').read_bytes())
assert prior['exit_code']==1 and not prior['application_started']
log=(E/'EXACT-V11-X86-CACHE-REPAIRED-ASSEMBLY-COMPILE.log').read_text(encoding='utf-8',errors='replace')
assert 'No cached version of com.apollographql.apollo:apollo-runtime-android:4.3.1' in log
assert 'No cached version of com.composables:core-android:1.37.0' in log
init=D/'resolve-diagnostic-artifacts.gradle'
assert not init.exists()
init.write_text('''gradle.projectsEvaluated {
  rootProject.tasks.register("resolveRuntimeDiagnosticArtifacts") {
    doLast {
      def artifacts = rootProject.project(":app").configurations.getByName("runtimeDiagnosticRuntimeClasspath").resolve()
      println("DIAGNOSTIC_DECLARED_ARTIFACTS_RESOLVED_COUNT=" + artifacts.size())
    }
  }
}
''',encoding='utf-8')
source=(B/'tools/run-v11-gradle-cache-repaired-configuration.py').read_text(encoding='utf-8')
source=source.replace('EXACT-V11-X86-CACHE-REPAIRED-CONFIGURATION','EXACT-V11-X86-DEPENDENCY-RESOLUTION')
source=source.replace('EXACT_V11_X86_CACHE_REPAIRED_CONFIGURATION','EXACT_V11_X86_DEPENDENCY_RESOLUTION')
assert source.count("':app:tasks','--stacktrace','--offline'")==1
source=source.replace("':app:tasks','--stacktrace','--offline'","'resolveRuntimeDiagnosticArtifacts','-I','../resolve-diagnostic-artifacts.gradle','--stacktrace'")
source=source.replace("'configuration_only':True,","'configuration_only':True,'dependency_download_only':True,")
source=source.replace('LOCAL_NATIVE_CONFIGURATION_PASS_NOT_COMPILED','LOCAL_NATIVE_DEPENDENCIES_RESOLVED_NOT_COMPILED')
target=B/'tools/run-v11-dependency-resolution.py';assert not target.exists()
target.write_text(source,encoding='utf-8')
print(json.dumps({'status':'DECLARED_DEPENDENCY_FETCH_PREPARED_NO_COMPILE',
 'sha256':hashlib.sha256(target.read_bytes()).hexdigest(),'eas_builds':0,'signer_access':False}))
