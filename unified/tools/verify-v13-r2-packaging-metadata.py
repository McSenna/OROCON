"""Inspect the already verified final APK for the exact resource-merge correction."""
from pathlib import Path
import hashlib,json,zipfile
B=Path(__file__).resolve().parents[1];R=B/'releases/android-v13-20261210-r2';O=R/'APK-PACKAGING-METADATA.json';assert not O.exists()
v=json.loads((R/'APK-VERIFICATION.json').read_bytes());cookie=json.loads((R/'APK-COOKIE-LINKAGE.json').read_bytes());assert v['preserved_signer_matches']is True and v['version_code']==13 and cookie['sha256']==v['sha256']and not cookie['legacy_missing_util_reference_dex']
apk=R/v['filename']
with apk.open('rb')as f:assert hashlib.file_digest(f,'sha256').hexdigest()==v['sha256']
with zipfile.ZipFile(apk)as z:
 names=z.namelist();assert 'META-INF/versions/9/OSGI-INF/MANIFEST.MF'not in names
 services=[n for n in names if n.startswith('META-INF/services/')and not n.endswith('/')]
 assert 'AndroidManifest.xml'in names and 'assets/index.android.bundle'in names and 'resources.arsc'in names
result={'status':'SIGNED_V13_RESOURCE_MERGE_CORRECTION_PACKAGING_PASS','build_id':v['build_id'],'sha256':v['sha256'],'exact_conflicting_osgi_resource_absent':True,'android_manifest_hermes_resources_present':True,'service_descriptor_count':len(services),'corrected_cookie_and_camera_class_proof':'APK-COOKIE-LINKAGE.json','android_runtime_tested':False,'production_changed':False}
O.write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result))
