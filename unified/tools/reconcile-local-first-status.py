"""Keep living engineering records current; never edit sealed release manifests."""
from pathlib import Path
import datetime, hashlib, json
B = Path(__file__).resolve().parents[1]
E = B / 'docs/verification/local-baseline-20261209'
stamp = datetime.datetime.now(datetime.timezone.utc).strftime('%Y%m%dT%H%M%S%fZ')
backup = E / ('before-status-' + stamp)
backup.mkdir()
paths = ['docs/PRODUCTION-DEPLOYMENT-STATUS.json', 'docs/PRODUCTION-ISSUE-TRACKER.json',
         'docs/FINAL-INTEGRATED-FEATURE-REPORT.txt', 'docs/PRODUCTION-DEPLOYMENT-REVIEW-SHA256SUMS.txt']
for name in paths:
    (backup / Path(name).name).write_bytes((B / name).read_bytes())
read = lambda name: json.loads((B / name).read_text(encoding='utf-8'))
write = lambda name, value: (B / name).write_text(json.dumps(value, indent=2) + '\n', encoding='utf-8')
owner_receipt = 'docs/verification/android-availability-20261209-r1/R11-OWNER-DEPLOYMENT.json'
write(owner_receipt, {'status': 'OWNER_REPORTED_SUCCESS', 'exit_marker': 'OFFICIAL_RELEASE_REPAIRS_EXIT_CODE=0',
    'result_marker': 'RELEASE_REPAIRS_CORRECTIONES_DEPLOYED_PRESERVED_DATABASE_AUTHENTICATED_RECHECK_PENDING',
    'source': 'Owner administrator console reply; public served files independently read back.',
    'authenticated_schedule_write_tested': False, 'new_eas_build': False})
status = read(paths[0])
local_state=read('docs/verification/local-development-20261210/LOCAL-SERVICES.json')
status.update(last_reconciled_at=datetime.datetime.now(datetime.timezone.utc).isoformat(),
    status='OFFICIAL_WEB_R11_PRESERVED_ANDROID_V11_RUNTIME_FAIL_LOCAL_DEVELOPMENT_ACTIVE',
    production_source='R11_OWNER_DEPLOYED_PUBLIC_EXACT_MATCH',
    development_strategy='LOCAL_FIRST_CONSOLIDATED_RELEASE; NO_MINOR_PRODUCTION_PATCHES',
    authoritative_baseline='AUTHORITATIVE-BASELINE.json',
    next_administrator_action='None pending. Continue local corrections and verification; do not reapply accepted releases.')
status['local_development']={'status_receipt':'docs/verification/local-development-20261210/LOCAL-SERVICES.json',
    'admin_url':'http://127.0.0.1:33940','expo_qr':'http://127.0.0.1:33940/local-expo-qr.svg'if local_state.get('expo_url')else None,
    'api_url':local_state['api_url'],'expo_url':local_state['expo_url'],
    'network_discovery':'Active private IPv4/gateway adapter;ambiguous/wide subnets rejected;later network change detected and stale QR refused.',
    'scope':'Actual unified source,private isolated fictional MariaDB,captured local OTP,no production/provider forwarding.',
    'local_http_acceptance':'Appointment/document automatic approval and administrator visibility;complaint receipt/review/resident notification;reschedule/cancel/capacity passed. Actual mobile TypeScript registration upload,Tesseract,review,captured OTP and pending submission plus administrator visibility passed.',
    'native_queue_acceptance':'Current MariaDB claim and cancellation races passed with inert transport;no worker activation.',
    'native_android_acceptance':'NOT_PASSED_VERSION11_STARTUP_CAUSE_UNCONFIRMED',
    'phone_expo_go_acceptance':'NOT_PASSED_DEPRIORITIZED_BY_USER','expo_go_required_for_independent_engineering':False,'service_mode':local_state['status'],'new_eas_builds':0}
status['local_development']['compiled_admin_receipt']=local_state.get('compiled_admin_receipt','docs/verification/local-baseline-20261209/LOCALHOST-INSPECTION-COMPILE.json')
status['local_development']['admin_redesign']='Local KPI/filter/finance refactor and source tests;production deployment is correct,design changes remain unshipped. See ADMIN-REDESIGN-CHECKPOINT.json for actual visual scope and memory-stop limits.'
status['local_development']['actual_mobile_screen_integration']='ACTUAL-MOBILE-SCREEN-INTEGRATION.json:37 checks;actual current form logic/Axios/CSRF/PHP/MariaDB for appointment,complaint and all three documents. Native widgets are substitutes;no standalone/runtime acceptance inferred.'
status['pending_release_repairs'].update(status='R11_DEPLOYED_OWNER_EXIT_ZERO_PUBLIC_EXACT_READBACK_PASS',
    owner_evidence=owner_receipt,
    public_evidence='docs/verification/android-availability-20261209-r1/PUBLIC-R11-EXACT-READBACK.json',
    publication_notice='Live: known failed v11 is not advertised for ordinary installation; original APK artifact and alias remain preserved.',
    scheduled_record_time='Live strict future Manila parser. Additional browser-timezone correction is local only; no dispatcher enabled.')
write(paths[0], status)
tracker = read(paths[1])
baseline_result=read('docs/verification/local-baseline-20261209/BASELINE-RESULT.json')
native_dir='docs/verification/android-runtime-crash-20261209/'
native_stages=[native_dir+'EXACT-V11-X86-'+name+'-COMPILE-RESULT.json' for name in
 ['LONG-PATH-NINJA','STANDALONE-REANIMATED-ADMITTED','STANDALONE-APPMODULES',
  'PREBUILT-NATIVE-ASSEMBLY','PREBUILT-NATIVE-SCOPED-ASSEMBLY','KOTLIN-HEAP-ASSEMBLY','SINGLE-JVM-ASSEMBLY','ISOLATED-JDK17-ASSEMBLY']]
native_path=next((p for p in reversed(native_stages) if (B/p).exists()),native_stages[0])
native_result=read(native_path) if (B/native_path).exists() else {'status':'RUNNING_BOUNDED_DIAGNOSTIC','application_started':False}
abi_path=native_dir+'VERIFIED-V11-X86-DIAGNOSTIC-APK.json'
runtime_path=native_dir+'OFFLINE-V11-X86-RUNTIME-RESULT.json'
abi_result=read(abi_path) if (B/abi_path).exists() else None
admission_path=native_dir+'OFFLINE-V11-X86-RUNTIME-ADMISSION.json'
runtime_result=read(runtime_path) if (B/runtime_path).exists() else read(admission_path) if (B/admission_path).exists() else {'status':'NOT_STARTED_NO_RUNTIME_ACCEPTANCE'}
tracker.update(production_source='R11_OWNER_DEPLOYED_PUBLIC_EXACT_MATCH',
    development_strategy='LOCAL_FIRST_CONSOLIDATED_RELEASE', overall='NOT_COMPLETE_ANDROID_RUNTIME_AND_WORKFLOW_ACCEPTANCE_PENDING')
for issue in tracker['issues']:
    if issue['id']=='ANDROID-LOCAL-X86':
        issue.update(status=runtime_result['status'] if abi_result else native_result['status'],
            correction='Sequential bounded x86 diagnostic. Original DEX/manifest/resources/Hermes entries retained,26 verified x86 libraries and existing development signer; no EAS or production compute.',
            verification=(abi_path+'; '+runtime_path if abi_result else native_path)+'; no physical-device cause or release acceptance inferred.')
    if issue['id']=='EXPO-ICON-METRO':
        issue['verification']='Icon/Metro checks passed; prior Doctor17/18 was before navigation reconciliation. Retained intentional native-project warning is documented; final candidate Doctor/native synchronization must be rechecked before sealing.'
    if issue['id'] in ('PUBLIC-APK-AVAILABILITY', 'SCHEDULED-NOTIFICATION-TIME'):
        issue['status'] = 'R11_DEPLOYED_PUBLIC_EXACT_READBACK_PASS'
        issue['deployment_status'] = 'R11 owner apply exit0; exact public readback passed.'
        issue['remaining'] = 'Corrected Android runtime acceptance.' if issue['id'] == 'PUBLIC-APK-AVAILABILITY' else 'Local browser-timezone correction and production scheduled dispatcher implementation.'
    elif not issue['id'].startswith(('ANDROID-', 'EXPO-', 'NATIVE-')):
        issue['deployment_status'] = 'R11 preserved; prior accepted corrections retained. Further changes held for consolidated release.'
