from pathlib import Path
B=Path(__file__).resolve().parents[1];out=B/'tools/read-android-v14-status-light.py';assert not out.exists()
raw=(B/'tools/read-android-v13-r2-status-light.py').read_text(encoding='utf-8').replace('android-v13-20261210-r2','android-v14-20261210-r1').replace('OroV13LightStatus','OroV14LightStatus').replace("b['appBuildVersion']=='13'","b['appBuildVersion']=='14'").replace("'version_code':'13'","'version_code':'14'")
out.write_text(raw,encoding='utf-8');print('EXISTING_V14_READONLY_READER_PREPARED_NO_BUILD')
