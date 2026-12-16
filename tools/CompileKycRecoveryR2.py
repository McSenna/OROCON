from PrivateKycBuild import HOST,run
raise SystemExit(run('NATIVE-COMPILE-R2',['cmd.exe','/c','gradlew.bat',':oroconnect-kyc-native:compileDebugKotlin','--no-daemon','--no-scan','--max-workers=2','--stacktrace'],HOST/'android'))