new = [
    {'id':'ACTUAL-MOBILE-SCREEN-INTEGRATION','severity':'high','status':'ACTUAL_LOCAL_SCREEN_AXIOS_HTTP_DATABASE_ACCEPTANCE_PASS_NATIVE_BLOCKED',
     'root_cause':'Earlier isolated HTTP payload checks did not execute actual mobile screen handlers. Shared personal fixture recent document requests also correctly triggered the24-hour rule during a positive test.',
     'correction':'Exercise actual screen logic with inert native widgets and loopback-only real Axios/CSRF/PHP/MariaDB. Use a separate labeled synthetic transaction fixture for positive document cases,retain existing requests and duplicate guards. Correct test-only missing Platform.select and wrong fee-ID type assertions;application contract already used string IDs.',
     'verification':'ACTUAL-MOBILE-SCREEN-INTEGRATION.json:17 appointment/complaint checks plus20 three-document checks passed. Automatic booking approval,complaint receipt,fee/policy acknowledgements,three document auto-approvals,admin API visibility,cancellation/history,double-click suppression and expected duplicate409 passed. Normal admin captured OTP required;personal credentials/config unchanged.',
     'remaining':'Native widgets,date-picker/keyboard/camera/attachments,on-device transport and actual standalone startup;full issuance/physical-payment,manual KYC lifecycle and live acceptance.'},
    {'id':'ADMIN-UX-REPORT-HIERARCHY','severity':'medium','status':'LOCAL_REFACTOR_UNDER_ACCEPTANCE_NOT_DEPLOYED',
     'root_cause':'Owner confirmed correct deployment;newer admin screens need coherent design. Large filter forms and equally prominent detailed totals obscured daily operational information.',
     'correction':'Shared navy/gold KPI cards,compact date toolbar,expandable advanced filters and detailed definitions,existing operational previews,sectioned pricing/requester/payment history with authorized loaded-record search. All detailed statistics and restrictions retained.',
     'verification':'See frontend-operational-redesign-r1 and focused followup receipts,plus named r18/r14/r15 actual-component desktop/mobile/empty/print visual checks. Fixtures are explicitly fictional;not production or native acceptance.',
     'remaining':'Current compiled localhost visual acceptance,remaining dialogs/actions and consolidated release;production R11 intentionally unchanged.'},
    {'id':'ANALYTICS-FILTER-AUTOLOAD','severity':'medium','status':'LOCAL_CORRECTION_UNDER_ACCEPTANCE_NOT_DEPLOYED',
     'root_cause':'Auto-load effect depended on the filter-bound callback,causing another request for each filter edit before Apply Filters.',
     'correction':'Initial snapshot once,then explicit batched Apply Filters. Pending requests abort on edits;summary values clear instead of retaining a misleading prior selection. Dependent transaction/day views use the accepted snapshot dates and filters.',
     'verification':'Mounted regression edits multiple fields,checks one initial analytics request and one explicit submitted request. Nested dashboard operational panels excluded/restored during actual selected-report print.',
     'remaining':'Consolidated deployment and live operational acceptance;local evidence is separate.'},
    {'id':'LOCAL-PERSONAL-TEST-ACCESS','severity':'medium','status':'PRIVATE_DEDICATED_ACCOUNTS_AND_CAPTURED_OTP_VERIFIED',
     'root_cause':'Owner needs private access to local admin/resident accounts and email codes without using production credentials or external email. Initial desktop-helper attempts encountered unsigned-PowerShell policy and unavailable Tcl runtime.',
     'correction':'Retain two separate random-password fictional accounts;validate isolated config and private Windows ACL,open credentials/captured recipient-filtered codes in private Notepad outside htdocs. No execution-policy change or broad ACL grant.',
     'verification':'PERSONAL-TEST-ACCESS-ACCEPTANCE-r2.json:22 actual HTTP/ACL checks passed including administrator captured OTP,normal resident login,anonymous401,resident403 and protected reads. Dedicated passwords/config unchanged. No production connection or email.',
     'remaining':'Owner personal inspection. Web is administrator-only;resident screens require working local mobile client. Native KYC,real Qwen,real Gmail and physical-device tests remain separate,not unlocked by account creation.'},
    {'id':'PASSWORD-RECOVERY-RATE-QUERY','severity':'high','status':'LOCAL_NATIVE_HTTP_CORRECTION_VERIFIED_NOT_DEPLOYED',
     'root_cause':'Both password-recovery rate-limit DATE_SUB expressions omitted closing parentheses;actual MariaDB returned SQLSTATE42000/native1064 before challenge delivery.',
     'correction':'Close both SQL expressions;retain rate/cooldown/account-enumeration protections. Local isolated fake mode captures only fixture.invalid OTPs through the existing private inbox;other runtime modes keep the existing MailService path.',
     'verification':'Actual local HTTP request202,captured OTP,verification200,password completion200,replay422 and pending-status-only login passed on a separate preexisting fictional registration. Dedicated admin/resident credentials unchanged;first failure and sanitized diagnosis retained.',
     'remaining':'Consolidated review/deployment and physical mobile password-recovery acceptance;no production credential reset or Gmail request performed.'},
    {'id': 'LOCAL-BASELINE', 'severity': 'medium', 'status': 'SOURCE_RECONCILIATION_PASS_FUNCTIONAL_AUDIT_CONTINUES',
     'root_cause': 'Multiple legacy roots and successive packets made the active engineering source ambiguous.',
     'correction': 'Authoritative worktree marker, source inventory, legacy comparison, route/component inventory and accepted backend patch reconciliation.',
     'verification': f"{baseline_result['source_files']} inventoried code/assets including AI/runtime/deployment templates;{baseline_result['web_routes']} web routes;{baseline_result['api_routes']} declared actions;{baseline_result['effective_r11_backend_files_checked']} effective R11 backend files reconciled. Documented local differences are separated; static inventory is not functional acceptance."},
    {'id': 'LOCAL-NATIVE-COMPILE-MEMORY', 'severity': 'high', 'status': 'BUILD_HOST_LIMITATIONS_DIAGNOSED_RUNTIME_NOT_ESTABLISHED',
     'root_cause': 'Bounded Gradle/LLVM allocation failures, Windows Ninja 1.10.2 path-length failures, Kotlin heap exhaustion and a later access violation inside the host Java21 runtime. These are build-host failures, not the physical Android startup cause.',
     'correction': 'Verified generated caches,275 artifacts,isolated Ninja1.12.1,serial native compilation and diagnostic-only O0/g0. Standalone native compilation avoids Gradle/C++ overlap; in-process Kotlin and Java compilation avoid a second JVM. Workspace-only Java17 preparation preserves the Java21 failure and the1.25GiB process cap.',
     'verification': 'Standalone Reanimated and app/codegen native libraries passed,95.5s and621.3s. Java21 internal failure and later Java17 native-allocation failure produced no assembled APK. A lighter development-signed ABI diagnostic preserves all1336 original non-native APK entries and uses26 existing x86 libraries; its APK signature,package,ABI,ZIP alignment,exact DEX/resources/JS/config verified. Runtime result remains separately recorded.'},
    {'id': 'SCHEDULED-FRONTEND-TIMEZONE', 'severity': 'medium', 'status': 'LOCAL_CORRECTION_TESTED_HELD_FOR_CONSOLIDATED_RELEASE',
     'root_cause': 'Browser-local dates were interpreted as Manila by the corrected server; users outside Manila could save a different intended wall time.',
     'correction': 'Explicit Manila form defaults, future validation and calendar date handling. Historical unqualified timestamps retain their saved clock fields.',
     'verification': 'Four pure timezone tests and eight mounted page tests passed. No historical row rewrite, network/provider call or production deployment.'},
    {'id': 'SERVICE-AUTOMATION-ACCEPTANCE', 'severity': 'medium', 'status': 'ISOLATED_WORKFLOW_TESTS_PASS_NATIVE_AND_CLIENT_ACCEPTANCE_PENDING',
     'correction': 'Preserve automatic appointment approval and approved document eligibility rules. Complaints automatically acknowledge receipt; substantive resolution remains authorized staff action.',
     'verification': '78 appointment +145 complaint +165 document compliance/eligibility checks, SQLite in-memory fictional fixtures, zero provider calls. Actual MariaDB10.4 two-worker appointment capacity test passed:one approved,one conflict,one notification,four atomic audit rows,zero remaining slots;owned server stopped.',
     'remaining': 'Concurrent HTTP/client acceptance, native complaint locking, device resident workflows, authorized institution policies and live-fictional testing procedure.'},
    {'id': 'SCHEDULED-RECORD-INPUT', 'severity': 'medium', 'status': 'LOCAL_CORRECTION_VERIFIED_NOT_DEPLOYED',
     'root_cause': 'Schedule storage accepted malformed recipient addresses, non-text fields and unbounded/invalid payload fields.',
     'correction': 'Validate one email/mobile recipient, UTF-8 text, header characters and schema-compatible byte limits before persistence.',
     'verification': '52 database-free controller containment checks; no provider or production database call.'},
    {'id': 'SMTP-COMMAND-TIMELIMIT', 'severity': 'medium', 'status': 'LOCAL_CORRECTION_VERIFIED_NOT_DEPLOYED',
     'root_cause': 'Timelimit assigned to PHPMailer as an unused dynamic property; the actual SMTP instance retained its default.',
     'correction': 'Set getSMTPInstance()->Timelimit while retaining existing timeout, STARTTLS and certificate validation.',
     'verification': '24 core mail checks plus67 configuration/transport checks, inert mailer only; no real messages.'},
    {'id': 'SCHEDULED-EMAIL-QUEUE', 'severity': 'high', 'status': 'LOCAL_COMPOSITION_TESTED_NATIVE_ACTIVATION_PENDING',
     'root_cause': 'Production scheduled delivery has no durable admitted dispatcher; the retired/synthetic worker cannot be enabled as a substitute.',
     'correction': 'Durable queue/Gmail adapter, authenticated CSRF-protected HTTP boundary, pinned private runtime, bounded CLI/systemd templates and existing operator UI. Stable-key reconciliation, pending-only cancellation, claim-before-send and uncertainty suppression retained. Fresh originator permissions checked before claim and provider handoff.',
     'verification': '55 in-memory queue checks counted once,31 HTTP-boundary,38 operator/worker,38 pure policy/profile/account and22 inert adapter checks.14 mounted administrator cases and4 queue views passed. Current-revision actual MariaDB10.4 claim and cancellation races now passed using the existing fictional local database:one inert handoff and three atomic audit rows per scenario. Earlier separate-server memory stop preserved. No real provider calls or production DDL.',
     'remaining': 'Positive Linux private runtime/systemd and actual admitted HTTP acceptance,reviewed production table/unit/policy activation and controlled authorized-recipient acceptance. Cancellation-wins branch remains isolated-test evidence;the native race was dispatch-wins. Production dispatch remains unavailable.'},
    {'id': 'RUNTIME-RENDERER-DRIFT','severity':'high','status':'LOCAL_BASELINE_CORRECTION_TESTED_NOT_INSTALLED',
     'root_cause':'Canonical configuration renderer retained the old /var/lib credentials placement and pre-pressure-correction runner digest after production moved to a protected /etc root.',
     'correction':'Match accepted protected placement and pressure-safe runner. Explicit future private targets must match the receipt binding. Preserve the existing shared inference lock; no live credentials rewritten.',
     'verification':'50 fictional in-memory renderer checks plus16 hosted composition checks; no files installed, production credentials read or model request.'},
    {'id':'APPOINTMENT-ADMIN-PRESENTATION','severity':'medium','status':'LOCAL_CORRECTION_TESTED_NOT_DEPLOYED',
     'root_cause':'Saved-hours summary always showed08:00-17:00 fallback;partial weekly settings could infer an open day;browser-local day could differ from Manila.',
     'correction':'Use loaded saved hours independently of drafts,reject unconfirmed weekly rows,show honest initial state and use Manila calendar boundaries.',
     'verification':'Three calendar/contract tests plus three mounted page checks passed with inert Axios. Two current desktop/mobile screenshots inspected:zero render errors,unstyled controls,overflow or writes;no production requests.',
     'remaining':'Consolidated deployment and authorized operational acceptance; no business policy changed.'},
    {'id':'SELECTED-REPORT-PRINT-SCOPE','severity':'medium','status':'LOCAL_CORRECTION_TESTED_NOT_DEPLOYED',
     'root_cause':'Print selected report printed the whole dashboard, including unrelated recent-request panels and navigation outside the chosen report.',
     'correction':'Scope print to the existing report subtree,hide unrelated siblings/filters,expand only report appendices,and restore DOM afterprint or failure.',
     'verification':'12 pure/mounted tests passed. Four desktop/mobile actual print-media checks plus two clearly fictional desktop PDFs:outside content hidden,report visible,appendices open,zero overflow/render errors. No production requests or records.',
     'remaining':'Consolidated deployment and authorized print/combined-filter acceptance with operational data.'},
    {'id':'ANDROID-REMOTE-NOCOST-ELIGIBILITY','severity':'high','status':'POSTPONED_BY_USER_NO_AUTHORIZED_OWNER_NOCOST_UNCONFIRMED',
     'root_cause':'Phone unavailable and local emulator launch blocked by memory;Firebase quota documentation lists Spark tests while current console setup requires Blaze billing.',
     'correction':'Prepared original-v11 digest-bound launch-only review and script draft. No project,account,billing linkage,APK upload,test or EAS build performed.',
     'verification':'Primary Firebase quota/setup/terms/migration documentation reviewed. No-cost personal/project quota and contractual eligibility cannot be established without an authorized account owner. Strict Robo failure may resume crawling;draft provider acceptance still required.',
     'remaining':'Authorized eligible institutional owner privately verifies no-billing admission/quota,then explicit digest/project-bound upload approval. Stop if any billing upgrade is required;genuine runtime crash trace still absent.'},
    {'id':'OLDER-APK-SUBMISSION-CONTRACT','severity':'high','status':'ONE_DOCUMENT_CONTRACT_FAILURE_REPRODUCED_CURRENT_SOURCE_HAS_FIELDS',
     'root_cause':'Owner-identified f61f832c build is version10. Its original Hermes bundle lacks expected_fee_version and expected_policy_sha256. The current API requires acknowledged quotes/policy; isolated old-shape request returns409:Review the current fee quote before submitting.',
     'correction':'Retain the current mobile quote/policy acknowledgement fields and backend validation;do not weaken permissions or revert to the old APK. Preserve source candidates separately from the exact uploaded archive.',
     'verification':'OWNER-V10-V11-COMPARISON.json and OLDER-DOCUMENT-CONTRACT.json:both original digests/package/signer compared. Older preserved source is a candidate;exact archive binding remains unverified. Both builds use Hermes/New Architecture;neither alone is a demonstrated crash cause.',
     'remaining':'Original older-device HTTP failure details for other operations,exact source-archive binding and native version11 startup trace. Do not claim every older submission failure is explained.'},
    {'id':'LOCAL-EXPO-GO-ENVIRONMENT','severity':'medium','status':'LOCAL_WEB_API_DATABASE_AND_ANDROID_BUNDLE_READY_PHONE_EXECUTION_PENDING',
     'root_cause':'Prior isolated profile was loopback-only and custom native screen protection prevented Expo Go inspection;the laptop also has only4GiB RAM.',
     'correction':'Explicit development-only RFC1918 LAN profile,private new MariaDB,fictional resident/admin accounts,captured local OTP,actual compiled admin source and Expo Go native screen-capture protection. Missing protection fails closed;custom CameraX/MLKit implementation remains intact.',
     'verification':'14 focused mobile/profile/security checks,36 PHP LAN boundary checks,current TypeScript compilation and actual10.9MB Android development bundle passed. Network rebind refreshed the bundle endpoint and QR without resetting records. First Metro exit preserved;compiled frontend avoids concurrent Vite transforms. Services use one1.25GiB job/one CPU and continuous128MiB reserve. No production/provider connection.',
     'remaining':'Same-network Expo Go welcome/login/forms and device rendering. Expo Go cannot establish custom native KYC or standalone crash resolution. Private fixture fees/approvals are synthetic only;real activation remains gated.'},
    {'id':'LOCAL-HTTP-CROSS-CLIENT-SYNC','severity':'medium','status':'ACTUAL_LOCAL_HTTP_CONTROLLER_MARIADB_WORKFLOWS_PASS_DEVICE_PENDING',
     'correction':'Exercise existing mobile form shapes against actual local PHP APIs with normal sessions,CSRF,ownership and transactions;use only isolated fictional data.',
     'verification':'Appointment automatic approval/replay/admin visibility;document synthetic-policy automatic approval/replay/admin queue;JSON/multipart complaint receipt/admin visibility;admin complaint review/resident history/one notification;stale revision409 and resident staff-update403;reschedule/admin synchronization/cancellation/released capacity all passed. Captured admin OTP consumed through normal endpoint. No new production rows or provider calls.',
     'remaining':'Actual Expo Go/native client execution,full registration/gated KYC,document generation/issuance and real-provider/device notification acceptance. Python HTTP clients do not establish mobile UI execution.'},
    {'id':'LOCAL-LAN-STALE-ADDRESS','severity':'medium','status':'DETECTED_NETWORK_REBIND_AND_ACTUAL_LAN_ACCEPTANCE_PASS',
     'root_cause':'Laptop changed from172.20.10.2/28 to10.120.27.32/24;existing listeners and QR retained the old address while localhost remained available.',
     'correction':'Discover one active private IPv4/gateway adapter at startup,validate subnet,explicitly rebind the owned session while preserving its private database/accounts,generate QR from current state,and detect subsequent network changes. Stale QR requests fail closed. No network/firewall settings changed.',
     'verification':'Nine parser/admission checks passed. Actual current-LAN Metro/status,SDK54 manifest,current-address Android bundle,PHP resident login,cookie session,existing fixtures and QR all passed. Other private configuration fields remain identical;prior state/config/QR and failed probes preserved.',
     'remaining':'Phone-side same-network Expo Go acceptance;standalone v11 crash remains separate. Future network changes require explicit local rebind,not automatic service retries.'},
    {'id':'LOCAL-EXPO-GO-CLIENT','severity':'medium','status':'PHONE_HOTSPOT_CONNECTIVITY_UNVERIFIED_DEPRIORITIZED_BY_USER',
     'root_cause':'Phone supplies laptop hotspot. Owner Chrome cannot reach Metro;Expo Go gives generic error. Full network-path cause is unconfirmed and separate from standalone v11 crash.',
     'correction':'Prioritize original APK comparison and real localhost integration. Stop Metro from occupying the limited development budget;use only the owned database,PHP and compiled admin site. Do not change firewall or native dependencies by guessing.',
     'verification':'Prior LAN/bundle receipt retained. Later regular-owner manifest probe timed out and remains failed;token context evidence does not establish phone connectivity. LOCALHOST-ONLY-READINESS.json now verifies current admin assets and PHP. No production or network/firewall change.',
     'remaining':'Optional same-network phone inspection when convenient. It is not a blocker for source,localhost or release preparation;native startup acceptance remains mandatory.'},
    {'id':'LOCAL-IDENTITY-TRANSPORT','severity':'high','status':'LOCAL_CORRECTIONS_ACTUAL_CLIENT_REGISTRATION_AND_ADMIN_SYNC_PASS',
     'root_cause':'Registration/KYC clients and synthetic fixture retained loopback despite explicit LAN selection;inner intake origin gate also used a fixed loopback list. Local private image setup omitted the deny marker required for evidence storage,causing upload503.',
     'correction':'Use explicit synthetic local transport consistently;retain release/genuine endpoint conflicts and synthetic policy checks. Reuse admitted origin composition and initialize the private deny marker without weakening image/storage checks. Add lightweight localhost mode preserving the DB.',
     'verification':'IDENTITY-TRANSPORT-CHECKPOINT.json:48 focused mobile cases,current TypeScript pins,LAN/CORS boundaries and router syntax passed. Actual mobile TypeScript client completed PHP multipart upload,real Tesseract on labeled fictional image,review,captured OTP and pending submission. Admin queue/detail and status-only applicant login passed with no activation.',
     'remaining':'Current consolidated release;native camera/biometrics,mobile UI,real Gmail inbox and standalone startup acceptance remain separate. Initial failed attempts preserved;no real identity input or production change.'},
    {'id':'OLDER-APK-STARTUP-COMPARISON','severity':'high','status':'EXACT_APKS_AND_EAS_METADATA_COMPARED_NATIVE_CAUSE_UNCONFIRMED',
     'root_cause':'Exact older build is version10/SDK54/original signer. EAS commit exists locally but is only a differing initial scaffold with no native folder;uploaded uncommitted source cannot be recovered from that commit alone. Version11 has null EAS commit metadata.',
     'correction':'Preserve older source candidate and exact APK separately. Compare compiled startup calls and ARM64 sections instead of reverting or treating Git metadata as exact archive binding.',
     'verification':'EAS-V10-V11-PROVENANCE.json,GIT-V10-PROVENANCE.json,V10-V11-COMPILED-STARTUP-NATIVE-COMPARISON.json,V10-V11-CHANGED-LIBRARY-SECTIONS.json. Fifteen common libraries are byte-identical;five further changed libraries have matching inspected code/data sections and only differing build-id among those sections. MainApplication/entrypoint/package-list external call order matches. ARM64 symbol-name coverage found zero uncovered strong imports in both;manifest coverage found no missing enabled packaged component or referenced app resource. Neither executes the native runtime. Owner latest clarification:v10 opens AND complaints successfully submit;do not classify all older submissions as broken.',
      'remaining':'Owner revised the gate:prepare version12 from corrected compatible source,validate available checks,and request ONE explicit free-plan build authorization. Exact crash cause remains unconfirmed;physical-device startup and available functional acceptance are mandatory before replacing the website download. Different code-generation sections,new KYC modules and activity security lifecycle remain review candidates,not proven failures.'},
]
for item in new:
    existing = next((v for v in tracker['issues'] if v['id'] == item['id']), None)
    if existing:
        existing.update(item)
    else:
        tracker['issues'].append(item)
