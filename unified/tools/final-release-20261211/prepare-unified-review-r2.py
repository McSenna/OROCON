"""Freeze public review source/evidence. No deploy operator, private input or build."""
from pathlib import Path, PurePosixPath
import hashlib, json, shutil, stat

B = Path(__file__).resolve().parents[2]
R = B / 'releases/final-runtime-integration-20261211-r2'
RECEIPT = B / 'docs/verification/FINAL-RUNTIME-INTEGRATION-REVIEW-20261211-r2.json'
assert not R.exists() and not RECEIPT.exists(), 'PRESERVE_EXISTING_REVIEW'
sha = lambda raw: hashlib.sha256(raw).hexdigest()
source = set()

def add(name):
    p = B / name
    assert p.is_file() and not p.is_symlink() and p.resolve().is_relative_to(B), 'PUBLIC_FILE_CUSTODY_REQUIRED'
    assert not any(x.lower() in {'.env', 'uploads', 'private', 'node_modules', 'vendor', '.git'} for x in p.relative_to(B).parts)
    assert '.private.' not in p.name.lower() and not p.name.lower().endswith(('.apk', '.jks', '.keystore', '.sql', '.env')), 'PRIVATE_OR_DUMP_EXCLUDED'
    source.add(p.relative_to(B).as_posix())

for directory in ['backend/config', 'backend/controllers', 'backend/helpers', 'backend/integration',
                  'backend/services', 'backend/migrations', 'backend/bin', 'backend/cron', 'backend/routes',
                  'backend/templates', 'backend/tests', 'frontend/src']:
    for p in (B / directory).rglob('*'):
        if p.is_file() and p.suffix in {'.php', '.json', '.js', '.jsx', '.css', '.ts', '.tsx', '.txt', '.html'}:
            add(p.relative_to(B).as_posix())
for name in ['backend/index.php', 'backend/unified-router.php', 'backend/composer.json', 'backend/composer.lock',
             'frontend/package.json', 'frontend/package-lock.json', 'frontend/vite.config.js',
             'frontend/postcss.config.js', 'frontend/tailwind.config.js', 'frontend/index.html']:
    add(name)
for p in (B / 'tools/final-release-20261211').glob('*'):
    if p.is_file() and p.suffix in {'.php', '.py'}:
        add(p.relative_to(B).as_posix())
for name in [
    'tools/build-final-basic-local.cjs', 'tools/local-development/run-final-basic-compile.py',
    'tools/local-development/refresh-final-basic.py',
    'tools/visual-final-basic-admin.cjs', 'tools/run-final-basic-admin-browser.py',
    'tools/local-development/check-basic-otp-regression-r2.cjs',
    'tools/local-development/run-basic-otp-regression-r2.py',
    'tools/local-development/check-final-basic-pending-r3.cjs',
    'tools/local-development/run-final-basic-pending-r3.py',
    'docs/FINAL-INTEGRATION-RELEASE-READINESS-20261211.txt',
    'docs/FINAL-INTEGRATION-RELEASE-READINESS-20261211.json',
    'docs/CURRENT-INTEGRATION-ACCEPTANCE-20261211.txt',
    'docs/BASIC-REGISTRATION-ACTIVATION-CHECKLIST.txt',
    'docs/TEXTBEE-CURRENT-REDMI-READINESS.txt',
    'docs/FINAL-RELEASE-COMPOSITION.json', 'docs/FINAL-MODULE-ACCEPTANCE.json',
    'docs/PRODUCTION-ISSUE-TRACKER.json',
    'docs/DOCUMENT-PDF-INTEGRATION-ACCEPTANCE-REPORT.txt',
    'docs/V15-INTEGRATION-ACCEPTANCE-REPORT.txt',
    'docs/verification/final-host-metadata-20261211-r1.json',
    'docs/verification/textbee-integration-20261211/live-acceptance-r1/RESULT.json',
    'docs/verification/local-development-20261210/BASIC-OTP-REGRESSION-20261211-r2.json',
    'docs/verification/local-development-20261210/FINAL-BASIC-FICTIONAL-WINDOW-r1.json',
    'docs/verification/local-development-20261210/FINAL-BASIC-UI-PENDING-r3.json',
    'docs/verification/local-development-20261210/FINAL-BASIC-UI-PENDING-RESOURCE-r3.json',
    'docs/verification/local-development-20261210/FINAL-BASIC-COMPILE-RESOURCE-r1.json',
    'docs/verification/local-development-20261210/FINAL-BASIC-LOCAL-REFRESH-r1.json',
    'docs/verification/local-development-20261210/REGISTRATION-ADMIN-OTP-BROWSER-BOUND-r10.json',
    'docs/verification/local-baseline-20261209/FINAL-BASIC-LOCAL-COMPILE.json',
    'docs/verification/local-baseline-20261209/FINAL-BASIC-LOCAL-SOURCE-INVENTORY.json',
    'docs/verification/local-development-20261210/registration-otp-real-browser-r10/RESULT.json',
    'docs/verification/local-development-20261210/registration-otp-real-browser-r10/registration-1440.png',
    'docs/verification/local-development-20261210/registration-otp-real-browser-r10/registration-390.png',
]:
    add(name)
