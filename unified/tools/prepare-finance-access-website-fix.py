"""Freeze a frontend-only financial access notice over the deployed read fixes.

No financial permissions, backend code, database or account state is changed.
"""
from pathlib import Path
import ast
import hashlib
import io
import json
import shutil
import tarfile

BASE = Path(__file__).resolve().parents[1]
PRIOR = BASE / 'releases/production-read-fixes-20261209-r1'
OUT = BASE / 'releases/production-finance-access-20261209-r1'
COMPILED = BASE / 'frontend/.build-private/finance-access-compile-20261209-r1'


def sha(raw):
    return hashlib.sha256(raw).hexdigest()


def encoded(value):
    return (json.dumps(value, separators=(',', ':')) + '\n').encode()


def main():
    assert not OUT.exists(), 'PRESERVE_EXISTING_PACKET'
    assert sha((PRIOR / 'REVIEW-SHA256SUMS.txt').read_bytes()) == '7b9f59f30dd761e6e413f7e5da9a4068b6ca67042cbe270e2675785bcee06b5e'
    for line in (PRIOR / 'REVIEW-SHA256SUMS.txt').read_text().splitlines():
        pin, name = line.split('  ', 1)
        assert sha((PRIOR / name).read_bytes()) == pin
    old = json.loads((BASE / 'tools/production-cutover-r1/SOURCE-INVENTORY.json').read_bytes())
    inventory = {v['path']: v for v in old}
    for v in json.loads((PRIOR / 'PATCH-INVENTORY.json').read_bytes()):
        inventory[v['path']] = v
    assert len(inventory) == 630
    base_inventory = encoded(list(inventory.values()))
    replacements = {}
    for p in COMPILED.rglob('*'):
        if not p.is_file():
            continue
        name = 'public/' + p.relative_to(COMPILED).as_posix()
        if name not in inventory or sha(p.read_bytes()) != inventory[name]['sha256']:
            replacements[name] = p
    assert len(replacements) == 2 and 'public/index.html' in replacements
    javascript = next(n for n in replacements if n.endswith('.js'))
    assert 'Payment records and financial actions are restricted for this account.' in replacements[javascript].read_text(encoding='utf-8')
    OUT.mkdir()
    members, patches = [], []
    for name, p in replacements.items():
        dest = OUT / 'payload' / name
        dest.parent.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(p, dest)
        patches.append({'path': name, 'bytes': dest.stat().st_size, 'sha256': sha(dest.read_bytes())})
        members.append('payload/' + name)
    (OUT / 'BASE-SOURCE-INVENTORY.json').write_bytes(base_inventory)
    (OUT / 'PATCH-INVENTORY.json').write_bytes(encoded(patches))
    members.append('PATCH-INVENTORY.json')
    operator = (PRIOR / 'operator.py').read_text(encoding='utf-8')
    operator = operator.replace("ROOT=Path('/root/oroconnect-backups/official-read-fixes-20261209-r1')", "ROOT=Path('/root/oroconnect-backups/official-finance-access-20261209-r1')")
    operator = operator.replace("BASE=Path('/opt/oroconnect-official-release-20261209-r2')", "BASE=Path('/opt/oroconnect-official-release-20261209-r3')")
    operator = operator.replace("NEXT=Path('/opt/oroconnect-official-release-20261209-r3')", "NEXT=Path('/opt/oroconnect-official-release-20261209-r4')")
    operator = operator.replace("CUTOVER=Path('/root/oroconnect-backups/official-cutover-20261209-r1')", "CUTOVER=Path('/root/oroconnect-backups/official-read-fixes-20261209-r1')")
    operator = operator.replace("BASE_MANIFEST='a5be2471e687769c93157d0a88424f1f44abb09f4af30ece112220690557af7a'", "BASE_MANIFEST='" + sha(base_inventory) + "'")
    operator = operator.replace('VHOSTS={', 'ORIGINAL_VHOSTS={', 1)
    tree = ast.parse(operator)
    function = next(n for n in tree.body if isinstance(n, ast.FunctionDef) and n.name == 'patched_vhost')
    lines = operator.splitlines(keepends=True)
    lines[function.lineno - 1:function.end_lineno] = ['''def prior_vhost_pins():
    # Derive the exact live vhosts from pinned, preserved pre-patch bytes and
    # the already executed first patch's deterministic routing/header transform.
    expected={}
    before=b'/opt/oroconnect-official-release-20261209-r2'
    after=BASE.as_posix().encode()
    for name,pin in ORIGINAL_VHOSTS.items():
        raw=trusted(CUTOVER/(name+'.before'),pin,0o600)
        marker=b'<Directory "'+after+b'/public">\\n'
        updated=raw.replace(before,after)
        require(updated.count(marker)==1,'PRIOR_PUBLIC_DIRECTORY_REQUIRED')
        updated=updated.replace(marker,marker+b'<Files "index.html">\\nHeader always set Cache-Control "no-cache, must-revalidate"\\n</Files>\\n')
        expected[name]=sha(updated)
    return expected

def patched_vhost(raw):
    old=BASE.as_posix().encode();new=NEXT.as_posix().encode()
    require(old in raw and new not in raw,'BASE_ROUTING_REQUIRED')
    require(raw.count(b'Header always set Cache-Control "no-cache, must-revalidate"')==1,'EXISTING_CACHE_POLICY_REQUIRED')
    return raw.replace(old,new)
''']
    operator = ''.join(lines)
    operator = operator.replace("trusted(CUTOVER/'SOURCE-INVENTORY.json',BASE_MANIFEST,0o400)", "trusted(CUTOVER/'SUPPLEMENTAL-SOURCE-INVENTORY.json',BASE_MANIFEST,0o600)")
    operator = operator.replace("name in ('backend/services/DocumentQueueService.php','backend/services/DocumentFinanceService.php','public/index.html')", "name == 'public/index.html'")
    operator = operator.replace("require(len(patches)==4,'EXACT_FOUR_FILE_UPDATE_REQUIRED')", "require(len(patches)==2,'EXACT_TWO_PUBLIC_FILE_UPDATE_REQUIRED')\n        VHOSTS=prior_vhost_pins()")
    operator = operator.replace("'.oro-read-fixes-r1.tmp'", "'.oro-finance-access-r1.tmp'")
    operator = operator.replace('TARGETED_READ_FIX', 'FRONTEND_FINANCE_ACCESS')
    compile(operator, 'reviewed_finance_frontend_operator', 'exec')
    (OUT / 'operator.py').write_text(operator, encoding='utf-8', newline='\n')
    members.append('operator.py')
    notes = '''FINANCIAL ACCESS NOTICE -- TWO PUBLIC FILES ONLY
Official website and existing oro_live_v2 remain the final destination.
The observed services/receipts403 is an intentional verified-account restriction.
Preserved unverified admin1 has core-service compatibility, not financial access.
No account verification rewrite or receipt/cashier permission is authorized here.
Only public index.html and a new hashed JS asset change. The finance page uses
the existing authenticated account state to show an access notice instead of
requesting protected financial records for an ineligible account. Public prices
remain readable. A fresh server403 also hides financial controls without retry.
All backend authorization, ownership, fee, mutation, payment and policy checks
remain byte-identical. Existing eligible staff controls passed focused tests.
21 frontend tests passed; official production compile passed.
The guarded operator verifies all630 current source files and private config,
copies the source into a new immutable release, updates existing vhosts together,
configtests, gracefully reloads Apache and verifies local HTTPS/security gates.
It preserves old assets, source, routing snapshots, DB, credentials and models.
Failure restores only prior routes; no database restoration or automatic retry.
No SQL/migration/account mutation/model operation/paid service/APK publication.
'''
    (OUT / 'RUN-SHEET.txt').write_text(notes, encoding='utf-8', newline='\n')
    members.append('RUN-SHEET.txt')
    review = ''.join(sha((OUT / n).read_bytes()) + '  ' + n + '\n' for n in sorted(members))
    (OUT / 'REVIEW-SHA256SUMS.txt').write_text(review, encoding='utf-8', newline='\n')
    with tarfile.open(OUT / 'patch.tar', 'x', format=tarfile.USTAR_FORMAT) as tar:
        for name in sorted(members + ['REVIEW-SHA256SUMS.txt']):
            raw = (OUT / name).read_bytes()
            info = tarfile.TarInfo(name)
            info.size = len(raw); info.mode = 0o400; info.uid = info.gid = 0; info.mtime = 0
            tar.addfile(info, io.BytesIO(raw))
    transfer = ''.join(sha((OUT / n).read_bytes()) + '  ' + n + '\n' for n in ['patch.tar', 'REVIEW-SHA256SUMS.txt'])
    (OUT / 'TRANSFER-SHA256SUMS.txt').write_text(transfer, encoding='utf-8', newline='\n')
    result = {'status': 'FRONTEND_FINANCE_ACCESS_PACKET_PREPARED_NO_UPLOAD',
        'review_sha256': sha(review.encode()), 'archive_sha256': sha((OUT / 'patch.tar').read_bytes()),
        'archive_bytes': (OUT / 'patch.tar').stat().st_size, 'application_leaves': 2,
        'base_manifest_sha256': sha(base_inventory), 'backend_changed': False,
        'database_changed': False, 'permissions_granted': False}
    (OUT / 'PREPARATION.json').write_bytes(encoded(result))
    print(json.dumps(result))


if __name__ == '__main__':
    main()