for issue in tracker['issues']:
 if issue['id']in ['ADMIN-UX-REPORT-HIERARCHY','ANALYTICS-FILTER-AUTOLOAD']and(E/'ADMIN-REDESIGN-CHECKPOINT.json').exists():
  issue['status']='LOCAL_SOURCE_REGRESSION_POPULATED_VISUAL_VERIFIED_NOT_DEPLOYED'
  issue['verification']='ADMIN-REDESIGN-CHECKPOINT.json:314 distinct assertions accepted across full313/314 and corrected43-case followup;38 populated route views plus8 tone rechecks;3 empty views and4 actual print-media views. One remaining empty mobile report view stopped for host memory reserve. No provider or production calls.'
for issue in tracker['issues']:
    issue.update(module=issue['id'], implementation_status=issue['status'])
    issue['confirmed_issue'] = issue.get('root_cause', issue.get('evidence', issue.get('remaining', issue['status'])))
    issue['required_correction'] = issue.get('correction', issue.get('next', issue.get('remaining', 'See acceptance matrix.')))
    issue['test_evidence'] = issue.get('verification', issue.get('evidence', 'See acceptance matrix.'))
    issue['remaining_dependencies'] = issue.get('remaining', issue.get('next', 'See acceptance matrix; no full acceptance inferred.'))