for directory in ['docs/verification/final-runtime-20261211-r1',
                  'docs/verification/final-runtime-20261211-r2',
                  'docs/verification/final-runtime-20261211-r3',
                  'docs/verification/final-runtime-20261211-r4',
                  'docs/verification/final-admin-basic-20261211-r1']:
    for p in (B / directory).glob('*'):
        if p.is_file() and p.suffix in {'.json', '.log'}:
            add(p.relative_to(B).as_posix())

for name in [
 'tools/build-final-official-basic-r2.cjs','tools/local-development/run-final-official-basic-compile-r2.py',
 'tools/tests/unified-release-endpoints.test.cjs','docs/UNIFIED-RELEASE-RETURN-20261211.txt',
 'docs/OFFICIAL-RELEASE-ACTIVATION-DECISIONS.txt','docs/verification/unified-release-return-20261211-r1.json',
 'docs/verification/final-official-basic-20261211-r2/COMPILE.json','docs/verification/final-official-basic-20261211-r2/SOURCE-INVENTORY.json',
 'docs/verification/active-production-policy-owner-read-20261211-r2.json',
 'docs/verification/native-textbee-transport-20261211-r1.json','docs/verification/native-textbee-affected-20261211-r2/RESULT.json',
 'docs/verification/defense-expansion-withdrawn-20261211-r1/RESULT.json',
 'docs/verification/defense-expansion-withdrawn-20261211-r1/RESTORE-VERIFICATION.json',
 'docs/verification/defense-expansion-withdrawn-20261211-r1/ENDPOINT-REGRESSION-R2.json',
 'docs/verification/final-android-v15-review-20261211-r1.json',
 'docs/verification/final-admin-scope-20261211-r3/RECONCILED-RESULT.json',
]:
    add(name)
# Review-only source/test files are intentionally not a production web root.
# Obvious credential containers and real key/certificate bodies must never enter it.
for name in source:
    p = B / name
    if p.suffix != '.png':
        raw = p.read_bytes()
        assert b'-----BEGIN PRIVATE KEY-----\n' not in raw and b'-----BEGIN RSA PRIVATE KEY-----\n' not in raw, 'PRIVATE_KEY_MATERIAL_STOP'
        assert p.stat().st_size < 8 * 1024**2, 'REVIEW_FILE_BOUND_REQUIRED'

R.mkdir()
inventory = []
for name in sorted(source):
    raw = (B / name).read_bytes()
    out = R / 'review-source' / name
    out.parent.mkdir(parents=True, exist_ok=True)
    with out.open('xb') as f:
        f.write(raw)
    assert out.read_bytes() == raw
    inventory.append({'source': name, 'copy': out.relative_to(R).as_posix(), 'bytes': len(raw), 'sha256': sha(raw)})
