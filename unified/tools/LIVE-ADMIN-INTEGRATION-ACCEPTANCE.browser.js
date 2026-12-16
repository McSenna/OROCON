// Official dashboard: GET only, fixed booleans, no statistics or resident rows printed.
(async () => {
  'use strict';
  if(location.origin!=='https://oroconnect.tech'||location.pathname!=='/dashboard')throw Error('OPEN_OFFICIAL_DASHBOARD_REQUIRED');
  if(![...document.scripts].some(s=>s.src===location.origin+'/assets/index-CRC0nrzx.js'))throw Error('REFRESH_CURRENT_FRONTEND_REQUIRED');
  async function get(route){
    const response=await fetch('/api/index.php/'+route,{method:'GET',credentials:'same-origin',cache:'no-store',redirect:'error',headers:{Accept:'application/json'},signal:AbortSignal.timeout(20000)});
    const raw=await response.text();if(raw.length>1048576)throw Error('RESPONSE_LIMIT');
    return{status:response.status,body:JSON.parse(raw)};
  }
  const auth=await get('me');if(auth.status!==200||auth.body?.data?.user?.role!=='admin')throw Error('PRIVATE_ADMINISTRATOR_LOGIN_REQUIRED');
function validAdministrativeReport(d) {
  const object = v => v && typeof v === 'object' && !Array.isArray(v)
  const count = v => Number.isSafeInteger(v) && v >= 0
  // PHP JSON encodes an empty associative query result as []; this is a known
  // empty group, not a missing result. Nonempty arrays and missing values fail.
  const counts = v => (object(v) || (Array.isArray(v) && v.length === 0)) && Object.values(v).every(count)
  if (!object(d) || d.contract !== 'administrative-analytics.v1' || d.timezone !== 'Asia/Manila') return false
  if (!/^\d{4}-\d{2}-\d{2}$/.test(d.from) || !/^\d{4}-\d{2}-\d{2}$/.test(d.through) || !Number.isFinite(Date.parse(d.from)) || !Number.isFinite(Date.parse(d.through)) || (Date.parse(d.through) - Date.parse(d.from)) / 86400000 > 366 || d.through < d.from) return false
  if (!object(d.residents) || !['total_records', 'registered_residents', 'verified_active', 'new_resident_records'].every(k => count(d.residents[k]))) return false
  if (![d.accounts_created, d.intake_states, d.purok_distribution, d.payment_states].every(counts) || !object(d.registration_backlog) || !['pending_accounts', 'correction_requested', 'admin_review'].every(k => count(d.registration_backlog[k]))) return false
  if (!object(d.documents) || ![d.documents.total, d.documents.automatically_approved, d.documents.preparation].every(count) || !counts(d.documents.status) || !counts(d.documents.types)) return false
  if (!object(d.expected_fees) || !count(d.expected_fees.expected_centavos) || !count(d.expected_fees.unpaid_due_centavos) || !count(d.expected_fees.unknown_fee_requests)) return false
  if (!object(d.physical_payments) || !['collected_centavos', 'refunded_centavos', 'voided_centavos', 'digital_receipts'].every(k => count(d.physical_payments[k])) || !Number.isSafeInteger(d.physical_payments.net_centavos)) return false
  if (!object(d.services) || !counts(d.services.appointments) || !counts(d.services.complaints) || !count(d.upcoming_appointments)) return false
  if (!object(d.trends) || !['registrations', 'documents', 'appointments', 'complaints', 'physical_collections'].every(k => Array.isArray(d.trends[k]) && d.trends[k].every(r => /^\d{4}-\d{2}-\d{2}$/.test(r.day) && count(r.total ?? r.amount_centavos)))) return false
  return object(d.definitions) && Object.values(d.definitions).every(v => typeof v === 'string') && typeof d.generated_at_utc === 'string'
}

  const parts=new Intl.DateTimeFormat('en-CA',{timeZone:'Asia/Manila',year:'numeric',month:'2-digit',day:'2-digit'}).formatToParts(new Date());
  const part=k=>parts.find(p=>p.type===k).value,day=`${part('year')}-${part('month')}-${part('day')}`;
  const query=new URLSearchParams({from:day.slice(0,7)+'-01',through:day,document_type:'',request_status:'',resident_status:'',purok:'',payment_status:''});
  const analytics=await get('admin/services/analytics?'+query);
  const demo=await get('admin/demo-batches?view=accounts&q=&page=1');
  for(let n=0;n<20&&document.body.textContent.includes('Loading database snapshot');n++)await new Promise(r=>setTimeout(r,250));
  const form=document.querySelector('.oc-report-filters');
  const controls=form?[...form.querySelectorAll('input,select')]:[];
  const button=form?[...form.querySelectorAll('button')].find(b=>b.textContent==='Load database aggregates'):null;
  const text=document.body.textContent;
  const report={status:'OFFICIAL_ADMIN_INTEGRATION_ACCEPTANCE',current_frontend:true,
    analytics_http_status:analytics.status,consistent_snapshot:analytics.body?.data?.snapshot_consistent===true,
    reviewed_frontend_contract_valid:validAdministrativeReport(analytics.body?.data?.details),
    dashboard_statistics_rendered:text.includes('Total resident records (current)'),
    analytics_error_visible:text.includes('Analytics unavailable. No zero counts inferred.'),
    styled_filter_card:!!form&&parseFloat(getComputedStyle(form).borderTopWidth)>0,
    styled_inputs:controls.length>=7&&controls.every(e=>parseFloat(getComputedStyle(e).borderTopWidth)>0&&parseFloat(getComputedStyle(e).borderRadius)>0),
    styled_load_button:!!button&&button.classList.contains('oc-btn-primary')&&getComputedStyle(button).backgroundColor!=='rgba(0, 0, 0, 0)',
    demo_http_status:demo.status,demo_optional_data_uninstalled:demo.body?.data?.configuration_available===false&&demo.body?.data?.code==='DEMO_DATA_NOT_INSTALLED',
    horizontal_page_overflow:document.documentElement.scrollWidth>innerWidth,
    authentication_after:(await get('me')).status,write_requests:0,model_requests:0,statistics_printed:false,resident_rows_printed:false,credentials_printed:false};
  console.log('OROCONNECT_ADMIN_INTEGRATION_BEGIN\n'+JSON.stringify(report)+'\nOROCONNECT_ADMIN_INTEGRATION_END');
  return 'Copy only the sanitized JSON; separately confirm the dashboard looks correct.';
})().catch(e=>console.error('ADMIN_INTEGRATION_ACCEPTANCE_STOP '+(/^[A-Z_]+$/.test(e.message)?e.message:'UNCONFIRMED_NO_RESPONSE_CONTENT_PRINTED')));
