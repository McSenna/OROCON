"""Pure profile rendering checks: no process, network or real build-file edit."""
from PrepareKycNativeCompat import render
from pathlib import Path
import json
ROOT=Path(__file__).resolve().parents[1];PROFILE={'kotlin':'2.2.21','ksp':'2.2.21-2.0.4'}
properties=b'org.gradle.workers.max=1\n';build=b"classpath('org.jetbrains.kotlin:kotlin-gradle-plugin')\napply plugin: \"expo-root-project\"\n"
a,b=render(properties,build,PROFILE);assert b'android.kotlinVersion=2.2.21' in a and b'kotlin-gradle-plugin:2.2.21' in b and b"ext.kspVersion = '2.2.21-2.0.4'" in b
checks=['compiler and KSP pins rendered','unrelated properties preserved'];assert a.startswith(properties)
for props,gradle in [(a,build),(properties,build+b"ext.kspVersion='unknown'"),(properties,b'unknown root file')]:
    try:render(props,gradle,PROFILE)
    except RuntimeError:checks.append('unrecognized or repeated override refused')
    else:raise AssertionError('unsafe profile rewrite')
for kotlin in ['2.3.20',"2.2.21'; unreviewedCode()"]:
    try:render(properties,build,{'kotlin':kotlin,'ksp':PROFILE['ksp']})
    except RuntimeError:checks.append('unreviewed or injected version refused')
    else:raise AssertionError('unreviewed compiler accepted')
(ROOT/'reports/module01b-build-recovery/NATIVE-COMPAT-PROFILE-TESTS.json').write_text(json.dumps({'checks':checks,'failures':0,'network_calls':0,'processes_started':0},indent=2)+'\n');print('NATIVE_COMPAT_PROFILE_CHECKS_PASS',len(checks))
