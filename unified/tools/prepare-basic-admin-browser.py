"""Read-only compiled browser check; normal local administrator OTP handoff."""
from pathlib import Path
B=Path(__file__).resolve().parents[1];T=B/'tools'
s=(T/'visual-local-registration-otp.cjs').read_text().replace("'r6','r7'","'r6','r7','r8'")
s=s.replace("const row={width,...r.result.value};", """const row={width,...r.result.value};
   let basicReady=false;
   for(let n=0;n<100;n++){
    const b=await call('Runtime.evaluate',{returnByValue:true,expression:`(()=>{const s=document.querySelector('[aria-label="Basic manual registration review"]');return !!s&&s.textContent.includes('Masterlist check:')&&!![...s.querySelectorAll('button')].find(e=>e.textContent==='Reject registration')})()`});
    if(b.result.value===true){basicReady=true;break;}await wait(100);
   }
   row.basic_manual_server_context_rendered=basicReady;need(basicReady,'BASIC_MANUAL_CONTEXT_RENDER_REQUIRED');
   const buttons=await call('Runtime.evaluate',{returnByValue:true,expression:`(()=>{const s=document.querySelector('[aria-label="Basic manual registration review"]');return [...s.querySelectorAll('button')].filter(e=>['Approve basic registration','Reject registration'].includes(e.textContent)).every(e=>e.disabled)})()`});
   row.no_unattested_default_decision=buttons.result.value===true;need(row.no_unattested_default_decision,'NO_UNATTESTED_DECISION_REQUIRED');""")
s=s.replace("if(run==='r7')","if(run==='r8')")
with(T/'visual-basic-admin-r8.cjs').open('x',encoding='utf-8')as f:f.write(s)
s=(T/'run-local-registration-otp-visual.py').read_text()
start=s.index('assert sys.argv[1:]in');end=s.index("O=D/('REGISTRATION-ADMIN-OTP-BROWSER-BOUND-",start)
s=s[:start]+"assert sys.argv[1:]==['--basic-manual-r8']\nrun='r8';"+s[end:]
s=s.replace("state=json.loads((D/'LOCAL-SERVICES.json').read_bytes());", "assert json.loads((D/'LOCAL-FICTIONAL-IDENTITY-R7-READINESS.json').read_bytes())['status']=='LOCAL_FICTIONAL_IDENTITY_UI_READY'\nstate=json.loads((D/'LOCAL-SERVICES.json').read_bytes());")
s=s.replace('visual-local-registration-otp.cjs','visual-basic-admin-r8.cjs')
with(T/'run-basic-admin-browser-r8.py').open('x',encoding='utf-8')as f:f.write(s)
print('BASIC_MANUAL_COMPILED_BROWSER_READ_PREPARED')
