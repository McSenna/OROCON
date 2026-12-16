// One GET matching the dashboard filters. Prints fixed schema checks, never rows or values.
(async () => {
  'use strict';
  if (location.origin !== 'https://oroconnect.tech') throw Error('OFFICIAL_ORIGIN_REQUIRED');
  const parts = new Intl.DateTimeFormat('en-CA', { timeZone:'Asia/Manila', year:'numeric', month:'2-digit', day:'2-digit' }).formatToParts(new Date());
  const part = key => parts.find(p => p.type === key).value;
  const today = `${part('year')}-${part('month')}-${part('day')}`;
  const query = new URLSearchParams({ from:today.slice(0,7)+'-01', through:today, document_type:'', request_status:'', resident_status:'', purok:'', payment_status:'' });
  const response = await fetch('/api/index.php/admin/services/analytics?'+query, {method:'GET',credentials:'same-origin',cache:'no-store',redirect:'error',headers:{Accept:'application/json'},signal:AbortSignal.timeout(20000)});
  const raw = await response.text(); if(raw.length>1048576)throw Error('RESPONSE_BOUND');
  const body = JSON.parse(raw), d = body?.data?.details;
  const get = path => path.split('.').reduce((v,key)=>v?.[key], d);
  const object = v => !!v && typeof v === 'object' && !Array.isArray(v);
  const count = v => Number.isSafeInteger(v) && v>=0;
  const report = { status:'LIVE_ANALYTICS_CONTRACT_DIAGNOSTIC', http_status:response.status, success:body?.success===true,
    consistent_snapshot:body?.data?.snapshot_consistent===true, current_contract:d?.contract==='administrative-analytics.v1',
    group_shapes:[], scalar_checks:[], trends_valid:false, credentials_printed:false, record_values_printed:false, write_requests:0 };
  for(const path of ['accounts_created','intake_states','purok_distribution','payment_states','documents.status','documents.types','services.appointments','services.complaints']) {
    const v=get(path); report.group_shapes.push({field:path, shape:Array.isArray(v)?(v.length===0?'EMPTY_PHP_ARRAY':'NONEMPTY_ARRAY'):object(v)?'OBJECT':v===undefined?'MISSING':'INVALID',valid_counts:object(v)&&Object.values(v).every(count)});
  }
  for(const path of ['residents.total_records','residents.registered_residents','residents.verified_active','residents.new_resident_records','registration_backlog.pending_accounts','registration_backlog.correction_requested','registration_backlog.admin_review','documents.total','documents.automatically_approved','documents.preparation','expected_fees.expected_centavos','expected_fees.unpaid_due_centavos','expected_fees.unknown_fee_requests','physical_payments.collected_centavos','physical_payments.refunded_centavos','physical_payments.voided_centavos','physical_payments.digital_receipts','upcoming_appointments'])report.scalar_checks.push({field:path,valid:count(get(path))});
  report.net_amount_valid=Number.isSafeInteger(d?.physical_payments?.net_centavos);
  report.trends_valid=object(d?.trends)&&['registrations','documents','appointments','complaints','physical_collections'].every(k=>Array.isArray(d.trends[k])&&d.trends[k].every(r=>/^\d{4}-\d{2}-\d{2}$/.test(r.day)&&count(r.total??r.amount_centavos)));
  report.date_contract_valid=/^\d{4}-\d{2}-\d{2}$/.test(d?.from||'')&&/^\d{4}-\d{2}-\d{2}$/.test(d?.through||'')&&d?.timezone==='Asia/Manila';
  report.definitions_valid=object(d?.definitions)&&Object.values(d.definitions).every(v=>typeof v==='string')&&typeof d?.generated_at_utc==='string';
  console.log('OROCONNECT_ANALYTICS_DIAGNOSTIC_BEGIN\n'+JSON.stringify(report)+'\nOROCONNECT_ANALYTICS_DIAGNOSTIC_END');
})().catch(()=>console.error('ANALYTICS_DIAGNOSTIC_STOP_NO_RESPONSE_CONTENT_PRINTED'));
