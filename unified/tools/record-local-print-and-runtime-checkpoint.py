"""Record executed local checks, preserving the distinction from live acceptance."""
from pathlib import Path
import hashlib,json
B=Path(__file__).resolve().parents[1]
E=B/'docs/verification/local-baseline-20261209'
read=lambda p:json.loads((B/p).read_text(encoding='utf-8'))
queue=read('docs/verification/local-baseline-20261209/scheduled-email-composition-r2/RESULT.json')
assert queue['status']=='PASS' and all(hashlib.sha256((B/p).read_bytes()).hexdigest()==pin for p,pin in queue['source_pins'].items()),'COMPOSITION_SOURCE_CHANGED'
visual=read('docs/verification/admin-complete-visual-20261209/r12/RESULT.json')
assert len(visual['results'])==4 and visual['external_requests_blocked'] and not visual['production_session_used']
for row in visual['results']:
 p=row['print_acceptance']
 assert all(p[k] for k in ['scope_present','all_outside_subtrees_hidden','filters_hidden','selected_report_visible','chart_appendices_open']) and not p['page_horizontal_overflow']
 assert not row['render_errors'] and not row['writes'] and not row['unexpected_routes']
paths=['frontend/src/utils/selectedReportPrint.js','frontend/src/utils/selectedReportPrint.race.test.jsx',
 'frontend/src/pages/ServiceAnalytics.jsx','frontend/src/pages/ServiceAnalytics.race.test.jsx','frontend/src/index.css']
report={'status':'LOCAL_SELECTED_REPORT_PRINT_ACCEPTANCE','root_cause':'Whole-dashboard printing could include panels unrelated to the selected report.',
 'pure_and_mounted_tests':{'passed':12,'test_files':2,'evidence_origin':'Completed Vitest output earlier in this engineering session;3 scope helper and9 report component cases.'},
 'browser_print_media':{'views':4,'desktop_fictional_pdfs':2,'result':'docs/verification/admin-complete-visual-20261209/r12/RESULT.json',
 'screenshots_inspected':['dashboard-print-1440.png','reports-print-390.png'],'outside_content_and_filters_hidden':True,'report_visible':True,'appendices_expanded':True},
 'source_pins':{p:hashlib.sha256((B/p).read_bytes()).hexdigest()for p in paths},
 'live_report_acceptance':False,'production_changed':False,'resident_data_used':False}
out=E/'SELECTED-REPORT-PRINT.json'
assert not out.exists(),'PRESERVE_PRIOR_CHECKPOINT';out.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8')
remote={'status':'POSTPONED_AT_EXPLICIT_USER_REQUEST','account_connected':False,'eligible_project_owner_available':False,
 'no_cost_admission_verified':False,'actual_remaining_quota_verified':False,'billing_enabled':False,'project_created':False,
 'apk_uploaded':False,'remote_tests_started':0,'new_eas_builds':0,
 'reason':'Firebase quota page lists Spark tests;current console setup requires Blaze.No authorized owner currently available.User prohibits paid services and postpones this path.',
 'review':'tools/android-runtime/FIREBASE-LAUNCH-ONLY.REVIEW.txt','script_is_unexecuted_draft':True,
 'next_runtime_requirement':'Compatible original-APK startup crash trace;offline headers/classes/bundle checks are not runtime acceptance.'}
out=E/'REMOTE-ANDROID-DIAGNOSTIC.json'
assert not out.exists(),'PRESERVE_PRIOR_REMOTE_CHECKPOINT';out.write_text(json.dumps(remote,indent=2)+'\n',encoding='utf-8')
print(json.dumps({'status':'LOCAL_PRINT_AND_POSTPONED_REMOTE_CHECKPOINT_RECORDED','production':'R11_PRESERVED','new_builds':0}))
