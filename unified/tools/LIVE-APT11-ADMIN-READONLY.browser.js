// Existing appointment only. GET/DOM reads; no clicks, mutations or model calls.
(async () => {
  'use strict';
  if(location.origin!=='https://oroconnect.tech'||location.pathname!=='/appointments')throw Error('OPEN_OFFICIAL_ADMIN_APPOINTMENTS_REQUIRED');
  async function get(route){
    const r=await fetch('/api/index.php/'+route,{method:'GET',credentials:'same-origin',cache:'no-store',redirect:'error',headers:{Accept:'application/json'},signal:AbortSignal.timeout(20000)});
    const raw=await r.text();if(raw.length>4194304)throw Error('RESPONSE_BOUND');return{status:r.status,body:JSON.parse(raw)};
  }
  const me=await get('me');if(me.status!==200||me.body?.data?.user?.role!=='admin')throw Error('PRIVATE_ADMINISTRATOR_LOGIN_REQUIRED');
  const r=await get('appointments');
  const matches=Array.isArray(r.body?.data?.appointments)?r.body.data.appointments.filter(a=>Number(a.id)===11):[];
  const a=matches.length===1?matches[0]:null;
  const grouped=Array.isArray(r.body?.data?.by_date?.['2026-12-11'])&&r.body.data.by_date['2026-12-11'].some(v=>Number(v.id)===11);
  const rows=[...document.querySelectorAll('tbody tr')];
  // Existing private values stay inside the signed-in browser. Print booleans only.
  const visible=a?rows.some(row=>{
    const cells=[...row.querySelectorAll('td')];
    return cells.length>=5&&cells[3].textContent.includes(a.reason)&&cells[3].textContent.includes(a.official_name_snapshot)&&cells[4].textContent.toLowerCase().includes('approved')&&cells[1].textContent.includes('Dec 11, 2026');
  }):false;
  const report={status:'EXISTING_APT11_ADMIN_READONLY_ACCEPTANCE',http_status:r.status,unique_record_found:matches.length===1,
    reference_matches:a?.reference==='APT-00000011',date_matches:a?.appointment_date==='2026-12-11',
    time_matches:String(a?.start_time).slice(0,5)==='08:00'&&String(a?.end_time).slice(0,5)==='08:30',
    status_approved:a?.status==='approved',assigned_official_present:!!a?.official_id&&typeof a?.official_name_snapshot==='string'&&a.official_name_snapshot.trim().length>0,
    resident_link_present:Number(a?.resident_id)>0&&Number(a?.user_id)>0,admin_date_group_contains_record:grouped,matching_approved_row_currently_visible:visible,
    official_name_comparison:'OWNER_PRIVATE_VISUAL_COMPARISON_REQUIRED',script_clicks:0,write_requests:0,new_bookings:0,model_requests:0,credentials_or_resident_values_printed:false};
  console.log('OROCONNECT_APT11_ADMIN_BEGIN\n'+JSON.stringify(report)+'\nOROCONNECT_APT11_ADMIN_END');
})().catch(e=>console.error('APT11_ADMIN_CHECK_STOP '+(/^[A-Z_]+$/.test(e.message)?e.message:'UNCONFIRMED_NO_RESPONSE_BODY_PRINTED')));
