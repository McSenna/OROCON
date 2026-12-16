// Official signed-in administrator only. GET/DOM checks; no identity evidence or writes.
(async () => {
  'use strict';
  if (location.origin !== 'https://oroconnect.tech') throw Error('OFFICIAL_ORIGIN_REQUIRED');
  if (![...document.scripts].some(s => s.src === location.origin + '/assets/index-Vh_HyP2s.js'))
    throw Error('REFRESH_CURRENT_FRONTEND_REQUIRED');
  async function get(route) {
    const r = await fetch('/api/index.php/' + route, { method:'GET', credentials:'same-origin',
      cache:'no-store', redirect:'error', signal:AbortSignal.timeout(20000), headers:{Accept:'application/json'} });
    const raw=await r.text(); if(raw.length>1048576)throw Error('RESPONSE_BOUND');
    return {status:r.status,body:JSON.parse(raw)};
  }
  const auth=await get('me');
  if(auth.status!==200||auth.body?.data?.user?.role!=='admin')throw Error('PRIVATE_ADMINISTRATOR_LOGIN_REQUIRED');
  const original=location.pathname+location.search;
  const report={status:'OFFICIAL_OPERATIONAL_UI_ACCEPTANCE',current_frontend:true,identity_pages:[],
    credentials_printed:false,resident_rows_printed:false,identity_records_requested:false,
    write_requests:0,model_requests:0};
  const started=performance.now();
  async function visit(route) {
    history.pushState(null,'',route);dispatchEvent(new PopStateEvent('popstate'));
    for(let n=0;n<50;n++){
      await new Promise(r=>setTimeout(r,100));
      if(document.querySelector('fieldset[aria-label="Identity workflow locked pending authorization"]'))return;
    }
    throw Error('LOCKED_INTERFACE_NOT_RENDERED');
  }
  try {
    for(const [path,heading]of [['/ocr','Recent OCR Scans'],['/identity-verification','Verification Trend'],
      ['/verification-queue','Verification Queue'],['/registration-intake','Registration submissions']]){
      await visit(path);
      const group=document.querySelector('fieldset[aria-label="Identity workflow locked pending authorization"]');
      report.identity_pages.push({path,existing_interface_present:group.textContent.includes(heading),
        policy_lock_present:group.disabled===true,
        enabled_form_controls:[...group.querySelectorAll('input,select,textarea,button')].filter(e=>!e.matches(':disabled')).length,
        horizontal_page_overflow:document.documentElement.scrollWidth>innerWidth});
    }
    report.demo_navigation_absent=![...document.querySelectorAll('nav a,aside a')].some(e=>e.textContent.includes('DEMO Linked Accounts'));
    report.identity_records_requested=performance.getEntriesByType('resource').some(e=>e.startTime>=started&&
      /\/api\/index\.php\/(?:ocr\/|face\/|admin\/registration-intake\/|admin\/verification)/.test(e.name));
    const pieces=new Intl.DateTimeFormat('en-CA',{timeZone:'Asia/Manila',year:'numeric',month:'2-digit',day:'2-digit'}).formatToParts(new Date());
    const part=k=>pieces.find(p=>p.type===k).value,day=`${part('year')}-${part('month')}-${part('day')}`;
    const settings=await get('appointment/settings?date='+day),s=settings.body?.data?.settings;
    report.appointment_configuration={http_status:settings.status,policy_configured:s?.policy_configured===true,
      bookings_unavailable:s?.is_unavailable===true,closure_note_present:typeof s?.unavailable_note==='string'&&s.unavailable_note.length>0,
      policy_scope:['date','weekly'].includes(s?.policy_scope)?s.policy_scope:null,
      explicit_schedule_needs_authorized_confirmation:s?.policy_configured!==true};
    report.authentication_after=(await get('me')).status;
  } finally {history.pushState(null,'',original);dispatchEvent(new PopStateEvent('popstate'));}
  console.log('OROCONNECT_OPERATIONAL_UI_BEGIN\n'+JSON.stringify(report)+'\nOROCONNECT_OPERATIONAL_UI_END');
  return 'Copy only sanitized JSON; confirm the four interfaces look correct. No identity processing was enabled.';
})().catch(e=>console.error('OPERATIONAL_UI_ACCEPTANCE_STOP '+(/^[A-Z_]+$/.test(e.message)?e.message:'UNCONFIRMED_NO_RESPONSE_CONTENT_PRINTED')));
