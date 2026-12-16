"""Reuse the fixed-symbol original DEX parser for the owner-identified v10 APK."""
from pathlib import Path
B=Path(__file__).resolve().parents[1];p=B/'tools/audit-v10-startup-dex.py'
assert not p.exists(),'PRESERVE_PREVIOUS_V10_PARSER'
s=(B/'tools/audit-v11-startup-dex.py').read_text(encoding='utf-8')
changes={
 'v11-startup-dex-r1':'v10-startup-dex-r1',
 "B/'releases/android-20261209-r6/OroConnect-1.0.0-v11-arm64.apk'":"Path('C:/Users/USER/Downloads/application-f61f832c-1db6-423b-9612-970c4abfc81e.apk')",
 'a9dce84d651dea51d81b531f7b4c2ef4ccb1fe49e46faf302e911a8418e98925':'ea57c366ee733b2a9ca67d52beabf52ecedda14c425a908d7eb9ed79dd5b7bb9',
 'com.oroconnect.mobile.kycdev.':'com.oroconnect.mobile.',
 "'11':11":"'10':10",
 'EXACT_PUBLISHED_V11':'EXACT_OWNER_IDENTIFIED_V10',
 'EXACT-V11-STARTUP-DEX-AUDIT.json':'EXACT-V10-STARTUP-DEX-AUDIT.json',
 'classes(?:[2-9][0-9]*)?':'classes(?:[1-9][0-9]*)?'}
for before,after in changes.items():assert before in s;s=s.replace(before,after)
p.write_text(s,encoding='utf-8');print('ORIGINAL_V10_FIXED_SYMBOL_DEX_PARSER_PREPARED')