(R / 'SOURCE-INVENTORY.json').write_text(json.dumps(inventory, indent=2) + '\n', encoding='utf-8')
(R / 'REVIEW-NOTES.txt').write_text('''OROCONNECT FINAL RUNTIME INTEGRATION - HELD REVIEW SNAPSHOT

Read review-source/docs/FINAL-INTEGRATION-RELEASE-READINESS-20261211.txt first.
This packet freezes source, tests and sanitized receipts for review. It is NOT
a web-root payload, deployment operator, approved policy, APK build authorization
or production activation. Do not upload the review-source directory as a site.
Tests/integration tooling must not become public production paths.

Main corrections: conditional independent basic registration runtime composition;
approved parser/quality/reviewer selection; manual review without a mandatory face
task; document/manual-activation post-commit SMS hooks; final core renderer bound
to the accepted Qwen pressure guard. Existing core appointment logic preserved.

22 affected backend suites and10 mounted admin tests pass. Actual compiled
localhost manual review and genuine Tesseract/captured local OTP pass. Prior real
Gmail/manual activation and physical v14/SMS evidence are preserved. Native basic
production and private cURL composition are NOT accepted by these local checks.

No credentials, active private config, database dump, signing material, APK or
compiled localhost assets are included. Dependency lockfiles identify the public
PHP/JS dependency versions; dependencies are not installed/copied by this packet.
Native deployment must verify extensions/dependencies and all manifest pins.

Frozen Android v15 remains separately preserved at android-v15-20261210-r1.
Its review SHA256 is336c0f326fcf35547ebd8f6d769e3e38d6f84e62f3d9b7efa7a9aa7d55e2c13c.
No signed v15 exists. No EAS build, live SMS, migration or deployment is executed.

Snapshot-relative checksums are in REVIEW-SHA256SUMS.txt. The externally saved
review receipt hashes that manifest; the manifest does not hash itself.
''', encoding='utf-8')
(R / 'DEPLOYMENT-SEQUENCE.HELD.txt').write_text('''HELD CONSOLIDATED DEPLOYMENT SEQUENCE - NO EXECUTION AUTHORIZATION

1. Review exact source snapshot and dependency locks. Resolve institutional basic
   registration items1-9 and three-document policy/template decisions in the
   consolidated checklists. Enhanced facial processing remains separately gated.
   Keep registration/SMS disabled in any source-only review environment.
2. Validate native production composition on the verified Ubuntu24.04 Apache/PHP
   stack with approved private policy artifacts: native HTTPS/vhost admission,
   origin/CSRF/session, route fences, Tesseract/profile/quality, cipher/storage,
   Gmail reservation/delivery, Masterlist/manual decision and normal login.
   Never make fictional approval flags real to bypass an admission test.
3. Review explicit TextBee service scope, current binding/quota and shared ledger.
   Accept native private transport and event dispatch independently; no new live
   SMS without separate authorization. Do not enable unattended retries/workers
   or reclaim uncertain reservations. Preserve Gmail and in-app channels.
4. Prepare final administrator assets with official HTTPS API and a reviewed
   capability profile. The current fictional localhost compilation is not an
   official build. Legacy enhanced analytics remain restricted unless separately
   admitted. Recheck actual compiled routes, roles, empty/error states and PDFs.
5. Diff existing production schema before any DDL. DocumentPdfSchema requires
   only document_pdf_artifacts/heads/events (3 additive tables), using verified
   INT UNSIGNED user/request references, InnoDB and bounded MEDIUMBLOB storage.
   No new SMS or basic manual-review schema change is required by this delta.
   Review foreign-key/types/collation/indexes/existing names and backup first.
   Never reset tables, overwrite existing PDFs, or assume IF NOT EXISTS is a
   compatibility check. Retain written artifact rows across any source rollback.
6. Reconfirm frozen v15/current mobile source, upgrade/version, original signer,
   official API and free allowance. Obtain ONE exact-manifest build approval;
   no paid fallback or automatic retry. Verify finished signed APK/checksum and
   preserve app data on update. Physically accept basic registration and regress
   v14 login/session, photos, navigation, appointments and service tracking.
7. Only after separate release approval, take and verify a CURRENT private full
   database/files/attachments/configuration backup at the release window. Preserve
   all existing encrypted backup sets, R11, Apache configs/download alias, Qwen
   guard and cgroup settings. Verify restore onto an isolated target, not live DB.
8. Prepare an immutable final source/asset release and a reviewed privileged
   operator bound to CURRENT Apache vhost hashes/source/config and core service
   state. Run configuration/PHP/API compatibility checks before atomic routing.
   Do not install Nginx/PHP-FPM or restart Qwen for a website change. Apply only
   approved additive migrations; enable only authorized capabilities/services.
9. On failed critical checks, preserve failure evidence and atomically restore
   previous Apache routing/configuration if changed. Do not restore the database
   blindly or delete new business transactions; use the reviewed compatibility
   plan. No automatic deployment/inference/SMS retry.
10. Verify authorized live login, reads, exact existing appointment, notifications,
    document/PDF permissions, policies and admin statistics. Use existing records
    and approved test procedures; no fictional production residents/transactions.
11. After physical APK acceptance AND publication authorization, publish only the
    verified signed artifact through the stable existing download alias/button.
    Re-download externally; compare byte count/SHA256/package/code/original signer.
    Update the availability notice/version only when the accepted APK is public.

PENDING: approved policies, actual native basic/private transport acceptance,
official frontend compile/profile, reviewed migration/operator/current backup,
separately authorized signed v15 build/device acceptance and final deployment/
registration/notification/publication authorization. R11 remains active.
''', encoding='utf-8')

