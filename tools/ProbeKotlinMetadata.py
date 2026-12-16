"""Small compiler compatibility probe before rebuilding the Android framework.
Only official public artifacts; compiles a synthetic Json reference, no app run.
"""
from PrivateKycBuild import ROOT,HOST,REPORT,run
PROBE=ROOT/'.build/kyc-kotlin-metadata-probe';PROBE.mkdir(exist_ok=False)
(PROBE/'settings.gradle').write_text("rootProject.name='synthetic-kotlin-metadata-probe'\n")
(PROBE/'gradle.properties').write_text('org.gradle.jvmargs=-Xmx256m -XX:MaxMetaspaceSize=256m\norg.gradle.daemon=false\norg.gradle.workers.max=1\n')
(PROBE/'build.gradle').write_text("""plugins { id 'base' }
repositories { mavenCentral() }
configurations { compilerRuntime; probeRuntime }
dependencies {
  compilerRuntime 'org.jetbrains.kotlin:kotlin-compiler-embeddable:2.2.21'
  probeRuntime 'org.jetbrains.kotlin:kotlin-stdlib:2.3.20'
  probeRuntime 'org.jetbrains.kotlinx:kotlinx-serialization-json-jvm:1.11.0'
}
tasks.register('verifyMetadata', JavaExec) {
  classpath = configurations.compilerRuntime
  mainClass = 'org.jetbrains.kotlin.cli.jvm.K2JVMCompiler'
  maxHeapSize = '512m'
  args '-no-stdlib', '-no-reflect', '-classpath', configurations.probeRuntime.asPath,
       '-d', layout.buildDirectory.dir('probe').get().asFile.absolutePath,
       file('SyntheticProbe.kt').absolutePath
}
""")
(PROBE/'SyntheticProbe.kt').write_text('import kotlinx.serialization.json.Json\nfun syntheticMetadataProbe(): String = Json.toString()\n')
raise SystemExit(run('NATIVE-COMPILE-CACHED-METADATA-PROBE',['cmd.exe','/c',str(HOST/'android/gradlew.bat'),'verifyMetadata','--no-daemon','--no-scan','--max-workers=1','--stacktrace'],PROBE))