tracker['production_activation_requested']=False
tracker['priorities']=[
   {'rank':1,'item':'Version12 standalone Android candidate','next':'Freeze current corrected compatible source,complete available prebuild checks,request ONE explicit free-plan EAS build authorization,then verify original signer/package/API and owner physical-device startup. Preserve crash uncertainty;no publication before physical acceptance.'},
 {'rank':2,'item':'Local mobile workflow acceptance','next':'37 actual screen/Axios/CSRF/PHP/MariaDB checks now passed for appointment,complaint and three documents;registration upload,Tesseract,captured OTP,pending submission/admin visibility retained. Native controls,camera,biometrics and physical workflows remain separate.'},
 {'rank':3,'item':'Scheduled delivery integration','next':'Current native races passed. Validate positive Linux/systemd/HTTP admission;review new table,unit and private policy before requesting activation approval.'},
 {'rank':4,'item':'Consolidated release','next':'Freeze and review one coherent release after actionable local defects are corrected; preserve R11 meanwhile.'}]
tracker['external_requirements']=['Physical Android acceptance','Authorized document fees/requirements/reviewer and cashier policy','Institutional real-identity processing/key-custody/staff activation']
write(paths[1], tracker)

modules = [
 ('Public website/download', 'R11 availability notice served; known failed v11 installation links withheld.', '30 source cases, four rendered local views; exact public R11 files match.', 'Corrected signed Android release and device acceptance; retained raw APK is diagnostic, not accepted stable.'),
 ('Admin interfaces', 'Existing interfaces, navy/gold styling, recovered panels and policy locks retained; DEMO absent.', '38 local desktop/mobile screenshots +12 rechecks; owner R10 six-page styling/lock checks.', 'Full button/modal/write acceptance across every page remains partial; three h1-only title failures were auditor defects.'),
 ('Analytics/reports', 'Database snapshots, filters, seven charts per dashboard/analytics view.', 'Owner authenticated R9: actual aggregates, valid contract, positive chart dimensions, zero dimension warnings/overflow.', 'Printing and every combined filter permutation not accepted end-to-end.'),
 ('Appointments', 'Recovered Mon-Sat08:00-17:00,30min slots,Sunday closure and09:30 dated override;automatic slot approval. Local summary/weekly-response/Manila calendar presentation corrected without changing policy.', 'Production availability passed;78 isolated workflow checks,shared integration324 inherited/new checks,37 mobile JS cases across modules. Actual MariaDB10.4 concurrent capacity fixture:one approved,one409,one notice,four atomic audits,zero remaining slots. Local presentation:three calendar+three mounted checks and two inspected desktop/mobile screenshots.', 'Mobile HTTP create/cancel/reschedule and administrator synchronization;production-version native/HTTP acceptance. No invented breaks/holiday/daily quota.'),
 ('Documents/fees', 'Three existing types, queue visibility, policy-gated actions, approved automatic eligibility or manual exceptions.', 'Owner corrected reads200 with missing-policy restrictions;165 isolated compliance/eligibility checks.', 'Actual fees/free confirmation, supporting requirements, approved policy/issuer references and authorized reviewer/cashier assignments.'),
 ('Complaints', 'Automatic receipt/acknowledgment, status history, owner checks, evidence validation and manual resolution.', 'Owner read endpoint200;145 isolated service checks including rollback/replay/notification uncertainty and image decoder.', 'Mobile HTTP submission/admin update/notification synchronization and native concurrency.'),
 ('Authentication/Gmail', 'Admin login and Gmail OTP, protected API sessions; resident flows implemented. Local SMTP command-limit correction retained for consolidation.', 'Owner private admin login/OTP passed; protected session remained200. Local core mail24/configuration67 inert transport checks passed.', 'Resident device login/logout/session restoration/password recovery and mobile OTP acceptance. Local SMTP correction not deployed.'),
 ('Registration/OCR/facial KYC', 'Complete existing interfaces retained behind policy lock; genuine Tesseract/YuNet/SFace design, encrypted evidence and manual identity review.', 'Owner four-interface DOM acceptance: zero enabled processing controls, identity requests or overflow. Seven additional local inert suites passed:KYC84,synthetic controller657,OTP acknowledgements34,intake metadata30,password recovery21,OCR contract14,session revocation1. No images, providers or biometric engines executed.', 'Institutional/privacy/key-custody/staff activation, authorized fixtures and complete gated end-to-end/runtime acceptance.'),
 ('Notifications/announcements', 'Working reads and transaction-coupled in-app queues; explicit uncertainty and duplicate protections. Local queue, Gmail adapter, operator state/cancellation methods and single-pass worker implemented but not routed/enabled.', 'Accepted reads; shared workflow324 inherited/new checks. Manila parser18,controller52,queue51,operator/worker38,inert Gmail adapter22. Native two-worker MariaDB claim test:one inert handoff,three audits,owned server stopped. No real provider calls.', 'Reviewed queue HTTP/private runtime composition, operator UI, native cancellation-race acceptance and production table approval. No historical backfill or retired/synthetic worker activation; SMS postponed. Mobile receipt still unverified.'),
 ('OroBot', 'Genuine local Qwen, fixed public guidance and truthful fallback, existing CPU/RAM/swap/pressure safeguards.', 'Owner R9 application response provider_used=true, ai_grounded_conversation, answer+public sources. Reused, no benchmark repeated.', 'Mobile rendering/request acceptance after stable Android startup; preserve bounds.'),
 ('Database', 'Existing oro_live_v2 records and completed upgrade preserved.', 'Accepted bounded production snapshot:71FK,0orphans;77unique indexes,0duplicate groups.', 'Does not establish identity similarity checks or every transaction/concurrency path; no audit/migration repeated.'),
 ('Android', 'Original project/package/key/API retained; local icon/Metro/native configuration and navigation compatibility corrections.', 'Strict dependency graph,46peer edges,TypeScript,targeted tests,23native source checks,Hermes export and37 selected JS workflow tests passed. Native libraries compiled; full Java17 assembly stopped on host allocation. Alternate diagnostic APK verified with all1336 original non-native entries unchanged and26 x86 libraries. No v12 candidate sealed.', 'Physical v11 crash cause unconfirmed. ARM-on-x86 translation and local JVM/cache/LLVM/Ninja failures do not identify the phone defect. Diagnostic retains the original package but changes ABI,signer and native optimization; no release or physical-device acceptance inferred.'),
]
module_updates={
 'Admin interfaces':('Existing interfaces,navy/gold styling,recovered panels and policy locks retained;DEMO absent. Actual current source served on localhost with a fictional-only banner.',
  '38 prior local desktop/mobile screenshots+12 rechecks and owner R10 checks retained. Actual local HTML/JS/CSS hashes match the current compiled source;local compilation passed without a mock screenshot entry point.',
  'User visual inspection of current localhost and remaining button/modal/write acceptance. HTTP/readiness and earlier fixture screenshots do not prove every current operational page.'),
 'Appointments':('Recovered Mon-Sat08:00-17:00,30min single-occupancy slots,Sunday closure and dated09:30 override retained. Local summary/weekly/Manila presentation corrected;automatic approval preserved.',
  'Prior production availability and native MariaDB capacity fixture retained. Actual local HTTP resident creation,replay,admin visibility,reschedule,admin synchronization,cancellation and released capacity passed against a separate fictional database.',
  'Actual Android screen/form execution and eventual physical production acceptance;no invented real break/holiday/daily quota.'),
 'Documents/fees':('Three existing document types and policy-gated automatic eligibility/manual exceptions retained. Current mobile supplies acknowledged quote and policy digests.',
  'Local HTTP fictional-policy automatic approval,replay and administrator queue visibility passed. Older v10 payload missing acknowledgement fields reproduced409;actual original v10 bundle lacks both fields. This does not prove every old-device failure.',
  'Official fees/free confirmation,requirements,approval references and reviewer/cashier assignments. Native/mobile request UI,generation and issuance acceptance remain pending;local zero TEST amounts are not official fees.'),
 'Complaints':('Automatic receipt and acknowledgment,revision-controlled staff review,owner histories,protected evidence and manual resolution retained.',
  '145 isolated checks retained. Actual local JSON and multipart submissions appeared in admin list;staff under-review update appeared in resident history with one notification. Resident staff-update403 and stale-review409 passed.',
  'Android UI/file-upload execution,native concurrency and actual operational staff resolution/notification delivery. No automatic substantive resolution fabricated.'),
 'Authentication/Gmail':('Existing login,CSRF and session controls retained. Separate local fictional resident/admin and captured local email OTP available for inspection.',
  'Prior owner production administrator Gmail OTP accepted. Actual local mobile TypeScript registration client completed upload,Tesseract on fictional image,review,captured OTP and pending submission.48 focused mobile cases/current TypeScript passed. Personal access22 HTTP/ACL checks include dedicated logins and full captured-email password recovery/replay denial on a separate fictional pending account. SQL1064 rate-limit defect corrected locally;no real email provider.',
  'Android login/logout/session persistence,password recovery and real mobile Gmail delivery acceptance. Captured fake email is not Gmail inbox delivery proof;no production account changed.'),
 'Analytics/reports':('Database snapshots,filters,seven charts per dashboard/analytics view;local selected-report print scoping excludes unrelated panels.',
  'Owner R9 real aggregates and chart dimensions accepted. Local12 pure/mounted print tests and4 actual desktop/mobile print-media views plus2 fictional PDFs passed;outside content/filters hidden and report appendices expanded.',
  'Consolidated deployment and authorized combined-filter/report-print acceptance with operational data remain pending.'),
 'Notifications/announcements':('Working reads and transaction-coupled in-app queues. Local protected HTTP/CLI scheduled-email composition,originator revocation checks and existing administrator enrollment/state/cancellation UI implemented;not enabled.',
  'Actual local complaint staff update generated one resident in-app notification.55 queue checks counted once,31 HTTP-boundary,38 operator/worker,38 policy/profile/account,22 inert adapter and14 mounted UI checks passed. Four queue views inspected. Current MariaDB10.4 two-dispatcher and dispatch-vs-cancel races passed with one inert handoff/three audits each. No real SMTP transport.',
  'Positive Linux/systemd/private policy and actual admitted HTTP acceptance,reviewed new production table/unit/private policy activation and controlled authorized-recipient test. Native race exercised dispatch-wins;no mobile receipt accepted;SMS postponed.'),
 'Android':('Original project/package/key/API retained;local icon/Metro/maintained-native and navigation corrections. Separate explicit local Expo Go profile compiles against isolated LAN API;custom native camera retained.',
  'Exact v10/v11 APK digests,original signers and EAS SDK54 metadata compared. Older Git commit is a differing initial scaffold,not exact upload source. MainApplication/entrypoint/package-list ordered external calls match.15 common native libraries are byte-identical;five more have matching inspected code/data sections with only differing build-id among those sections.48 focused client cases,current TypeScript and actual registration HTTP workflow passed. No demonstrated native crash cause;emulator memory-blocked,Firebase postponed.',
  'Actual compatible startup trace and demonstrated correction,final Doctor/native synchronization,available runtime and eventual physical-device acceptance before any approved v12 build/publication. No current stable APK or full system acceptance.'),
}
module_updates['Admin interfaces']=(
 'Deployment is correct per owner;newer-module design deficiencies are addressed locally with shared navy/gold operational summaries,compact filters,section headings,pricing badges and authorized payment search. No replacement placeholders or production changes.',
 '314 distinct assertions accepted across preserved full run and corrected focused followup.19 routes/38 populated desktop-mobile views,8 color rechecks,3 empty views and4 selected-print views inspected. One empty-report view memory-blocked. Fictional fixtures are not live workflow proof;current real compiled localhost assets are separately verified.',
 'Current localhost user inspection,remaining dialogs/actions and eventual consolidated deployment. Staff capability editor is not implemented;appointment officials do not grant staff permissions.')
