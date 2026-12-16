"""One guarded fictional approval through the actual compiled page,not a direct test POST."""
from pathlib import Path
B=Path(__file__).resolve().parents[1];T=B/'tools'
s=(T/'visual-basic-admin-r8.cjs').read_text().replace("'r7','r8'","'r7','r8','r9'").replace('requests=[],blocked=[];','requests=[],blocked=[];let decisionPosts=0;')
start=s.index('   const q=m.params,u=new URL(q.request.url),allowed=');end=s.index('\n  }};',start)
s=s[:start]+"""   const q=m.params,u=new URL(q.request.url);let allowed=false;
   if(u.protocol==='http:'&&u.hostname==='127.0.0.1'&&['33939','33940'].includes(u.port)){
    const ownEvidence=u.pathname==='/api/index.php/admin/registration-intake/basic-evidence'&&u.searchParams.get('intake_id')===auth.intake&&/^[a-f0-9]{32}$/.test(u.searchParams.get('evidence_id')||'');
    allowed=['GET','OPTIONS'].includes(q.request.method)&&(!/(?:evidence|image|download)/i.test(u.pathname)||ownEvidence);
    if(q.request.method==='POST'&&u.port==='33939'&&u.pathname==='/api/index.php/admin/registration-intake/basic-decision'&&decisionPosts===0){
     try{const v=JSON.parse(q.request.postData);allowed=v.intake_id===auth.intake&&v.revision===1&&v.decision==='approve'&&v.reason==='FICTIONAL BROWSER: reviewed synthetic document and verified fixture residency.'&&v.identity_document_reviewed===true&&v.residency_verified===true&&v.masterlist_match_confirmed===true;}catch{}
     if(allowed)decisionPosts++;
    }
   }
   if(allowed){requests.push({method:q.request.method,path:u.pathname});void call('Fetch.continueRequest',{requestId:q.requestId}).catch(()=>{});}else{blocked.push({method:q.request.method,local:u.hostname==='127.0.0.1'});void call('Fetch.failRequest',{requestId:q.requestId,errorReason:'BlockedByClient'}).catch(()=>{});}
"""+s[end:]
s=s.replace("if(run==='r8')","if(run==='r9')")
marker="  need(errors.length===0,'NO_RENDER_EXCEPTION_REQUIRED');"
actions="""  await call('Runtime.evaluate',{expression:`(()=>{const s=document.querySelector('[aria-label="Basic manual registration review"]');[...s.querySelectorAll('button')].find(e=>e.textContent==='View authorized front evidence').click()})()`});
  let imageReady=false;
  for(let n=0;n<80;n++){const r=await call('Runtime.evaluate',{returnByValue:true,expression:`(()=>{const e=document.querySelector('[aria-label="Basic manual registration review"] img');return !!e&&e.complete&&e.naturalWidth>0})()`});if(r.result.value===true){imageReady=true;break;}await wait(100);}
  need(imageReady,'ACTUAL_AUTHORIZED_FIXTURE_EVIDENCE_RENDER_REQUIRED');
  await call('Runtime.evaluate',{expression:`(()=>{const s=document.querySelector('[aria-label="Basic manual registration review"]');for(const e of s.querySelectorAll('input[type="checkbox"]'))e.click();const t=s.querySelector('textarea');Object.getOwnPropertyDescriptor(HTMLTextAreaElement.prototype,'value').set.call(t,'FICTIONAL BROWSER: reviewed synthetic document and verified fixture residency.');t.dispatchEvent(new Event('input',{bubbles:true}));})()`});
  await wait(200);
  const action=await call('Runtime.evaluate',{returnByValue:true,expression:`(()=>{const s=document.querySelector('[aria-label="Basic manual registration review"]');const b=[...s.querySelectorAll('button')].find(e=>e.textContent==='Approve basic registration');if(!b||b.disabled)return false;b.click();return true})()`});need(action.result.value===true,'EXPLICIT_STAFF_APPROVAL_ACTION_REQUIRED');
  let committed=false;
  for(let n=0;n<100;n++){const r=await call('Runtime.evaluate',{returnByValue:true,expression:`document.querySelector('main')?.textContent.includes('Manual approval recorded. The resident must sign in again.')`});if(r.result.value===true){committed=true;break;}await wait(100);}
  need(committed&&decisionPosts===1,'ONE_ACTUAL_COMPILED_STAFF_COMMIT_REQUIRED');
  await call('Runtime.evaluate',{expression:`document.querySelector('[aria-label="Basic manual registration review"]').scrollIntoView()`});
  const shot=await call('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});fs.writeFileSync(path.join(O,'manual-approval-committed.png'),Buffer.from(shot.data,'base64'));
"""
assert marker in s;s=s.replace(marker,actions+marker)
s=s.replace("need(!blocked.some(v=>v.local&& !['GET','OPTIONS'].includes(v.method)),'NO_BROWSER_WRITE_ATTEMPT_REQUIRED');","need(!blocked.some(v=>v.local&& !['GET','OPTIONS'].includes(v.method)),'NO_UNAUTHORIZED_BROWSER_WRITE_REQUIRED');")
s=s.replace('ACTUAL_LOCAL_REGISTRATION_ADMIN_OTP_BROWSER_PASS','ACTUAL_LOCAL_BASIC_REGISTRATION_BROWSER_APPROVAL_PASS').replace('browser_writes:0','browser_writes:decisionPosts,actual_fixture_evidence_rendered:imageReady,actual_staff_approval_commit:committed').replace('identity_images_requested:false','identity_images_requested:true,identity_images_fictional_only:true')
with(T/'visual-basic-admin-decision-r9.cjs').open('x',encoding='utf-8')as f:f.write(s)
s=(T/'run-basic-admin-browser-r8.py').read_text().replace('--basic-manual-r8','--basic-manual-decision-r9').replace("run='r8'","run='r9'").replace('visual-basic-admin-r8.cjs','visual-basic-admin-decision-r9.cjs').replace('root/\'registration-client-http-r4/FICTIONAL-ACCOUNT.PRIVATE.json\'',"root/'basic-browser-pending-r1/approve-ACCOUNT.PRIVATE.json'")
needle="result={'status':'PASS'if code==0 else'STOP_PRESERVE'"
extra="""fresh_login=False
if code==0:
 resident=Client();resident.bootstrap();status,response=resident.request('login',{'email':account['email'],'password':account['password']});assert status==200 and response.get('data',{}).get('user',{}).get('verification_status')=='verified','ACTUAL_BROWSER_APPROVAL_FRESH_LOGIN_REQUIRED'
 status,response=resident.request('me');assert status==200 and response.get('data',{}).get('user',{}).get('role')=='resident';fresh_login=True
"""
assert needle in s;s=s.replace(needle,extra+needle).replace("'browser_form_writes':0","'browser_form_writes':1 if code==0 else None,'fresh_normal_resident_login_after_browser_approval':fresh_login")
with(T/'run-basic-admin-browser-decision-r9.py').open('x',encoding='utf-8')as f:f.write(s)
print('ONE_FICTIONAL_ACTUAL_COMPILED_APPROVAL_BROWSER_PREPARED_NO_PRODUCTION')
