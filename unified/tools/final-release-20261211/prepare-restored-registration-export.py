"""Prepare a separate local check; never edit historical exports/build packets."""
from pathlib import Path
B=Path(__file__).resolve().parents[2]
s=(B/'tools/run-v15-hermes-export.py').read_text(encoding='utf-8')
s=s.replace("D=B/'docs/verification/v15-integration-20261210-r1'", "D=B/'docs/verification/restored-registration-export-20261211-r1';D.mkdir(exist_ok=False)")
s=s.replace('.build-private/v15-local-hermes-r1','.build-private/restored-registration-20261211-r1')
s=s.replace('V15_OFFLINE_HERMES_EXPORT_PASS','RESTORED_REGISTRATION_OFFLINE_HERMES_EXPORT_PASS')
s=s.replace('OFFLINE_V15_HERMES_EXPORT_STARTED_NO_APK_NO_EAS','RESTORED_REGISTRATION_HERMES_EXPORT_STARTED_NO_APK_NO_EAS')
p=B/'tools/run-restored-registration-export.py'
assert not p.exists(),'PRESERVE_EXISTING_EXPORT_TOOL'
p.write_text(s,encoding='utf-8')
print('LOCAL_ONLY_HERMES_CHECK_PREPARED')