module_updates['Registration/OCR/facial KYC']=(
 'Complete distinct interfaces remain policy-locked in production. Local captured-email registration uses actual TypeScript client,private isolated DB and genuine Tesseract on labeled fictional PNG;manual approval remains separate.',
 'Prior production four-interface lock acceptance retained. Actual local registration upload/OCR/review/captured OTP/pending submission and admin intake visibility passed;no real identity or native face comparison acceptance inferred.',
 'Genuine camera/YuNet/SFace fixture/runtime review and full staff approval/login lifecycle;institutional real-data,key-custody and reviewer activation approvals.')
for name,description in {
 'Appointments':'Additional actual mobile screen/Axios/CSRF/PHP/MariaDB acceptance passed for eligible officials/capacity,review,automatic booking approval,double-click suppression,admin visibility and cancellation/history. Native date picker and device networking are not tested.',
 'Documents/fees':'Additional20 actual-screen checks passed for all three types,canonical purpose/business forms,fee-version/policy acknowledgements,synthetic deterministic auto-approval,admin queue visibility and the real24-hour duplicate409. Fresh labeled automation resident used;no duplicate guard weakened.',
 'Complaints':'Additional actual current mobile form/multipart Axios/CSRF/PHP/MariaDB receipt,duplicate-click suppression and admin API visibility passed. Native photo capture/upload and admin browser action remain separate.',
 'Android':'37 actual current mobile service-screen integration checks passed with inert native widgets;this is not standalone Android or Expo Go/device acceptance. Exact native crash cause remains unconfirmed.'}.items():
 implementation,evidence,remaining=module_updates[name];module_updates[name]=(implementation,evidence+' '+description,remaining)
