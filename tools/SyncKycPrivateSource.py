"""Sync development sources, never dependencies or generated native host files."""
import shutil
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1];SOURCE=ROOT/'mobile';HOST=ROOT/'.build/kyc-recovery-host'
assert HOST.is_dir() and not HOST.is_junction() and not (HOST/'node_modules').is_junction()
for p in SOURCE.iterdir():
    if p.is_file() and not p.name.startswith('.env') and p.suffix not in {'.apk','.jks','.keystore'}:shutil.copy2(p,HOST/p.name)
for name in ['src','assets','modules','tests','plugins']:shutil.copytree(SOURCE/name,HOST/name,dirs_exist_ok=True)
print('KYC_PRIVATE_SOURCE_SYNCED_DEPENDENCIES_UNCHANGED')
