"""Reconcile current evidence; does not activate, build, migrate or deploy."""
from pathlib import Path
import hashlib, json

B = Path(__file__).resolve().parents[2]
D = B / 'docs'
PACKET = 'releases/final-runtime-integration-20261211-r1'
REPORT = 'docs/FINAL-INTEGRATION-RELEASE-READINESS-20261211.txt'
def load(name):
    return json.loads((D / name).read_bytes())
def save(name, value):
    (D / name).write_text(json.dumps(value, indent=2, ensure_ascii=False) + '\n', encoding='utf-8')
def put(name, text):
    (D / name).write_text(text.strip() + '\n', encoding='utf-8')
def pin(name):
    return hashlib.sha256((B / name).read_bytes()).hexdigest()

backend = load('verification/final-runtime-20261211-r4/RESULT.json')
admin = load('verification/final-admin-basic-20261211-r1/RESULT.json')
browser = load('verification/local-development-20261210/registration-otp-real-browser-r10/RESULT.json')
assert backend['status'] == admin['status'] == 'PASS'
assert len(backend['tests']) == 22 and admin['passed'] == 10
assert browser['status'] == 'ACTUAL_COMPILED_BASIC_MANUAL_REVIEW_BROWSER_PASS'
assert all(pin(name) == digest for name, digest in backend['source_sha256'].items()), 'AFFECTED_SOURCE_CHANGED'
for name, expected in {
    'releases/android-v15-20261210-r1/REVIEW-SHA256SUMS.txt': '336c0f326fcf35547ebd8f6d769e3e38d6f84e62f3d9b7efa7a9aa7d55e2c13c',
    'releases/android-v15-20261210-r1/PUBLIC-SOURCE.tar': 'a38ac22a908a53e23715ad6f11cab36386f52902a90ea4b7ea5d3794a2b74dd8',
}.items():
    assert pin(name) == expected, 'FROZEN_ANDROID_CHANGED'

