"""Prepare a local-only review of the retained, locked identity interfaces."""
from pathlib import Path
p=Path(__file__).resolve().parent
s=(p/'visual-review-admin-workflows.cjs').read_text(encoding='utf-8')
s=s.replace("const attempt=process.argv[2]||'r1';if(!['r1','r2','r3'].includes(attempt))", "const attempt='identity-r1';if(attempt!=='identity-r1')")
s=s.replace("import Dashboard from", "import OcrAnalytics from'/src/admin/ocr/OcrAnalytics.jsx';import IdentityVerification from'/src/pages/IdentityVerification.jsx';import VerificationQueuePage from'/src/pages/VerificationQueuePage.jsx';import RegistrationIntakeReview from'/src/pages/RegistrationIntakeReview.jsx';\nimport Dashboard from")
s=s.replace("const parts={dashboard:","const parts={ocr:<OcrAnalytics/>,verification:<IdentityVerification/>,queue:<VerificationQueuePage/>,intake:<RegistrationIntakeReview/>,dashboard:")
s=s.replace("const paths={dashboard:","const paths={ocr:'/ocr',verification:'/identity-verification',queue:'/verification-queue',intake:'/registration-intake',dashboard:")
start=s.index('    const views=')
end=s.index('\n    for(const [view,width,height]',start)
s=s[:start]+"    const views=[['ocr',1440,1100],['ocr',390,844],['verification',1440,1100],['verification',390,844],['queue',1440,1100],['queue',390,844],['intake',1440,1100],['intake',390,844]];"+s[end:]
s=s.replace('!!document.querySelector(".oc-workflow")','!!document.querySelector("fieldset[disabled]")')
start=s.index('      const metrics=')
end=s.index('\n      const screenshot=',start)
s=s[:start]+'''      const metrics=await call('Runtime.evaluate',{returnByValue:true,expression:`JSON.stringify({locked:!!document.querySelector('fieldset[disabled]'),headings:[...document.querySelectorAll('h1,h2,h3')].map(e=>e.textContent),demo_navigation_visible:!![...document.querySelectorAll('nav a')].find(e=>e.textContent.includes('DEMO Linked Accounts')),controls_enabled:[...document.querySelectorAll('fieldset input,fieldset select,fieldset textarea,fieldset button')].filter(e=>!e.matches(':disabled')).length,identity_requests:(window.__visualRequests||[]).filter(r=>/ocr|face|registration|verification/.test(r.route)).length,writes:(window.__visualRequests||[]).filter(r=>r.method!=='get').length,body_overflow:document.documentElement.scrollWidth>innerWidth})`});
      const data=JSON.parse(metrics.result.value);fs.writeFileSync(path.join(out,view+'-'+width+'-metrics.json'),JSON.stringify({view,...data,exceptions},null,2)+'\\n',{flag:'wx'});check(data.locked&&data.writes===0&&data.identity_requests===0&&data.controls_enabled===0&&!data.demo_navigation_visible&&!data.body_overflow,'LOCKED_IDENTITY_VISUAL_SCOPE_FAILED');'''+s[end:]
target=p/'visual-review-operational-identity.cjs'
assert not target.exists()
target.write_text(s,encoding='utf-8',newline='\n')
print('PRIVATE_IDENTITY_VISUAL_REVIEW_PREPARED')
