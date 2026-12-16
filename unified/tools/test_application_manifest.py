"""Synthetic file fixtures only. No RAM, database or process observation."""
from pathlib import Path
import hashlib,importlib.util,tempfile,unittest
from unittest.mock import patch
ROOT=Path(__file__).resolve().parent
spec=importlib.util.spec_from_file_location('manifest_policy',ROOT/'application_manifest.py')
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
class ManifestTests(unittest.TestCase):
    def fixture(self,root):
        names=sorted(m.REQUIRED)
        for name in names:
            p=root/name;p.parent.mkdir(parents=True,exist_ok=True);p.write_text('synthetic source\n')
        original=root/'SHA256SUMS.txt';original.write_text(''.join(sha(root/name)+'  '+name+'\n'for name in names))
        review=root/m.REVIEW_NAME;review.parent.mkdir(parents=True);review.write_bytes(original.read_bytes())
        return original,review
    def test_review_requires_exact_path_and_pin_and_preserves_baseline(self):
        with tempfile.TemporaryDirectory()as directory:
            root=Path(directory);old,review=self.fixture(root);pin=sha(old)
            with patch.object(m,'BASELINE_MANIFEST_PIN',pin):
                self.assertEqual(m.checked_manifest(root),len(m.REQUIRED))
                self.assertEqual(m.checked_manifest(root,str(review),sha(review)),len(m.REQUIRED))
                for path,value in ((str(review),'0'*64),(None,sha(review)),(str(review),None)):
                    with self.assertRaises(RuntimeError):m.checked_manifest(root,path,value)
                self.assertEqual(sha(old),pin)
    def test_review_can_admit_changed_current_source_only_with_its_exact_pin(self):
        with tempfile.TemporaryDirectory()as directory:
            root=Path(directory);old,review=self.fixture(root)
            with patch.object(m,'BASELINE_MANIFEST_PIN',sha(old)):
                p=root/'tools/registration-native.php';p.write_text('changed current synthetic source')
                with self.assertRaisesRegex(RuntimeError,'SOURCE_MANIFEST_MISMATCH'):m.checked_manifest(root)
                review.write_text(''.join(sha(root/name)+'  '+name+'\n'for name in sorted(m.REQUIRED)))
                self.assertEqual(m.checked_manifest(root,str(review),sha(review)),len(m.REQUIRED))
    def test_cannot_drop_baseline_or_harness_file(self):
        with tempfile.TemporaryDirectory()as directory:
            root=Path(directory);old,review=self.fixture(root)
            with patch.object(m,'BASELINE_MANIFEST_PIN',sha(old)):
                review.write_text('\n'.join(review.read_text().splitlines()[1:])+'\n')
                with self.assertRaisesRegex(RuntimeError,'DROP_BASELINE'):m.checked_manifest(root,str(review),sha(review))
    def test_private_duplicate_and_traversal_entries_rejected(self):
        with tempfile.TemporaryDirectory()as directory:
            p=Path(directory)/'manifest.txt'
            for name in ('../escape','/absolute','tools/../escape','C:/secret','backend/notifications.local.php','.env'):
                p.write_text('0'*64+'  '+name+'\n')
                with self.assertRaises(RuntimeError):m.entries(p)
            p.write_text(('0'*64+'  public.php\n')*2)
            with self.assertRaisesRegex(RuntimeError,'DUPLICATE'):m.entries(p)
    def test_changed_accepted_manifest_and_bad_source_are_stops(self):
        with tempfile.TemporaryDirectory()as directory:
            root=Path(directory);old,review=self.fixture(root)
            with patch.object(m,'BASELINE_MANIFEST_PIN','0'*64),self.assertRaisesRegex(RuntimeError,'BASELINE_MANIFEST_CHANGED'):
                m.checked_manifest(root,str(review),sha(review))
            with patch.object(m,'BASELINE_MANIFEST_PIN',sha(old)):
                (root/sorted(m.REQUIRED)[0]).unlink()
                with self.assertRaisesRegex(RuntimeError,'SOURCE_MANIFEST_MISMATCH'):m.checked_manifest(root,str(review),sha(review))
if __name__=='__main__':unittest.main(verbosity=2)