modules=[(name,*module_updates[name])if name in module_updates else(name,implementation,evidence,remaining)for name,implementation,evidence,remaining in modules]
matrix = {'status': 'INCOMPLETE_LOCAL_FIRST_ENGINEERING', 'production': 'R11_PRESERVED',
    'modules': [{'module': name, 'confirmed_implementation': implementation, 'actual_evidence': evidence,
                 'remaining': remaining, 'mobile_runtime_acceptance': 'NOT_PASSED'}
                for name, implementation, evidence, remaining in modules],
    'test_scope': 'Isolated services, source checks, prior rendered UI and explicitly identified owner production evidence are separate.',
    'new_eas_builds': 0, 'new_production_deployments_in_this_local_first_phase': 0}
matrix['latest_android_diagnostic']=native_result
matrix['verified_abi_diagnostic_apk']=abi_result
matrix['offline_android_runtime']=runtime_result
matrix['android_diagnostic_package_correction']=native_dir+'DIAGNOSTIC-PACKAGE-REPORT-CORRECTION.json'
matrix['native_library_stages']=[read(p) for p in native_stages[1:3] if (B/p).exists()]
cancel_path='docs/verification/local-baseline-20261209/scheduled-email-native-cancel-race/RESULT.json'
matrix['additional_native_cancellation_test']=read(cancel_path) if (B/cancel_path).exists() else {'status':'NOT_RUN'}
matrix['evidence_index']={
 'admin_pages':'docs/verification/local-baseline-20261209/ADMIN-PAGE-ACCEPTANCE.json',
 'native_scheduled_queue':'docs/verification/local-baseline-20261209/scheduled-email-native/RESULT.json',
 'operator_worker':'docs/verification/local-baseline-20261209/notification-corrections-r5/RESULT.json',
 'identity_boundaries':'docs/verification/local-baseline-20261209/identity-boundaries/RESULT.json'}
matrix['evidence_index']['native_appointment_capacity']='docs/verification/local-baseline-20261209/appointment-native/RESULT.json'
matrix['evidence_index']['appointment_presentation_visual']='docs/verification/admin-complete-visual-20261209/r8/RESULT.json'
matrix['evidence_index'].update(scheduled_email_composition='docs/verification/local-baseline-20261209/scheduled-email-composition-r2/RESULT.json',
 scheduled_email_queue_views='docs/verification/admin-complete-visual-20261209/r11/RESULT.json',
 report_print_media='docs/verification/admin-complete-visual-20261209/r12/RESULT.json',
 original_apk_startup_dex=native_dir+'EXACT-V11-STARTUP-DEX-AUDIT.json',
 original_apk_camera_registration=native_dir+'EXACT-V11-EXPO-REGISTRATION-AUDIT.json',
 remote_diagnostic_review='tools/android-runtime/FIREBASE-LAUNCH-ONLY.REVIEW.txt',
 original_apk_native_headers=native_dir+'EXACT-V11-NATIVE-ELF-AUDIT.json',
 selected_report_print='docs/verification/local-baseline-20261209/SELECTED-REPORT-PRINT.json',
 postponed_remote_diagnostic='docs/verification/local-baseline-20261209/REMOTE-ANDROID-DIAGNOSTIC.json')
