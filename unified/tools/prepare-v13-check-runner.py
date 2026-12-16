from pathlib import Path
B=Path(__file__).resolve().parents[1];source=(B/'tools/run-android-v12-check.py').read_text()
source=source.replace('android-v12-20261210-r1','android-v13-20261210-r1').replace('check-android-v12-candidate.cjs','check-android-v13-candidate.cjs').replace('V12','V13').replace('VERSION12','VERSION13').replace('v12-release-export','v13-release-export')
out=B/'tools/run-android-v13-check.py';assert not out.exists();out.write_text(source)
print('V13_BOUNDED_CHECK_RUNNER_PREPARED_NO_BUILD')
