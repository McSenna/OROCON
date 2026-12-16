OROCONNECT LOCAL DEMONSTRATION - CURRENT UNIFIED SOURCE
13 December 2026, Asia/Manila

Working folder:
C:\xampp\htdocs\oroconnect\development\defense2\unified

The PHP API uses XAMPP MariaDB at 127.0.0.1:3306, schema
oroconnect_local_demo, through a dedicated application account. It runs with
the project's separate PHP configuration; the global php.ini is unchanged.
The imported baseline had 44 tables and 12 triggers. The additive retained-PDF
migration adds 3 tables: the corrected local database has 47 tables, 12 triggers,
79 foreign-key constraints, 486 columns and 192 indexes. No production connection
or deployment was performed. A corrupt local mysql.db privilege index was
backed up privately and repaired before granting the local application access.

LINUX (XAMPP AT /opt/lampp)
The same tooling runs on Linux. Differences from Windows:
- PHP: start.cjs uses /opt/lampp/bin/php (all needed extensions built in) with
  php.linux.ini. Override with OROCONNECT_LOCAL_PHP=/path/to/php.
- Private folder: ~/.local/state/oroconnect-unified-local-demo (or
  $XDG_STATE_HOME/...), owner-only, because /tmp is wiped at boot. Windows
  still uses %TEMP%. Both paths come from local-root.cjs / local-root.php.
- OROCONNECT_DEMO_LAN=off keeps the API on 127.0.0.1. Without it, a detected
  LAN address makes the API listen on the network (needed for Expo Go).

First-time setup (empty database, then accounts and private configuration):
  sudo /opt/lampp/lampp startmysql
  /opt/lampp/bin/mysql -u root -h 127.0.0.1 < backend/sql/oroconnect_local_schema.sql
  /opt/lampp/bin/php -c tools/localhost-demo/php.linux.ini tools/localhost-demo/setup.php
Then start services as below (prefix with OROCONNECT_DEMO_LAN=off for laptop-only).
To start over: DROP DATABASE oroconnect_local_demo; delete the private folder;
repeat first-time setup.

Using the complete schema instead (database oroconnect_db, imported from
backend/sql/oroconnect_complete_schema.sql): run setup.php once as above (it
creates the private folder and the oc_local_demo login), then
  - GRANT SELECT,INSERT,UPDATE,DELETE ON oroconnect_db.* TO 'oc_local_demo'@'127.0.0.1';
  - copy the private configuration.json to configuration.oroconnect_db.json,
    set "db_name": "oroconnect_db", and keep only oroconnect_db admin ids in
    staff_capabilities, synthetic_reviewer_ids and basic_registration.reviewer_ids;
  - start the backend with OROCONNECT_LOCAL_DB=oroconnect_db in front.
Only oroconnect_local_demo and oroconnect_db are accepted (config/LocalhostDemo.php).

STARTING SERVICES
Open separate terminals in the working folder. Leave XAMPP MySQL running.

Backend:
node tools/localhost-demo/start.cjs backend

Administrator frontend, source development server:
node tools/localhost-demo/start.cjs frontend

Administrator frontend, already compiled and verified build (alternative):
node tools/localhost-demo/static.cjs

Use only one frontend server at a time; both use port 33940.
Administrator website: http://127.0.0.1:33940/login
PHP API: http://127.0.0.1:33939/api/index.php

Expo Go on the same local network:
node tools/localhost-demo/start.cjs mobile

The detected LAN address is 172.20.10.2, API port 33939, Metro port 8082.
The launcher detects the current RFC1918 address. If it selects the wrong
adapter, set OROCONNECT_DEMO_LAN_IP explicitly in the terminal before launching
backend and mobile. Restart the backend after an address change. The local LAN
window expires after 12 hours and is renewed by the backend launcher. Device
and host must share the admitted subnet. Phone/firewall access and native
camera/gallery still need physical-device acceptance. No EAS build is needed
or submitted. Metro was tested and then stopped to conserve laptop memory.

PRIVATE ACCOUNTS AND OTP
Show the fictional administrator, finance, cashier and resident credentials:
node tools/localhost-demo/start.cjs accounts

After requesting an administrator OTP, read its private captured code:
node tools/localhost-demo/start.cjs otp admin@fixture.invalid

For a registration code, replace the email argument with the exact chosen
fictional test email, including a Gmail-format address when testing that path.
No email is sent. Captured OTP does not prove real Gmail delivery. Passwords
are randomly generated and hashed; no fixed shared password is embedded in code.

Private configuration, keys, captured messages, sessions and credentials live in:
%TEMP%\oroconnect-unified-local-demo
Its Windows ACL grants the actual user, the local sandbox account and SYSTEM.
The application configuration is SHA-256 pinned per backend process. Restart
that process after any deliberate private configuration change. Credentials
and keys are excluded from the source candidate and public web directories.

REGISTRATION
The local mobile integration offers National ID, Driver's License and Postal ID
from the current server policy. Demonstration cards are visibly synthetic.
Actual Tesseract reads them; OCR values can be corrected, and unknown values
remain empty. Do not use genuine identity records in this synthetic profile.
The provisional Postal layout always requires review. Automated biometrics
remain disabled. This local configuration does not authorize production IDs.

