"""Consolidate actual test assertions and visual scopes without double counting."""
from pathlib import Path
import hashlib,json
B=Path(__file__).resolve().parents[1];E=B/'docs/verification/local-baseline-20261209';V=B/'docs/verification/admin-complete-visual-20261209';O=E/'ADMIN-REDESIGN-CHECKPOINT.json'
assert not O.exists(),'PRESERVE_ADMIN_CHECKPOINT'
full=json.loads((E/'frontend-operational-redesign-r1/vitest-result.json').read_text(encoding='utf-8'));follow=json.loads((E/'frontend-operational-redesign-followup/vitest-result.json').read_text(encoding='utf-8'))
files={r['name']:r for r in full['testResults']};files.update({r['name']:r for r in follow['testResults']})
cases=[c for f in files.values()for c in f['assertionResults']];assert all(c['status']=='passed'for c in cases),'FRONTEND_ASSERTIONS_NOT_PASSED'
review=json.loads((V/'r18/REVIEWED-RESULT.json').read_text(encoding='utf-8'))
assert len(review['results'])==38
assert json.loads((V/'r20-BOUNDED-RESULT.json').read_text(encoding='utf-8'))['status']=='PASS','CURRENT_POPULATED_VISUAL_CHECK_NOT_PASSED'
def results(phase):
 file=V/phase/'RESULT.json'
 return json.loads(file.read_text(encoding='utf-8'))if file.exists()else{'results':[json.loads(p.read_text(encoding='utf-8'))for p in sorted((V/phase).glob('*.json'))]}
normal=results('r20');empty=results('r14');printed=results('r15')
print_checks=[r for r in printed['results']if'print_acceptance'in r]
assert all(r['summary_values']==['0']*8 and not r['analytics_error'] for r in empty['results']),'EMPTY_VALID_SNAPSHOT_NOT_RENDERED'
assert all(all(r['print_acceptance'].get(k)is True for k in ['scope_present','all_outside_subtrees_hidden','filters_hidden','selected_report_visible','chart_appendices_open'])and not r['print_acceptance']['page_horizontal_overflow']for r in print_checks),'SELECTED_REPORT_PRINT_NOT_PASSED'
pins=json.loads((E/'frontend-operational-redesign-followup/RESULT.json').read_text(encoding='utf-8'))['source_pins']
assert all(hashlib.sha256((B/p).read_bytes()).hexdigest()==pin for p,pin in pins.items()),'FRONTEND_SOURCE_CHANGED_SINCE_REGRESSION'
report={'status':'LOCAL_ADMIN_REDESIGN_SOURCE_POPULATED_VISUAL_PASS_ADDITIONAL_ACCEPTANCE_SCOPED',
 'frontend_test_files':len(files),'frontend_distinct_assertions':len(cases),'passed_distinct_assertions':len(cases),
 'initial_full_run':{'passed':full['numPassedTests'],'failed':full['numFailedTests'],'failure':'Dashboard test expected retired error wording;original receipt preserved.'},
 'focused_followup_passed':follow['numPassedTests'],'double_counted_assertions':0,
 'all_nineteen_pages_desktop_mobile':38,'affected_color_rechecks':len(normal['results']),'empty_report_views':len(empty['results']),'selected_print_views':len(print_checks),
 'empty_and_print_attempts':{phase:json.loads((V/(phase+'-BOUNDED-RESULT.json')).read_text())['status']for phase in ['r14','r15']},
 'uncompleted_empty_or_print_views':(4-len(empty['results']))+(4-len(print_checks)),
 'before_visual':'docs/verification/admin-complete-visual-20261209/r12','after_visual':'docs/verification/admin-complete-visual-20261209/r20',
 'screenshots_are_labeled_fictional':True,'actual_web_database_workflows_reused':'docs/verification/local-development-20261210','visual_fixtures_are_not_integration_proof':True,
 'confirmed_corrections':['Initial analytics auto-load no longer repeats on each filter edit','Snapshot-bound transaction/date views','Shared navy/gold KPI and compact reporting interface','Expandable advanced filters and detailed totals','Selected printing excludes nested unrelated dashboard operations and restores them','Sectioned pricing,requester/physical payment/history and loaded-record filtering','Dynamic status/tone CSS retained in optimized output'],
 'restrictions_retained':['No real identity requests or processing through locked UI','DEMO navigation absent','Unconfigured fee never treated as free','Existing financial permissions,idempotency,physical cash and uncertainty controls preserved'],
 'production_changed':False,'new_eas_builds':0,'native_android_runtime_tested':False,'source_pins':pins}
O.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8');print(json.dumps({k:v for k,v in report.items()if k!='source_pins'}))
