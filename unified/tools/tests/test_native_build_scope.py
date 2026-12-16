"""Offline native handoff admission; no export, Gradle, EAS, network or writes."""
import ast
import hashlib
import json
from pathlib import Path
import unittest

ROOT=Path(__file__).resolve().parents[2]
TREE=ast.parse((ROOT/'tools/prepare-build-scope.py').read_text(encoding='utf-8'))
FUNCTION=next(n for n in TREE.body if isinstance(n,ast.FunctionDef) and n.name=='reviewed_native_host')
NAMESPACE={}
exec(compile(ast.Module(body=[FUNCTION],type_ignores=[]),'actual-native-host-admission','exec'),NAMESPACE)
admitted=NAMESPACE['reviewed_native_host']
NAME='android/app/src/main/java/com/oroconnect/mobile/kycdev/MainActivity.kt'

class NativeBuildScopeTests(unittest.TestCase):
    def test_actual_security_patch_matches_retained_provenance(self):
        records=json.loads((ROOT/'docs/FINAL-INTEGRATION-SOURCE.json').read_text())
        record=next(r for r in records if r['path']=='mobile/'+NAME)
        actual=hashlib.sha256((ROOT/'mobile'/NAME).read_bytes()).hexdigest()
        self.assertEqual(actual,record['after_sha256'])
        self.assertTrue(admitted(NAME,actual,{}))

    def test_unknown_hash_or_name_cannot_be_whitelisted(self):
        for name,digest in [(NAME,'0'*64),(NAME+'.bak','b4c5548199daea95e348eef1ccf97a9a48149b555c85eb869d8147b2fd66075b'),('android/app/unknown.kt','a'*64)]:
            self.assertFalse(admitted(name,digest,{name:digest}))

    def test_existing_gradle_and_manifest_review_remains_required(self):
        for name in ['android/app/build.gradle','android/app/src/main/AndroidManifest.xml']:
            self.assertFalse(admitted(name,'a'*64,{}))
            self.assertFalse(admitted(name,'a'*64,{name:'b'*64}))
            self.assertTrue(admitted(name,'a'*64,{name:'a'*64}))

if __name__=='__main__':unittest.main()