Steps: ID/OCR, email OTP and credentials, final review and submission.
A unique strict normalized Masterlist match requires verified email, matching
birthdate/address, unchanged observed identity fields and duplicate checks.
Uncertain/conflicting/duplicate/already claimed/insufficiently corroborated
applications go to manual review. Staff may approve, reject or request scoped
corrections. Corrections preserve immutable revisions, require fresh evidence
and OTP and retain the original account. A pending applicant has status-only
access; service access requires the committed approval and a fresh login.

PRICING AND CASHIER
Demonstration fees, through the existing fee-management service:
Barangay Business Clearance: PHP 150.00
Barangay Certification: PHP 70.00
Certificate of Indigency: PHP 0.00

Requester and fee configuration policy reference: LOCAL-DEMO-FEES
Cashier policy: LOCAL-DEMO-CASH-PICKUP
The existing administrator role plus explicit server capabilities is used for
finance/cashier accounts; no new role enum or authentication bypass is added.

The Cashier & pricing screen records requester checks for processing and pickup.
For a valid demonstration check choose Owner matched, the configured fictional
proof and requirement, and the policy reference above. Cash entry requires a
ready-for-pickup request, exact saved fee and explicit collection confirmation.
The Add Receipt action records the demonstration collection and digital receipt
in one transaction. Duplicate collection is rejected, exact replay returns the
same receipt, and free documents require no payment or receipt. Never treat the
test collections as real financial records.

DOCUMENTS AND PRINTING
Requests preserve fee/policy/applicant snapshots. Staff review the requester,
approve the service request, open the retained draft PDF, review its content,
approve that exact PDF, mark ready for pickup and complete pickup/payment before
release. Online ownership remains enforced; only staff can read accountless
walk-in history. Generated local output is marked DEMONSTRATION - NOT FOR
ISSUANCE. Printing intent was tested; no physical printer was exercised.

The unchanged approved form has bounded text areas. Overlong values produce
an explicit field/layout error, never silent truncation. One initial long-purok
Indigency test is retained as evidence of that validation; the completed
Indigency example uses a separate short-field fictional resident.

OROBOT
English, Tagalog and Taglish price conversations were tested against live local
fees. Borrowed service nouns do not automatically change Tagalog to Taglish.
Local answers use an honestly labeled guide fallback; the configured production
AI provider is preserved and no paid/genuine provider was invoked here.

VALIDATION AND ARTIFACTS
The concise feature-by-feature PASS/BLOCKED table and artifact checksums are in
tools/localhost-demo/results/FINAL-STATUS.txt (also FINAL-STATUS.json).
Final Chromium acceptance passed 43 checks across 13 compiled admin routes,
including internal payment-table scrolling at 390px with no page overflow.

Results are in tools/localhost-demo/results. Backend acceptance uses real
HTTP/PHP/MariaDB and the actual TypeScript registration client. Unit suites use
separate no-database/SQLite PHP configurations. Older functional harnesses that
require their retired environment were not reconfigured to this database.

Full local export:
tools/localhost-demo/OROCONNECT-LOCAL-FIXED.sql
It was restored into a fresh temporary local schema, checked table by table,
and the incremental migration was applied twice without changing existing rows.
It contains fictional local records and password hashes. Uploaded encrypted
evidence and its keys are filesystem state outside this SQL export; preserve
the private runtime directory separately when moving the local demonstration.

Production-compatible additive migration:
backend/migrations/20261213_document_pdf_review.sql
No demonstration data, fees, payment, approval or authorization is seeded by it.

Later production source candidate:
releases/localhost-fixes-20261213/OROCONNECT-PRODUCTION-SOURCE-CANDIDATE.zip
Read DEPLOYMENT.txt and PACKAGE-VERIFICATION.json beside it. It contains source
and the additive migration, not the local dist, SQL, secrets, dependencies or APK.
Production release configuration and genuine policy admission remain separate.

REPEATABLE CHECKS
php -c tools/localhost-demo/php.ini tools/localhost-demo/lint.php
php -c tools/localhost-demo/php.ini tools/localhost-demo/schema-check.php
node tools/localhost-demo/backend-check.cjs
node tools/localhost-demo/http-check.cjs
node tools/localhost-demo/lifecycle-check.cjs
node tools/localhost-demo/operations-check.cjs
node tools/localhost-demo/final-check.cjs
node tools/localhost-demo/network-check.cjs

Network checks require backend and Metro. Existing completed test state is
retained privately so reruns do not reset data or repeatedly issue staff OTPs.
The corrections script records a single actual correction campaign; its report
is acceptance evidence, not a command to repeat a sealed correction blindly.

If reinitializing the original empty imported schema on another machine:
php -c tools/localhost-demo/php.ini tools/localhost-demo/setup.php
An existing configuration preserves records. A nonempty schema without its
private configuration is refused instead of reset. Backups/restore and private
key custody must be handled explicitly when migrating that local installation.
