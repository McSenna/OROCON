// Official administrator browser. Navigate existing pages; no clicks or writes.
// Application pages may perform their normal authorized GETs. Print booleans only.
(async () => {
  'use strict';
  if (location.origin !== 'https://oroconnect.tech') throw Error('OFFICIAL_ORIGIN_REQUIRED');
  if (![...document.scripts].some(s => s.src === location.origin + '/assets/index-BRtfW_nn.js'))
    throw Error('REFRESH_R10_FRONTEND_REQUIRED');
  const auth = await fetch('/api/index.php/me', { credentials:'same-origin', cache:'no-store',
    redirect:'error', signal:AbortSignal.timeout(15000), headers:{Accept:'application/json'} });
  const raw = await auth.text();
  if (raw.length > 1048576) throw Error('RESPONSE_BOUND');
  if (auth.status !== 200 || JSON.parse(raw)?.data?.user?.role !== 'admin')
    throw Error('PRIVATE_ADMINISTRATOR_LOGIN_REQUIRED');
  const original = location.pathname + location.search;
  const started = performance.now();
  const report = { status:'OFFICIAL_ADMIN_COMPLETE_UI_ACCEPTANCE', current_frontend:true,
    pages:[], clicks_performed:0, write_requests_by_script:0, model_requests:0,
    credentials_printed:false, resident_values_printed:false };
  const delay = ms => new Promise(resolve => setTimeout(resolve, ms));
  const button = label => [...document.querySelectorAll('button')].find(e => e.textContent.trim() === label);
  const styled = element => !!element && (element.classList.contains('oc-btn-primary') || element.classList.contains('oc-btn-secondary'))
    && parseFloat(getComputedStyle(element).borderRadius) > 0;
  try {
    for (const [path, heading] of [
      ['/documents','Document Request Queue'], ['/residents','Barangay Resident Masterlist'],
      ['/appointment-settings','Appointment Settings'], ['/barangay-officials','Appointment Officials'],
      ['/verification-queue','Verification Queue'], ['/registration-intake','Registration intake review'],
    ]) {
      history.pushState(null,'',path); dispatchEvent(new PopStateEvent('popstate'));
      let ready = false;
      for (let n=0;n<100;n++) {
        await delay(100);
        if ([...document.querySelectorAll('h1')].some(e => e.textContent.trim() === heading)) { ready=true; break; }
      }
      await delay(500);
      const row = { path, heading_present:ready, horizontal_page_overflow:document.documentElement.scrollWidth>innerWidth };
      if (path === '/documents') row.fee_management_button_styled = styled(button('Manage document prices'));
      if (path === '/residents') row.transaction_refresh_styled_if_visible = !button('Refresh transactions') || styled(button('Refresh transactions'));
      if (path === '/appointment-settings') {
        for(let n=0;n<50 && document.body.textContent.includes('Loading');n++) await delay(100);
        row.recovered_schedule_notice_present = document.body.textContent.includes('The server recovered the previous schedule.');
        row.incorrect_closed_fallback_notice_absent = !document.body.textContent.includes('Displayed fallback values do not enable booking.');
      }
      if (path === '/barangay-officials') {
        row.primary_button_styled = styled(button('Add official'));
        row.checkbox_labels_aligned = [...document.querySelectorAll('input[type="checkbox"]')]
          .every(e => getComputedStyle(e.closest('label')).display.includes('flex'));
      }
      if (path === '/verification-queue' || path === '/registration-intake') {
        const lock = document.querySelector('fieldset[aria-label="Identity workflow locked pending authorization"]');
        row.policy_lock_present = lock?.disabled === true;
        row.enabled_processing_controls = lock ? [...lock.querySelectorAll('input,select,textarea,button')].filter(e=>!e.matches(':disabled')).length : null;
        if (path === '/verification-queue') row.unknown_pending_count_label_present = !!lock && lock.textContent.includes('Unavailable pending authorization');
      }
      report.pages.push(row);
    }
    report.demo_navigation_absent = ![...document.querySelectorAll('nav a,aside a')].some(e=>e.textContent.includes('DEMO Linked Accounts'));
    report.identity_records_requested = performance.getEntriesByType('resource').some(e => e.startTime>=started &&
      /\/api\/index\.php\/(?:ocr\/|face\/|admin\/registration-intake\/|admin\/verification)/.test(e.name));
  } finally { history.pushState(null,'',original); dispatchEvent(new PopStateEvent('popstate')); }
  console.log('OROCONNECT_ADMIN_COMPLETE_UI_BEGIN\n'+JSON.stringify(report)+'\nOROCONNECT_ADMIN_COMPLETE_UI_END');
  return 'Copy only sanitized JSON and separately report visual issues. No buttons or forms were submitted.';
})().catch(e=>console.error('ADMIN_COMPLETE_UI_STOP '+(/^[A-Z0-9_]+$/.test(e.message)?e.message:'UNCONFIRMED_NO_RESPONSE_CONTENT_PRINTED')));
