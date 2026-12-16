"""Compile-only host inside this workbench. No acceptance lab/app/install/provider.
Never use a production signing key. Public build dependency downloads only.
"""
import json
import os
from pathlib import Path
import shutil
import subprocess

ROOT = Path(__file__).resolve().parents[1]
HOST = ROOT / '.build/kyc-native-private-host'
REPORT = ROOT / 'reports/module01b-genuine-integration'

def main():
    if HOST.exists():
        raise RuntimeError('NATIVE_HOST_ALREADY_EXISTS_REVIEW_NO_AUTOMATIC_RETRY')
    HOST.mkdir(parents=True)
    mobile = ROOT / 'mobile'
    for name in ['package.json', 'package-lock.json', 'app.json', 'app.config.js']:
        shutil.copy2(mobile / name, HOST / name)
    shutil.copytree(mobile / 'assets', HOST / 'assets')
    shutil.copytree(mobile / 'modules', HOST / 'modules')
    # Gradle included builds write into dependency package directories. A junction
    # is therefore NOT safe isolation, even without npm install. Copy dependencies
    # physically for native builds; never change the shared baseline dependency tree.
    shutil.copytree((mobile/'node_modules').resolve(), HOST/'node_modules',symlinks=False)
    if (HOST/'node_modules').resolve()==(mobile/'node_modules').resolve():
        raise RuntimeError('NATIVE_DEPENDENCY_COPY_NOT_ISOLATED')
    (HOST/'index.js').write_text('// Compile-only host; never launched.\n')
    env=os.environ.copy()
    env.update({'CI':'1','EXPO_OFFLINE':'1','EXPO_NO_TELEMETRY':'1','EXPO_NO_DOTENV':'1',
        'OROCONNECT_KYC_DEVELOPMENT_BUILD':'1','EAS_BUILD_PROFILE':'kyc-development',
        'JAVA_HOME':'C:/Program Files/Android/Android Studio/jbr',
        'ANDROID_HOME':str(Path.home()/'AppData/Local/Android/Sdk'),
        'GRADLE_USER_HOME':str(ROOT/'.build/gradle-native-private-cache'),
        'EXPO_HOME':str(ROOT/'.build/expo-cache'), 'npm_config_cache':str(ROOT/'.build/npm-cache')})
    cmd=['node','node_modules/expo/bin/cli','prebuild','--no-install','--platform','android','--skip-dependency-update','react-native,react']
    p=subprocess.run(cmd,cwd=HOST,env=env,capture_output=True,text=True,timeout=240)
    (REPORT/'NATIVE-PRIVATE-PREBUILD.txt').write_text(p.stdout+p.stderr)
    (REPORT/'NATIVE-PRIVATE-PREBUILD.json').write_text(json.dumps({'exit_code':p.returncode,'command':cmd,'host':str(HOST),'installed_apk':False,'provider_calls':0},indent=2)+'\n')
    print((p.stdout+p.stderr)[-2000:]);print('NATIVE_PREBUILD_EXIT_CODE='+str(p.returncode))
    if p.returncode:
        return
    android=HOST/'android'
    (android/'local.properties').write_text('sdk.dir='+env['ANDROID_HOME'].replace('\\','/')+'\n')
    with (android/'gradle.properties').open('a') as f:
        f.write('\nandroid.builder.sdkDownload=false\norg.gradle.daemon=false\nkotlin.compiler.execution.strategy=in-process\n')
    command=['cmd.exe','/c','gradlew.bat',':oroconnect-kyc-native:compileDebugKotlin','--no-daemon','--no-scan','--max-workers=2','--stacktrace']
    p=subprocess.run(command,cwd=android,env=env,capture_output=True,text=True,timeout=600)
    (REPORT/'NATIVE-PRIVATE-COMPILE.txt').write_text(p.stdout+p.stderr)
    (REPORT/'NATIVE-PRIVATE-COMPILE.json').write_text(json.dumps({'exit_code':p.returncode,'command':command,'apk_built':False,'apk_installed':False,'provider_calls':0},indent=2)+'\n')
    print((p.stdout+p.stderr)[-3500:]);print('NATIVE_COMPILE_EXIT_CODE='+str(p.returncode))

if __name__=='__main__':
    main()
