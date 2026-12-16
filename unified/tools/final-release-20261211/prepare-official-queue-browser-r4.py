"""Prepare affected compiled-browser acceptance. No browser/network starts here."""
from pathlib import Path
import ast
B=Path(__file__).resolve().parents[2];T=B/'tools/final-release-20261211'
out=T/'check-official-compiled-ui-r4.cjs';wrapper=T/'run-official-compiled-browser-r4.py'
assert not out.exists()and not wrapper.exists()
s=(T/'check-official-compiled-ui-r3.cjs').read_text()
s=s.replace('final-official-ui-20261211-r3','final-official-ui-20261211-r4').replace('final-official-basic-20261211-r2','final-official-basic-20261211-r3')
s=s.replace('let browser,ws,id=0;',"let browser,ws,id=0,queueMode='empty';")
s=s.replace("else if(u.pathname.endsWith('/admin/registration-intake/queue'))data=[];","else if(u.pathname.endsWith('/admin/registration-intake/queue'))data=queueMode==='invalid'?{}:[];")
old="overflow:document.documentElement.scrollWidth>innerWidth,fixtureWarning:"
new="overflow:document.documentElement.scrollWidth>innerWidth,queueEmpty:document.body.textContent.includes('No registration submissions are available for this review queue.'),queueError:!!document.querySelector('[role=alert]'),fixtureWarning:"
assert old in s;s=s.replace(old,new)
s=s.replace("if(row?.heading&&(route==='/registration-intake'||row.locked))break;","if(row?.heading&&(route==='/registration-intake'?row.queueEmpty:row.locked))break;")
s=s.replace("need(!row.locked&&row.heading.toLowerCase().includes('registration'),'BASIC_MANUAL_INTAKE_PRESENTATION_REQUIRED');","need(!row.locked&&row.heading.toLowerCase().includes('registration')&&row.queueEmpty&&!row.queueError,'BASIC_MANUAL_INTAKE_EMPTY_STATE_REQUIRED');")
needle="    rows.push({width,route,heading_present:true,locked:row.locked,horizontal_overflow:row.overflow});"
addition='''
    if(route==='/registration-intake'){
     queueMode='invalid';await call('Page.navigate',{url:origin+route});let errorState;
     for(let n=0;n<100;n++){
      const v=await call('Runtime.evaluate',{returnByValue:true,expression:`(()=>({error:document.querySelector('[role=alert]')?.textContent.includes('Registration queue unavailable')===true,empty:document.body.textContent.includes('No registration submissions are available'),overflow:document.documentElement.scrollWidth>innerWidth}))()`});errorState=v.result.value;
      if(errorState?.error)break;await wait(100);
     }
     need(errorState?.error&&!errorState.empty&&!errorState.overflow,'MALFORMED_QUEUE_MUST_NOT_LOOK_EMPTY');
     const failed=await call('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});fs.writeFileSync(path.join(O,width+'-registration-intake-invalid.png'),Buffer.from(failed.data,'base64'));
     const requestsBefore=api.length;queueMode='empty';
     const clicked=await call('Runtime.evaluate',{returnByValue:true,expression:`(()=>{const b=[...document.querySelectorAll('button')].find(e=>e.textContent.trim()==='Refresh registration queue');if(!b||b.disabled)return false;b.click();return true})()`});
     need(clicked.result.value===true,'QUEUE_REFRESH_ACTION_AVAILABLE');let recovered=false;
     for(let n=0;n<100;n++){
      const v=await call('Runtime.evaluate',{returnByValue:true,expression:`document.body.textContent.includes('No registration submissions are available for this review queue.')&&!document.querySelector('[role=alert]')`});
      if(v.result.value){recovered=true;break}await wait(100);
     }
     need(recovered&&api.slice(requestsBefore).filter(p=>p==='/api/index.php/admin/registration-intake/queue').length===1,'EXPLICIT_QUEUE_REFRESH_READ_ONLY_RECOVERY');
     rows.push({width,route,malformed_queue_error_present:true,false_empty_state_absent:true,explicit_refresh_recovered:true,refresh_get_requests:1,horizontal_overflow:false});
    }
'''
assert needle in s;s=s.replace(needle,needle+addition)
s=s.replace('OFFICIAL_COMPILED_BROWSER_PASS_FICTIONAL_RESPONSES_ONLY','OFFICIAL_COMPILED_QUEUE_STATES_PASS_FICTIONAL_RESPONSES_ONLY')
s=s.replace('api_requests:api.length,real_network_requests:0','api_requests:api.length,queue_refresh_clicks:2,real_network_requests:0')
out.write_text(s,encoding='utf-8',newline='\n')
w=(T/'run-official-compiled-browser-r3.py').read_text().replace('RESOURCE-r3.json','RESOURCE-r4.json').replace('BROWSER-r3.log','BROWSER-r4.log').replace('check-official-compiled-ui-r3.cjs','check-official-compiled-ui-r4.cjs')
ast.parse(w);wrapper.write_text(w,encoding='utf-8',newline='\n')
print('COMPILED_ADMIN_QUEUE_EMPTY_ERROR_REFRESH_ACCEPTANCE_PREPARED')