basic = {
    'status': 'SOURCE_CONDITIONALLY_WIRED_DEFAULT_DISABLED_NATIVE_ACCEPTANCE_HELD',
    'source_dispatcher_wired': True,
    'native_production_composition_tested': False,
    'public_registration_enabled': False,
    'affected_backend_suites': 22,
    'mounted_admin_tests': 10,
    'local_compiled_browser': 'PASS_1440_AND_390_ACTUAL_PHP_MARIADB',
    'local_actual_ocr_otp': 'PASS_TESSERACT_TYPESCRIPT_CAPTURED_OTP',
    'local_new_fictional_pending_accounts': 1,
    'local_service_records_created': 0,
    'real_email_sent_this_followup': 0,
    'prior_genuine_gmail_activation_acceptance': 'PRESERVED_LOCAL_FICTIONAL_IDENTITY',
    'native_basic_capture_otp_activation_and_physical_v15': 'NOT_TESTED',
    'production_changed': False,
    'evidence': [
        'docs/verification/final-runtime-20261211-r4/RESULT.json',
        'docs/verification/final-admin-basic-20261211-r1/RESULT.json',
        'docs/verification/local-development-20261210/BASIC-OTP-REGRESSION-20261211-r2.json',
        'docs/verification/local-development-20261210/FINAL-BASIC-UI-PENDING-r3.json',
        'docs/verification/local-development-20261210/registration-otp-real-browser-r10/RESULT.json',
    ],
    'remaining': 'Institutional items1-9, approved private native configuration, actual Linux HTTPS/runtime/SMTP/evidence/database acceptance, final official frontend profile, signed basic APK and physical acceptance.',
}
sms = {
    'controlled_live_delivery': 'PASS_PROVIDER_DELIVERED_OWNER_RECEIVED',
    'source_post_commit_hooks': 'CONNECTED_DOCUMENT_UPDATES_AND_VERIFIED_MANUAL_ACTIVATION',
    'five_scope_database_outbox_native_ledger': 'PASS_INERT_PROVIDER_ONLY_45_CHECKS',
    'native_private_curl_composition': 'NOT_TESTED',
    'automatic_worker_enabled': False,
    'production_enabled': False,
    'additional_live_sms': 0,
    'evidence': 'docs/verification/final-runtime-20261211-r4/RESULT.json',
    'live_acceptance': 'docs/verification/textbee-integration-20261211/live-acceptance-r1/RESULT.json',
}
holds = [
    'Basic runtime is conditionally connected in source, with default denial retained. Actual approved native HTTPS/Linux/private SMTP/Tesseract/evidence/database composition remains unexecuted; do not substitute the fictional adapter or fabricate admission flags.',
    'Institutional registration items1-9: eligible public registration, accepted ID editions/sides/fields, notices and consent, Gmail custody, authoritative Masterlist/matching, retention, evidence access, encryption/key custody and named manual reviewers/activation procedure.',
    'For each document: approved requirements, eligibility, policy reference/version, current fee or explicit approved free policy, automatic/manual processing, financial staff and physical payment/pickup rules. Templates need approved wording/year/paper/signatory/control-number semantics.',
    'Final official-origin administrator build/profile and complete source/dependency/security review; legacy enhanced OCR/face analytics are not admitted by the closed basic route set and must remain restricted until separately reviewed.',
    'Native private TextBee transport/dispatcher acceptance and explicit service scope/quota/key/ledger approval. Generic physical SMS PASS is not proof that native production service workers ran. No further live SMS without separate authorization.',
    'Compare existing production document-PDF schema and types, then review the three-table additive migration, dependency installation and rollback. No production migration or new backup was executed this turn.',
    'Complete current pre-cutover backup/restore and guarded Apache routing/rollback preparation at the authorized release window. Preserve existing R11 and Qwen pressure/cgroup protections.',
    'Separate exact-manifest free EAS build approval, fresh allowance/signer/version checks, signed v15 package/checksum verification and physical basic registration/device regression. No signed v15 APK exists.',
    'Physical paper printing and production-authorized document/mobile flow acceptance; then separate production activation, deployment and APK publication authorization.',
]
status = {
    'status': 'FINAL_SOURCE_INTEGRATION_LOCAL_PASS_RELEASE_HELD',
    'report': REPORT,
    'review_packet': PACKET,
    'production_base': 'R11_PRESERVED',
    'verified_production_stack': 'UBUNTU_24_04_APACHE_MARIADB_NOT_NGINX_OR_FPM',
    'host_evidence': 'docs/verification/final-host-metadata-20261211-r1.json',
    'basic': basic, 'textbee': sms,
    'resident_service_history': 'PRIOR_ACTUAL_LOCAL_DATABASE_COMPILED_UI_AND_EXACT_LINK_PASS_PRESERVED',
    'document_pdfs': 'THREE_TYPES_LOCAL_GENERATION_REVIEW_DOWNLOAD_IMMUTABLE_REPRINT_PICKUP_PASS_PRESERVED',
    'physical_v14': 'PRESERVED_STARTUP_LOGIN_SESSION_NAVIGATION_CALENDAR_OROBOT_PHOTO_UPLOAD_ADMIN_VIEW_PASS',
    'new_eas_builds': 0, 'new_live_sms': 0, 'new_real_emails': 0,
    'production_changed': False, 'production_migration_executed': False,
    'website_download_changed': False, 'public_registration_enabled': False,
    'deployable': False, 'remaining': holds,
}
save('FINAL-INTEGRATION-RELEASE-READINESS-20261211.json', status)
put('FINAL-INTEGRATION-RELEASE-READINESS-20261211.txt', '''
OROCONNECT FINAL INTEGRATION / HELD RELEASE REVIEW - 2026-12-11

CURRENT RESULT
Basic OCR/manual registration is now conditionally connected through the shared
configuration, native HTTPS admission, origin/security rules, router, runtime
factory, approved parser/image-quality policy, assigned reviewer and protected
evidence/correction/manual-decision paths. It remains disabled without the pinned
private server policy and institutional approval. Enhanced facial verification is
not loaded for basic registration. This is source integration, not an executed
production registration acceptance.

The administrator manual-review interface no longer requests enhanced facial task
data for basic submissions. The actual new compiled localhost frontend passed
normal captured-OTP admin authentication and PHP/MariaDB review at1440/390px,
with no overflow, render exceptions, browser writes or identity image requests.
Both screenshots were visually inspected. They show the upper review/field
layout; lower decision controls were verified by DOM, not a separate screenshot.
Genuine Tesseract, TypeScript review, required correction reason, bound captured
OTP and secure submission created one fictional pending account. It remains
pending; no new service record or real email/SMS was created. The only changed
local policy was renewal of an expired fictional-only12-hour test window, with
the original private configuration and protected owner ACLs preserved. This is
not institutional approval. Prior genuine Gmail/manual activation/login evidence
is reused, not claimed repeated against the native production adapter.

SMS source now connects committed document updates and verified manual account
activation to the existing protected TextBee transport/outbox. Appointment,
complaint and pickup callbacks retain their committed delivery identities. Five
service scopes pass SQLite/outbox/native durable file-ledger tests with an inert
provider. Reservations are persisted before POST; unknown delivery is never
retried, stale document versions are refused, and quota/recipient/scope guards
remain. No production transport/worker was enabled. Exactly one earlier generic
SMS was provider-delivered and physically received; no additional message sent.

VERIFICATION AND PRESERVED FAILURES
22 affected backend suites PASS. Ten previously passing suites were reused only
after exact source-pin verification. Ten mounted administrator tests PASS.
Actual TypeScript/Tesseract/PHP/MariaDB/captured-OTP and compiled browser PASS.
Evidence: verification/final-runtime-20261211-r4/RESULT.json,
verification/final-admin-basic-20261211-r1/RESULT.json and
verification/local-development-20261210/registration-otp-real-browser-r10/RESULT.json.
Inherited cases in older suites must not be added twice to inflate totals.

Historical renderer test found the old pre-pressure Qwen guard pin. The original
renderer was preserved; a separately named data-only final renderer now passes39
checks against the accepted guard. No private config was installed. The first
new harness omitted pdo_sqlite for an existing suite; corrected grouping passes.
Fixture preparation first missed a required correction reason, then was denied
by expired fictional policy; both failures are preserved before the explicit
isolated-window renewal and successful pending submission. These are not native
camera, genuine email or production-adapter acceptance claims.

HOST / ANDROID / DATABASE
One read-only SSH metadata check verified Ubuntu24.04 with active Apache,
MariaDB and OroBot; Nginx/PHP-FPM are absent. R11 routing/download alias remain.
Accepted pressure guard and CPU1s/RAM2GiB/swap0/64task limits remain; approximately
5.8GiB available and host swap unused at that observation. No restart or switch.

Physical v14, original package/signer, working appointments and APT-00000011
mobile/database/live-admin acceptance remain. Existing71FK/77unique audit is
reused. Frozen240-file v15 review and source archive remain byte-identical.
This turn changes backend/admin source only; no version16 is required by these
changes. Fresh remote version/quota/signer checks and separate build approval
still precede any v15 build. No signed v15 APK/checksum/download exists.

RELEASE CONTENT / HOLDS
The review packet contains current source, tests, bounded verification tools,
sanitized receipts, checksums and deployment sequencing. It contains no active
private configuration, credentials, database dump, APK or executable deployment
operator. Local compiled assets target localhost and MUST NOT be published.
This is held review material, not a complete deployment-ready release.

Remaining gates:
''' + '\n'.join(f'{i}. {v}' for i, v in enumerate(holds, 1)) + '''

No EAS build, production deployment/migration, public registration activation,
new live SMS/email or official APK replacement was performed. R11 is unchanged.
''')

