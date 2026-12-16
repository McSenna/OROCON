// Official signed-in administrator. Sanitized reads and ONE public Qwen question.
// No appointment/resident/payment/identity writes. Never print response bodies.
(async () => {
  'use strict';
  if(location.origin!=='https://oroconnect.tech')throw Error('OFFICIAL_ORIGIN_REQUIRED');
  if(![...document.scripts].some(s=>s.src===location.origin+'/assets/index-CjRlH8XQ.js'))throw Error('REFRESH_R9_FRONTEND_REQUIRED');
  async function request(route,options={}){
    const r=await fetch('/api/index.php/'+route,{method:'GET',credentials:'same-origin',cache:'no-store',redirect:'error',signal:AbortSignal.timeout(options.method==='POST'?90000:20000),...options});
    const raw=await r.text();if(raw.length>4194304)throw Error('RESPONSE_BOUND');
    return {status:r.status,body:JSON.parse(raw)};
  }
  const auth=await request('me');if(auth.status!==200||auth.body?.data?.user?.role!=='admin')throw Error('PRIVATE_ADMINISTRATOR_SESSION_REQUIRED');
  if(window.__oroPostRepairAIStarted)throw Error('PRESERVE_PREVIOUS_ACCEPTANCE_NO_RETRY');
  const report={status:'OFFICIAL_CHART_SCHEDULE_APPLICATION_ACCEPTANCE',current_frontend:true,chart_views:[],schedule:{},orobot:{request_attempts:0},resident_or_service_records_created:0,credentials_printed:false,resident_rows_printed:false,automatic_retry:false};
  const original=location.pathname+location.search,warn=console.warn;let dimensionWarnings=0;
  console.warn=function(...args){if(/width.*height.*chart should be greater than 0/s.test(args.map(v=>String(v)).join(' ')))dimensionWarnings++;return warn.apply(console,args);};
  try{
    for(const [route,heading]of [['/service-analytics','Service analytics'],['/dashboard','OroConnect Dashboard']]){
      history.pushState(null,'',route);dispatchEvent(new PopStateEvent('popstate'));await new Promise(r=>setTimeout(r,200));
      let ready=false;
      for(let n=0;n<100;n++){const text=document.body.textContent;if(document.querySelector('h1')?.textContent===heading&&text.includes('Total resident records (current)')){ready=true;break;}if(text.includes('Analytics unavailable. No zero counts inferred.'))break;await new Promise(r=>setTimeout(r,200));}
      await new Promise(r=>setTimeout(r,400));
      const charts=[...document.querySelectorAll('.recharts-responsive-container')];
      report.chart_views.push({route,database_statistics_rendered:ready,chart_count:charts.length,positive_chart_dimensions:charts.length>0&&charts.every(e=>{const r=e.getBoundingClientRect();return r.width>10&&r.height>10;}),horizontal_page_overflow:document.documentElement.scrollWidth>innerWidth});
    }
  }finally{console.warn=warn;history.pushState(null,'',original);dispatchEvent(new PopStateEvent('popstate'));}
  report.chart_dimension_warnings=dimensionWarnings;
  const pieces=new Intl.DateTimeFormat('en-CA',{timeZone:'Asia/Manila',year:'numeric',month:'2-digit',day:'2-digit'}).formatToParts(new Date()),part=k=>pieces.find(p=>p.type===k).value;
  const today=`${part('year')}-${part('month')}-${part('day')}`,d=new Date(today+'T00:00:00Z');d.setUTCDate(d.getUTCDate()+((8-d.getUTCDay())%7||7));
  const monday=d.toISOString().slice(0,10),day=n=>{const v=new Date(d);v.setUTCDate(v.getUTCDate()+n);return v.toISOString().slice(0,10);};
  for(const [name,date]of [['monday',monday],['saturday',day(5)],['sunday',day(6)],['preserved_dated_override','2026-11-16']]){
    const r=await request('appointment/settings?date='+date),s=r.body?.data?.settings;
    report.schedule[name]={http_status:r.status,policy_configured:s?.policy_configured===true,policy_source:['configured','preserved_legacy','missing'].includes(s?.policy_source)?s.policy_source:null,bookings_closed:s?.is_unavailable===true,
      original_hours_match:s?.start_working_time===(name==='preserved_dated_override'?'09:30:00':'08:00:00')&&s?.end_working_time==='17:00:00',dated_override_retained:name==='preserved_dated_override'?s?.uses_default===false:null};
  }
  const availability=await request('appointment/availability?date='+monday+'&timezone=Asia%2FManila'),v=availability.body?.data;
  const minutes=t=>{const a=String(t).split(':').map(Number);return a[0]*60+a[1];};
  report.resident_shared_availability={http_status:availability.status,server_duration_30_minutes:v?.duration_minutes===30,original_18_default_slots:Array.isArray(v?.slots)&&v.slots.length===18,slot_boundaries_valid:Array.isArray(v?.slots)&&v.slots.every(s=>minutes(s.end)-minutes(s.start)===30),availability_count_valid:Number.isSafeInteger(v?.available_count)&&v.available_count>=0&&v.available_count<=18};
  const proof=await request('csrf-token');let token=proof.body?.data?.csrf_token;
  if(proof.status!==200||!/^[a-f0-9]{64}$/.test(token||''))throw Error('CSRF_REQUIRED_NO_MODEL_REQUEST');
  window.__oroPostRepairAIStarted=true;report.orobot.request_attempts=1;
  try{
    const r=await request('services/assistant',{method:'POST',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-Token':token},body:JSON.stringify({question:'How can I request an appointment?'})}),v=r.body?.data;
    report.orobot={request_attempts:1,http_status:r.status,success:r.body?.success===true,genuine_generation:v?.provider_used===true&&v?.mode==='ai_grounded_conversation',mode:/^[a-z_]{1,80}$/.test(v?.mode||'')?v.mode:null,answer_present:typeof v?.answer==='string'&&v.answer.trim().length>0,public_sources_present:Array.isArray(v?.sources)&&v.sources.length>0,automatic_retry:false};
  }catch{report.orobot.outcome='UNCONFIRMED_PRESERVE_NO_RETRY';}finally{token=null;}
  report.authentication_after=(await request('me')).status;
  console.log('OROCONNECT_CHART_SCHEDULE_BEGIN\n'+JSON.stringify(report)+'\nOROCONNECT_CHART_SCHEDULE_END');
  return 'Copy only sanitized JSON. Separately confirm charts look correct. No booking was created.';
})().catch(e=>console.error('CHART_SCHEDULE_ACCEPTANCE_STOP '+(/^[A-Z_]+$/.test(e.message)?e.message:'UNCONFIRMED_NO_RESPONSE_CONTENT_PRINTED')));
