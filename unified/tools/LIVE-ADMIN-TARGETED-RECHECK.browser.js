// Run once in the signed-in official browser Console. GET only; sanitized output.
(async () => {
  'use strict';
  if (location.origin !== 'https://oroconnect.tech') throw Error('OFFICIAL_ORIGIN_REQUIRED');
  async function read(route) {
    const response = await fetch('/api/index.php/' + route, {
      method: 'GET', credentials: 'same-origin', cache: 'no-store', redirect: 'error',
      headers: { Accept: 'application/json' }, signal: AbortSignal.timeout(15000),
    });
    const raw = await response.text();
    if (raw.length > 4194304) throw Error('RESPONSE_LIMIT');
    let body = null;
    try { body = JSON.parse(raw); } catch { /* Never print response bodies. */ }
    return { response, body };
  }
  const auth = await read('me');
  if (auth.response.status !== 200 || auth.body?.data?.user?.role !== 'admin')
    throw Error('EXISTING_ADMINISTRATOR_SESSION_REQUIRED');
  const date = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Manila', year: 'numeric', month: '2-digit', day: '2-digit',
  }).formatToParts(new Date());
  const part = key => date.find(p => p.type === key).value;
  const today = `${part('year')}-${part('month')}-${part('day')}`;
  const report = { status: 'LIVE_TARGETED_ADMIN_RECHECK',
    current_frontend_loaded: [...document.scripts].some(s => s.src === location.origin + '/assets/index-DxkyWh2x.js'),
    requests: [], write_requests: 0, model_requests: 0,
    credentials_printed: false, resident_rows_printed: false };
  for (const [module, route] of [
    ['appointment_settings_with_required_date', 'appointment/settings?date=' + today],
    ['document_queue_visibility', 'admin/documents/queue?page=1&per_page=1'],
    ['document_fee_status_visibility', 'services/fees'],
  ]) {
    const { response, body } = await read(route);
    const row = { module, http_status: response.status, success: body?.success === true };
    if (module === 'document_queue_visibility' && response.status === 200) {
      row.policy_missing_restriction_retained = body?.data?.document_policy_configured === false;
      row.returned_requests_have_actions_disabled = Array.isArray(body?.data?.requests)
        && body.data.requests.every(r => r.document_actions_available === false);
    }
    if (module === 'document_fee_status_visibility' && response.status === 200)
      row.fee_editing_remains_unavailable = body?.data?.can_configure === false;
    report.requests.push(row);
    if (response.status === 401) break;
  }
  report.authentication_after = (await read('me')).response.status;
  console.log('OROCONNECT_TARGETED_RECHECK_BEGIN\n' + JSON.stringify(report)
    + '\nOROCONNECT_TARGETED_RECHECK_END');
  return 'Copy only the sanitized JSON between the recheck markers.';
})().catch(error => console.error('TARGETED_RECHECK_STOP ' +
  (/^[A-Z_]+$/.test(error.message) ? error.message : 'UNCONFIRMED_NO_SECRET_OUTPUT')));