p = D / 'CURRENT-INTEGRATION-ACCEPTANCE-20261211.txt'
s = p.read_text(encoding='utf-8-sig')
start = s.index('BASIC REGISTRATION')
end = s.index('DOCUMENTS', start)
s = s[:start] + '''BASIC REGISTRATION - SOURCE CONDITIONALLY WIRED, NATIVE ACCEPTANCE HELD
The independent basic production adapter is now selected only by its pinned,
separately enabled server scope. Shared configuration, native HTTPS/origin rules,
closed routes, intake factory, approved parser/quality and assigned reviewer are
connected. Core/enhanced behavior and default denial remain; client inputs cannot
grant processing. Evidence/mail retention/custody and normal auth compose through
the approved basic scope. Actual native approved composition is NOT TESTED.

22 affected backend suites and10 mounted admin tests pass. Actual TypeScript,
Tesseract, captured OTP and one fictional pending submission pass; no autoapproval
or new service record. Actual compiled1440/390 admin review passes without an
enhanced task request, overflow or render exception. Prior real Gmail activation
is preserved, not repeated. One expired fictional policy window was renewed only
in localhost, preserving the original config. See the final readiness report for
all evidence levels and failures retained. No public registration was enabled.

''' + s[end:]
s = s.replace('Committed-ID handoff,durable quota/idempotency ledger and document/manual-approval\noutboxes remain local held source.', 'Committed-ID handoff and document/manual-approval post-commit hooks are now\nconnected in source;production transport remains held. Five-scope handoff45,\ndurable quota/idempotency ledger33 and outbox16 checks pass with inert transport.')
s = s.replace('3 native-clock,33 ledger,25 handoff and16 outbox checks pass', '3 native-clock,33 ledger,45 handoff and16 outbox checks pass')
s += '\nCURRENT FINAL REVIEW: ' + REPORT + '\nHeld packet: ' + PACKET + '\nActual host: Apache/MariaDB;Nginx/PHP-FPM absent. No stack change authorized.\n'
p.write_text(s, encoding='utf-8')