compile=json.loads((B/'docs/verification/final-official-basic-20261211-r2/COMPILE.json').read_bytes())
built=B/compile['output_directory'];public=R/'held-official-assets';public.mkdir()
for name,expected in [('index.html',compile['index_sha256'])]+[(v['route'].lstrip('/'),v['sha256'])for v in compile['assets']]:
    raw=(built/name).read_bytes();assert sha(raw)==expected
    target=public/name;target.parent.mkdir(parents=True,exist_ok=True);target.write_bytes(raw)
(R/'CURRENT-UNIFIED-RELEASE.txt').write_text('Read review-source/docs/UNIFIED-RELEASE-RETURN-20261211.txt first.\nNo defense route/APK/backend/database is active or included. held-official-assets uses the original official API;final compiled-browser acceptance and release authorization remain. These are reviewed assets,not an authorized deployment operator. No private policies,keys or database contents included. Historical v15 stays unchanged;one official signed build authorization remains unused.\n',encoding='utf-8')
files = sorted(p for p in R.rglob('*') if p.is_file())
manifest = ''.join(sha(p.read_bytes()) + '  ' + p.relative_to(R).as_posix() + '\n' for p in files)
mp = R / 'REVIEW-SHA256SUMS.txt'
mp.write_text(manifest, encoding='utf-8', newline='\n')
for line in manifest.splitlines():
    digest, name = line.split('  ', 1)
    assert sha((R / name).read_bytes()) == digest
assert all(sha((B / row['source']).read_bytes()) == row['sha256'] for row in inventory), 'SOURCE_CHANGED_DURING_REVIEW'
result = {'status': 'FINAL_RUNTIME_SOURCE_REVIEW_FROZEN_NOT_DEPLOYABLE',
          'path': R.relative_to(B).as_posix(), 'manifest_sha256': sha(mp.read_bytes()),
          'public_review_source_files': len(inventory), 'manifest_files': len(files),
          'bytes': sum(p.stat().st_size for p in files) + mp.stat().st_size,
          'native_production_acceptance': False, 'new_eas_builds': 0, 'new_live_sms': 0,
          'production_changed': False, 'compiled_localhost_assets_included': False, 'held_official_api_assets_included': True, 'defense_architecture_included': False,
          'private_configuration_included': False, 'production_deployable': False}
RECEIPT.write_text(json.dumps(result, indent=2) + '\n', encoding='utf-8')
print(json.dumps(result))
