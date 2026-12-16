"""Review exact rendered records; do not reinterpret fixture errors as acceptance."""
from pathlib import Path
import json
B=Path(__file__).resolve().parents[1];D=B/'docs/verification/admin-complete-visual-20261209';R=D/'r18'
rows=[json.loads(p.read_text(encoding='utf-8'))for p in sorted(R.glob('*.json'))if p.name!='REVIEWED-RESULT.json']
for r in rows:
 if r['width']==1440:print(json.dumps({k:r[k]for k in ['view','total_fixture_reads','summary_cards','analytics_error','locked','console_warnings','unstyled_controls']}))
assert len(rows)==38,'ALL_NINETEEN_VIEWS_REQUIRED'
assert all(r['render_errors']==[]and not r['horizontal_page_overflow']and not r['analytics_error']and r['unexpected_routes']==[]and r['identity_requests']==0 and r['writes']==0 and not r['demo_navigation_visible']for r in rows),'VISUAL_FAILURES_PRESERVED'
assert all(r['locked']if r['view']in ['ocr','verification','queue','intake']else r['total_fixture_reads']>0 for r in rows),'FIXTURE_READ_CONTRACT_REQUIRED'
assert all(r['summary_cards']==8 and r['request_count']==1 and r['summary_before_filters']and all(c['width']>10 and c['height']>10 for c in r['charts'])for r in rows if r['view']in ['dashboard','reports']),'POPULATED_REPORT_REQUIRED'
report={'status':'ACTUAL_COMPONENT_VISUAL_CHECKS_PASS_WITH_HARNESS_ASSERTION_CORRECTION','results':rows,
 'classification':'Original completion assertion wrongly required zero total fixture reads for locked identity views;shared layout GETs are allowed. Zero identity-specific requests,writes and enabled processing remain required. Original STOP receipt preserved.',
 'prior_r17_is_not_accepted':'Alternate origin triggered real API admission cancellation;no populated fixture acceptance inferred.',
 'production_requests_blocked':True,'production_changed':False,'native_android_runtime_tested':False,'fictional_fixture_only':True}
O=R/'REVIEWED-RESULT.json';assert not O.exists(),'PRESERVE_VISUAL_REVIEW';O.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8')
print(json.dumps({'status':report['status'],'screenshots':len(rows),'production_changed':False}))