p = D / 'BASIC-REGISTRATION-ACTIVATION-CHECKLIST.txt'
s = p.read_text(encoding='utf-8-sig')
cut = s.index('OROCONNECT')
s = '''CURRENT ENGINEERING UPDATE 2026-12-11
Independent basic registration is conditionally wired in shared server admission,
router/security, approved parser/quality, reviewer/evidence/mail and auth paths.
It remains default-disabled; actual approved native HTTP/SMTP/evidence/database
composition is NOT TESTED.22 affected backend suites,10 mounted admin tests and
actual compiled localhost review at1440/390 pass. Tesseract/TypeScript/captured
OTP and a fictional pending submission pass; no automatic account activation.
Prior genuine Gmail/manual activation/fresh login acceptance is preserved.

TextBee controlled provider and physical delivery PASS; source post-commit hooks
are connected. Production SMS remains disabled. Keys/device were preserved.
Frozen v15 remains unbuilt and unchanged; signed basic-registration physical
acceptance is pending. No production activation/deployment occurred.
Current report: FINAL-INTEGRATION-RELEASE-READINESS-20261211.txt.

''' + s[cut:]
s = s.replace('IMPLEMENTATION AND TESTING\n', 'PRESERVED LOCAL IMPLEMENTATION AND EARLIER TESTING\n')
s = s.replace('No biometric provider was called. No real email was sent. No real evidence used.', 'No biometric provider or real identity evidence was used. The early captured-OTP\ntest sent no real mail;the subsequent one genuine Gmail test passed,as recorded\nin V15-INTEGRATION-ACCEPTANCE-REPORT.txt. No new real email was sent this followup.')
s = s.replace('A separately reviewed production\nadapter must bind', 'The conditionally integrated production adapter must still bind')
s = s.replace('CONTROLLED GENUINE GMAIL TEST — PREPARED, NOT EXECUTED', 'CONTROLLED GENUINE GMAIL TEST - HISTORICAL PREPARATION, SUBSEQUENT LOCAL PASS')
s = s.replace('Use one authorized test mailbox supplied privately, existing approved SMTP/key', 'Earlier test preparation (subsequent genuine local PASS is above):\nUse one authorized test mailbox supplied privately, existing approved SMTP/key')
p.write_text(s, encoding='utf-8')