local_dir='docs/verification/local-development-20261210/'
matrix['evidence_index'].update(
 actual_mobile_screens='docs/verification/local-development-20261210/ACTUAL-MOBILE-SCREEN-INTEGRATION.json',
 actual_mobile_service_forms='docs/verification/local-development-20261210/MOBILE-SCREEN-HTTP-r1.json',
 actual_mobile_document_forms='docs/verification/local-development-20261210/MOBILE-DOCUMENT-SCREEN-HTTP-r4.json',
 admin_redesign_checkpoint='docs/verification/local-baseline-20261209/ADMIN-REDESIGN-CHECKPOINT.json',
 reviewed_admin_visual='docs/verification/admin-complete-visual-20261209/r18/REVIEWED-RESULT.json',
 current_admin_visual='docs/verification/admin-complete-visual-20261209/r20/RESULT.json',
 current_admin_print='docs/verification/admin-complete-visual-20261209/r15/RESULT.json',
 apk_manifest_components=native_dir+'V10-V11-MANIFEST-COMPONENT-COVERAGE-r2.json',
 apk_arm64_symbols=native_dir+'V10-V11-ARM64-SYMBOL-COVERAGE.json',
 older_eas_provenance=native_dir+'EAS-V10-V11-PROVENANCE.json',older_git_provenance=native_dir+'GIT-V10-PROVENANCE.json',
 compiled_native_comparison=native_dir+'V10-V11-COMPILED-STARTUP-NATIVE-COMPARISON.json',native_sections=native_dir+'V10-V11-CHANGED-LIBRARY-SECTIONS.json',
 identity_transport_checkpoint=local_dir+'IDENTITY-TRANSPORT-CHECKPOINT.json',actual_registration_client=local_dir+'REGISTRATION-CLIENT-HTTP-r4.json',registration_admin_sync=local_dir+'REGISTRATION-ADMIN-SYNC-r1.json',
 localhost_only_readiness=local_dir+'LOCALHOST-ONLY-READINESS.json',
 personal_test_access=local_dir+'PERSONAL-TEST-ACCESS-ACCEPTANCE-r2.json',
 older_apk_comparison=native_dir+'OWNER-V10-V11-COMPARISON.json',
 older_apk_dex=native_dir+'EXACT-V10-STARTUP-DEX-AUDIT.json',
 older_document_contract=local_dir+'OLDER-DOCUMENT-CONTRACT.json',
 local_services=local_dir+'LOCAL-SERVICES.json', local_readiness=local_dir+'LOCAL-READINESS.json',
 local_http=local_dir+'HTTP-ACCEPTANCE-r3.json',local_document_multipart_http=local_dir+'WORKFLOW-HTTP-ACCEPTANCE-r1.json',
 local_admin_resident_sync=local_dir+'ADMIN-RESIDENT-SYNC-r1.json',local_profile_checkpoint=local_dir+'LOCAL-PROFILE-CHECKPOINT.json',
 current_native_scheduled_queue=local_dir+'SCHEDULED-NATIVE-r1.json',
 local_expo_android_bundle=local_dir+'EXPO-GO-BUNDLE-r3.json',
 current_lan_rebind=local_dir+'NETWORK-REBIND-ACCEPTANCE-r1.json',
 expo_go_client_error=local_dir+'EXPO-GO-CLIENT-ERROR-CLASSIFICATION.json',
 current_typescript='docs/verification/local-baseline-20261209/mobile-types-full-regression-r2/RESULT.json',
 compiled_local_frontend=local_state.get('compiled_admin_receipt','docs/verification/local-baseline-20261209/LOCALHOST-INSPECTION-COMPILE.json'))
matrix['local_development']={'admin_url':'http://127.0.0.1:33940','expo_qr':'http://127.0.0.1:33940/local-expo-qr.svg'if local_state.get('expo_url')else None,
 'expo_url':local_state['expo_url'],'local_api':local_state['api_url'],
 'scope':'Owned fictional localhost-only environment;Metro and LAN listeners are paused. Check current state before using. No DB reset or production change.',
 'native_or_phone_acceptance':False,'actual_credentials_kept_outside_htdocs':True}
for client in ['frontend','mobile']:
 results=sorted(E.glob(client+'-full-regression-*/RESULT.json'))
 if results:matrix.setdefault('full_client_regressions',{})[client]=read(results[-1].relative_to(B).as_posix())
write('docs/verification/local-baseline-20261209/ACCEPTANCE-MATRIX.json', matrix)
lines = ['OROCONNECT CONSOLIDATED ACCEPTANCE — LOCAL FIRST', 'Production preserved at R11. System is not fully accepted.',
         'Authoritative source: development/defense2/unified (AUTHORITATIVE-BASELINE.json).',
         'No new EAS build, production migration, model benchmark or minor deployment requested.', '']
for name, implementation, evidence, remaining in modules:
    lines += [name, 'Implementation: '+implementation, 'Evidence: '+evidence, 'Remaining: '+remaining, '']
(B / paths[2]).write_text('\n'.join(lines), encoding='utf-8')
# Refresh only the living review inventory. Sealed release reviews are never rewritten.
manifest = B / paths[3]
entries = {line[66:] for line in manifest.read_text(encoding='utf-8').splitlines() if len(line) > 66}
entries.update(['AUTHORITATIVE-BASELINE.json', owner_receipt,
    'tools/audit-apk-native-symbols.py','tools/audit-apk-manifest-components.py',
    'tools/run-admin-redesign-verification.py','tools/visual-review-all-admin.cjs',
    'tools/review-admin-redesign-visual.py','tools/record-admin-redesign-checkpoint.py','tools/prepare-consolidated-local-review.py','tools/verify-consolidated-local-review.py','tools/verify-final-local-engineering-state.py',
    'frontend/tailwind.config.js',
    'tools/build-final-module-matrix.py','docs/FINAL-MODULE-ACCEPTANCE.json',
    'frontend/src/components/OperationalSummary.jsx','frontend/src/pages/Dashboard.jsx',
    'frontend/src/pages/DocumentFinance.jsx','frontend/src/pages/DocumentFinance.race.test.jsx',
    'frontend/src/pages/DefenseDashboard.race.test.jsx','frontend/src/test/CompleteAdminRoutes.race.test.jsx',
    'frontend/src/test/adminAuditFixture.jsx','frontend/src/admin/documents/DocumentPriceManagement.jsx',
    'frontend/src/utils/scheduledNotificationTime.js', 'frontend/src/pages/ScheduledNotifications.jsx',
    'tools/tests/scheduled-notification-time.test.cjs', 'tools/reconcile-local-baseline.py',
    'tools/audit-literal-api-links.py', 'tools/check-local-service-automation.py',
    'tools/prepare-low-memory-v11-diagnostic.py', 'tools/continue-v11-x86-low-memory.py',
    'tools/reconcile-local-first-status.py'])
