"""Prepare a separately preserved, real compiled-browser check of exact-ID links."""
from pathlib import Path
import ast
B=Path(__file__).resolve().parents[1]
def create(name,s):
 with(B/name).open('x',encoding='utf-8')as f:f.write(s)
s=(B/'tools/run-resident-history-http.py').read_text(encoding='utf-8')
s=s.replace('resident-service-history-20261211','resident-service-history-links-20261211').replace('resident-service-history-browser-r1','resident-service-history-links-browser-r1')
s=s.replace("assert not(O/'HTTP-RESULT.json').exists();", "O.mkdir(exist_ok=False);assert not(O/'HTTP-RESULT.json').exists();")
create('tools/run-resident-links-http.py',s)
s=(B/'tools/visual-resident-service-history.cjs').read_text(encoding='utf-8').replace('resident-service-history-20261211/compiled-browser-r1','resident-service-history-links-20261211/compiled-browser-r1')
start=s.index('  const results=[];');end=s.index('  need(errors.length===0',start)
s=s[:start]+r'''  async function openFixture(fixture){
   await call('Page.navigate',{url:'http://127.0.0.1:33940/residents'});
   await until(`!!document.querySelector('input[aria-label="Search residents"]')`,'RESIDENT_LIST_REQUIRED');
   await evaluate(`(()=>{const e=document.querySelector('input[aria-label="Search residents"]');Object.getOwnPropertyDescriptor(HTMLInputElement.prototype,'value').set.call(e,${JSON.stringify(fixture.display_name)});e.dispatchEvent(new Event('input',{bubbles:true}))})()`);
   await until(`(()=>{const b=[...document.querySelectorAll('button')].find(e=>e.getAttribute('aria-label')===${JSON.stringify('View resident '+fixture.display_name)});if(!b)return false;b.click();return true})()`,'FIXED_FICTIONAL_RESIDENT_REQUIRED');
   await until(`!!${scope}`,'RESIDENT_HISTORY_SECTION_REQUIRED');await click('Load service history',scope);
   await until(`!!${scope}?.querySelector('tbody tr')`,'ACTUAL_HISTORY_ROWS_REQUIRED');
  }
  const results=[];
  for(const fixture of auth.fixtures){
   for(const kind of ['appointments','complaints','documents']){
    const tx=fixture.transactions.find(t=>t.service===kind);if(!tx)continue;
    await call('Emulation.setDeviceMetricsOverride',{width:1440,height:1100,deviceScaleFactor:1,mobile:false});
    await openFixture(fixture);
    await click('View '+tx.reference,scope);
    const path={appointments:'/appointments',complaints:'/complaints',documents:'/documents'}[kind]+'?transaction='+tx.transaction_id;
    const valid=await evaluate(`(()=>{const a=[...document.querySelectorAll('[role="dialog"] a')].find(a=>a.getAttribute('href')===${JSON.stringify(path)});if(!a)return false;a.click();return true})()`);
    need(valid,'EXACT_SAVED_TRANSACTION_LINK_REQUIRED');
    const detail=kind==='documents'
     ?`[...document.querySelectorAll('h3')].some(h=>h.textContent==='Request Details'&&h.parentElement.textContent.includes(${JSON.stringify('Request #'+tx.transaction_id)}))`
     :kind==='appointments'
      ?`[...document.querySelectorAll('[role="dialog"]')].some(d=>d.textContent.includes('Appointment details')&&d.textContent.includes(${JSON.stringify('Appointment #'+tx.transaction_id)}))`
      :`[...document.querySelectorAll('[role="dialog"]')].some(d=>d.textContent.includes(${JSON.stringify('Complaint '+tx.reference)}))`;
    await until(detail,'EXACT_FULL_SERVICE_DETAILS_REQUIRED');
    need(await evaluate(`location.pathname+location.search===${JSON.stringify(path)}`),'LINK_ROUTE_MATCH_REQUIRED');
    for(const width of [1440,390]){
     await call('Emulation.setDeviceMetricsOverride',{width,height:1100,deviceScaleFactor:1,mobile:width<600});await wait(150);
     need(await evaluate('document.documentElement.scrollWidth<=innerWidth'),'FULL_DETAILS_PAGE_FITS_REQUIRED');
     const shot=await call('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});
     fs.writeFileSync(pathModuleJoin(O,`fixture-${fixture.resident_id}-${kind}-${width}.png`),Buffer.from(shot.data,'base64'));
    }
    results.push({resident_id:fixture.resident_id,service:kind,transaction_id:tx.transaction_id,exact_link_clicked:true,full_saved_record_opened:true,responsive_widths:[1440,390]});
   }
  }
''' +s[end:]
# Avoid shadowing the Node path module with the fixed route variable.
s=s.replace("const path={appointments:","const route={appointments:").replace('JSON.stringify(path)','JSON.stringify(route)')
s=s.replace('pathModuleJoin(O,','path.join(O,')
s=s.replace("status:'ACTUAL_COMPILED_RESIDENT_USAGE_MARIADB_PASS'","status:'ACTUAL_COMPILED_RESIDENT_EXACT_LINKS_MARIADB_PASS'")
create('tools/visual-resident-service-links.cjs',s)
s=(B/'tools/run-resident-history-browser.py').read_text(encoding='utf-8')
s=s.replace('resident-service-history-20261211','resident-service-history-links-20261211').replace('resident-service-history-browser-r1','resident-service-history-links-browser-r1').replace('visual-resident-service-history.cjs','visual-resident-service-links.cjs')
create('tools/run-resident-links-browser.py',s)
print('PREPARED_LOCAL_REAL_BROWSER_READONLY_LINK_ACCEPTANCE_NO_PROVIDER_CALLS')