p = D / 'TEXTBEE-CURRENT-REDMI-READINESS.txt'
s = p.read_text(encoding='utf-8-sig')
s = s.replace('Basic production registration runtime is still source-held/unrouted;server\nconfiguration/security/router/parser/reviewer/evidence/mail/login composition\nand actual native HTTP/DB acceptance remain.', 'Basic production registration is now conditionally wired in source through\nconfiguration/security/router/parser/reviewer/evidence/mail/login. Actual approved\nnative HTTP/DB/SMTP composition and institutional admission remain held.')
s += '''
FINAL POST-COMMIT SOURCE INTEGRATION - 2026-12-11
CommittedServiceSmsDispatch connects document creation/current status updates and
verified manual activation after transaction commit. Only the authenticated owner
can dispatch that owner's fixed document-submission notification;other scopes
require verified staff. No request can supply a body,recipient,transport orscope.
Five scopes pass45 handoff checks with an inert provider plus33 durable-ledger,
3 clock and16 supplemental-outbox checks.22 affected backend suites pass overall.
Source integration is not production-native cURL/private dispatcher acceptance.
No active SMS worker,live service message or new send authorization is implied.
Current final review: FINAL-INTEGRATION-RELEASE-READINESS-20261211.txt.
'''
p.write_text(s, encoding='utf-8')

c = load('FINAL-RELEASE-COMPOSITION.json')
c.update(status=status['status'], remaining=holds,
         basic_production_runtime_adapter_wired=True,
         basic_runtime_wiring_scope='CONDITIONAL_SOURCE_ONLY_DEFAULT_DISABLED',
         basic_production_adapter_end_to_end_tested=False,
         current_followup_review=PACKET, current_followup_deployable=False,
         current_report=REPORT, final_runtime_followup=basic,
         final_sms_followup=sms, verified_host=status['host_evidence'])
c.pop('current_followup_manifest_sha256', None)  # populated only after snapshot verification
save('FINAL-RELEASE-COMPOSITION.json', c)

m = load('FINAL-MODULE-ACCEPTANCE.json')
m.update(status=status['status'], current_integration_report=REPORT,
         basic_production_adapter_followup=basic, current_textbee_followup=sms,
         final_source_followup=status,
         textbee_offline_contract='PASS_INERT_FIVE_SCOPE_SOURCE_POST_COMMIT_PHYSICAL_GENERIC_SMS_PASS')
for row in m['rows']:
    if row.get('module') in ['Resident registration', 'KYC and OCR']:
        row['current_runtime_followup'] = basic
    if row.get('module') == 'Notifications':
        row['current_sms_followup'] = sms
save('FINAL-MODULE-ACCEPTANCE.json', m)

t = load('PRODUCTION-ISSUE-TRACKER.json')
t.update(status=status['status'], current_integration_report=REPORT,
         final_source_followup=status,
         textbee_status='CONTROLLED_PHYSICAL_SMS_PASS_SOURCE_POST_COMMIT_WIRED_PRODUCTION_HELD')
for issue in t['issues']:
    if issue.get('id') == 'BASIC-MANUAL-REGISTRATION':
        issue.update(status=basic['status'], current_source_followup=basic)
    if issue.get('id') == 'TEXTBEE-CURRENT-REDMI':
        issue.update(status='PHYSICAL_GENERIC_SMS_PASS_SOURCE_HOOKS_CONNECTED_NATIVE_PRIVATE_COMPOSITION_HELD', current_source_followup=sms)
    if issue.get('id') == 'APPOINTMENT-SCHEDULE':
        issue['status'] = 'PHYSICAL_BOOKING_AUTOMATIC_APPROVAL_DB_AUDIT_LIVE_ADMIN_PASS_PRESERVED'
        issue['current_note'] = 'APT-00000011 accepted;no new production booking or backend rewrite.'
t['issues'].append({
    'id': 'FINAL-BASIC-NATIVE-COMPOSITION', 'module': 'Basic native production admission',
    'status': 'SOURCE_CONNECTED_NATIVE_APPROVAL_AND_EXECUTION_HELD',
    'root_cause': 'Shared runtime still selected enhanced composition and synthetic quality/reviewer paths for the basic adapter.',
    'correction': 'Pinned independent basic scope now selects native admission,parser/quality/reviewer/evidence/mail and normal auth;no facial provider dependency.',
    'evidence': basic['evidence'], 'remaining': basic['remaining'], 'production_changed': False,
})
save('PRODUCTION-ISSUE-TRACKER.json', t)
print(json.dumps({'status': 'CURRENT_READINESS_RECONCILED', 'backend_suites': 22, 'admin_tests': 10,
                  'source_only_native_acceptance_held': True, 'frozen_v15_pins_match': True,
                  'production_changed': False}))