entries.update(p.relative_to(B).as_posix() for p in E.glob('*.json'))
entries.update(p.relative_to(B).as_posix() for p in (E/'service-automation').glob('*.json'))
entries.update(p.relative_to(B).as_posix() for p in E.glob('notification-corrections*/RESULT.json'))
entries.update(p.relative_to(B).as_posix() for p in E.glob('scheduled-email-native*/RESULT.json'))
entries.update(p.relative_to(B).as_posix() for p in E.glob('appointment-native*/RESULT.json'))
entries.update(p.relative_to(B).as_posix() for p in E.glob('identity-boundaries/RESULT.json'))
entries.update(['backend/services/ScheduledNotificationInput.php','backend/services/MailService.php',
 'backend/services/scheduled/ScheduledEmailQueue.php','backend/services/scheduled/ScheduledGmailTransport.php',
 'backend/tests/ScheduledEmailQueueTest.php','backend/tests/ScheduledGmailTransportTest.php','backend/tests/CoreMailTransportTest.php',
 'backend/tests/support/NotificationTransportProbe.php','backend/migrations/20261209_scheduled_email_dispatches.REVIEW.sql',
 'tools/check-local-notification-corrections.py','tools/record-shared-workflow-evidence.py',
 'tools/check-scheduled-email-native.py','tools/record-local-acceptance-checkpoint.py',
 'backend/tests/support/ScheduledEmailNativeFixture.php','backend/tests/OfficialCoreRuntimeConfigurationTest.php',
 'tools/official-release-config/OfficialCoreRuntimeConfiguration.php',
 'backend/services/scheduled/ScheduledEmailWorker.php','backend/services/scheduled/README.txt',
 'backend/tests/ScheduledEmailOperationsTest.php','tools/check-local-identity-boundaries.py',
 'tools/build-admin-page-acceptance.py','backend/tests/support/AppointmentNativeFixture.php',
 'tools/prepare-appointment-native-fixture.py','tools/check-appointment-native.py'])
entries.update(p.relative_to(B).as_posix() for p in (B/'tools').glob('*v11*.py'))
entries.update(p.relative_to(B).as_posix() for p in (B/'docs/verification/android-runtime-crash-20261209').glob('*RESULT.json'))
entries.update(p.relative_to(B).as_posix() for p in (B/'docs/verification/android-runtime-crash-20261209').glob('*JDK17*.json'))
entries.add('docs/verification/android-runtime-crash-20261209/ISOLATED-NINJA-LONG-PATH-PROBE.json')
entries.update(['tools/collect-android-crash.cjs','tools/tests/android-crash-package-scope.test.cjs',
 'tools/record-diagnostic-package-correction.py',native_dir+'DIAGNOSTIC-PACKAGE-REPORT-CORRECTION.json'])
if abi_result:entries.add(abi_path)
if (B/admission_path).exists():entries.add(admission_path)
entries.update(['frontend/src/pages/AppointmentSettings.jsx','frontend/src/utils/appointmentCalendar.js',
 'frontend/src/pages/AppointmentSettings.race.test.jsx','tools/tests/appointment-calendar.test.cjs',
 'tools/record-appointment-presentation-checkpoint.py'])
entries.update(p.relative_to(B).as_posix() for p in (B/'docs/verification/admin-complete-visual-20261209/r8').glob('*.json'))
entries.update(['backend/services/scheduled/ScheduledEmailHttp.php','backend/services/scheduled/ScheduledEmailRuntime.php',
 'backend/controllers/ScheduledEmailController.php','backend/bin/scheduled-email-worker.php','backend/routes/api.php',
 'backend/tests/ScheduledEmailHttpTest.php','backend/tests/ScheduledEmailRuntimePolicyTest.php',
 'tools/check-scheduled-email-composition.py','tools/run-full-client-regression.py','tools/tests/forbid-test-network.cjs',
 'tools/official-release-config/oroconnect-scheduled-email.service.template','tools/official-release-config/oroconnect-scheduled-email.timer.template',
 'frontend/src/components/ScheduledEmailDeliveryPanel.jsx','frontend/src/components/ScheduledEmailDeliveryPanel.race.test.jsx',
 'frontend/src/pages/ScheduledNotifications.race.test.jsx','frontend/src/pages/ServiceAnalytics.jsx','frontend/src/pages/ServiceAnalytics.race.test.jsx',
 'frontend/src/utils/selectedReportPrint.js','frontend/src/utils/selectedReportPrint.race.test.jsx','frontend/src/index.css',
 'tools/android-runtime/FIREBASE-LAUNCH-ONLY.REVIEW.txt','tools/android-runtime/v11-launch-only.roboscript',
 native_dir+'EXACT-V11-STARTUP-DEX-AUDIT.json',native_dir+'EXACT-V11-EXPO-REGISTRATION-AUDIT.json',
 native_dir+'EXACT-V11-NATIVE-ELF-AUDIT.json','tools/record-local-print-and-runtime-checkpoint.py'])
for phase in ['r9','r11','r12']:
 entries.update(p.relative_to(B).as_posix() for p in (B/'docs/verification/admin-complete-visual-20261209'/phase).glob('*.json'))
for phase in ['r13','r14','r15','r16','r17','r18','r19','r20']:
 entries.update(p.relative_to(B).as_posix() for p in (B/'docs/verification/admin-complete-visual-20261209'/phase).glob('*')if p.is_file()and p.suffix in ['.json','.png','.pdf'])
 entries.update(p.relative_to(B).as_posix()for p in (B/'docs/verification/admin-complete-visual-20261209').glob(phase+'-BOUNDED-RESULT.json'))
entries.update(p.relative_to(B).as_posix()for p in E.glob('frontend-operational-redesign*/RESULT.json'))
entries.update(p.relative_to(B).as_posix()for p in E.glob('localhost-inspection-compile-r2/RESULT.json'))
for revision in ['r1','r2']:
 entries.update(p.relative_to(B).as_posix()for p in (B/('releases/consolidated-local-review-20261210-'+revision)).rglob('*')if p.is_file())
entries.update(p.relative_to(B).as_posix()for p in (E/'immutable-review-evidence').glob('*.json'))
entries.update(p.relative_to(B).as_posix()for p in (B/native_dir).glob('V10-V11-*COVERAGE*.json'))
entries.update(p.relative_to(B).as_posix() for p in E.glob('scheduled-email-composition*/RESULT.json'))
entries.update(p.relative_to(B).as_posix() for p in E.glob('*full-regression*/RESULT.json'))
entries.update(p.relative_to(B).as_posix() for p in (B/'tools/local-development').glob('*') if p.is_file())
entries.update(p.relative_to(B).as_posix() for p in (B/local_dir).glob('*.json'))
entries.update(['tools/build-consolidated-local-website.cjs','tools/compare-owner-apk-baselines.py',
 'backend/controllers/PasswordRecoveryController.php','backend/services/PasswordRecoveryService.php',
 'tools/read-apk-build-provenance.cjs','tools/record-older-apk-source-provenance.py','tools/compare-apk-startup-and-native.py','tools/compare-changed-native-sections.py',
 native_dir+'EAS-V10-V11-PROVENANCE.json',native_dir+'GIT-V10-PROVENANCE.json',native_dir+'V10-V11-COMPILED-STARTUP-NATIVE-COMPARISON.json',native_dir+'V10-V11-CHANGED-LIBRARY-SECTIONS.json',
 'mobile/src/features/module01aIntegration/client.ts','mobile/src/features/kycFoundation/client.ts','mobile/tests/localIdentityTransport.test.cjs','backend/integration/router.php',
 'docs/verification/local-baseline-20261209/mobile-identity-transport-r1/RESULT.json',
 'tools/prepare-v10-dex-comparison.py','tools/audit-v10-startup-dex.py',native_dir+'EXACT-V10-STARTUP-DEX-AUDIT.json',
 native_dir+'OWNER-V10-V11-COMPARISON.json','backend/config/LocalLanDevelopment.php',
 'backend/tests/LocalLanDevelopmentTest.php','backend/config/RegistrationHttpAdmission.php','backend/helpers/security.php',
 'mobile/App.tsx','mobile/app.config.js','mobile/src/UnifiedApplication.tsx','mobile/src/config/api.ts',
 'mobile/src/config/localExpoGo.ts','mobile/src/features/security/expoGoProtection.ts',
 'mobile/src/features/security/SensitiveScreen.tsx','mobile/tests/localExpoGo.test.cjs',
 'mobile/tests/releaseBuildConfig.test.cjs','frontend/src/App.jsx'])
entries.discard(paths[3])
manifest.write_text(''.join(hashlib.sha256((B/p).read_bytes()).hexdigest()+'  '+p+'\n'
                            for p in sorted(entries)), encoding='utf-8')
print(json.dumps({'status':'LOCAL_FIRST_STATUS_RECONCILED', 'modules':len(modules),
    'issues':len(tracker['issues']), 'production':'R11_PRESERVED', 'new_eas_builds':0}))
