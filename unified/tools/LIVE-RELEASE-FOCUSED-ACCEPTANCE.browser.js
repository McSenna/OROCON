// Official administrator browser only. Three corrected GETs, then ONE public AI question.
// No resident/service record creation, fees, permissions, IDs, images or OTP operations.
(async () => {
  'use strict';
  if (location.origin !== 'https://oroconnect.tech') throw Error('OFFICIAL_ORIGIN_REQUIRED');
  if (![...document.scripts].some(s => s.src === location.origin + '/assets/index-3cRQGFkl.js'))
    throw Error('REFRESH_CURRENT_FRONTEND_REQUIRED');
  async function request(route, options = {}) {
    const response = await fetch('/api/index.php/' + route, {
      method: 'GET', credentials: 'same-origin', cache: 'no-store', redirect: 'error',
      signal: AbortSignal.timeout(options.method === 'POST' ? 90000 : 15000),
      ...options,
    });
    const raw = await response.text();
    if (raw.length > 4194304) throw Error('RESPONSE_LIMIT');
    let body = null;
    try { body = JSON.parse(raw); } catch { /* Never print response bodies. */ }
    return { response, body };
  }
  const auth = await request('me');
  if (auth.response.status !== 200 || auth.body?.data?.user?.role !== 'admin')
    throw Error('EXISTING_ADMINISTRATOR_LOGIN_REQUIRED');
  const pieces = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Manila', year: 'numeric', month: '2-digit', day: '2-digit',
  }).formatToParts(new Date());
  const part = type => pieces.find(p => p.type === type).value;
  const date = `${part('year')}-${part('month')}-${part('day')}`;
  const report = { status: 'OFFICIAL_FOCUSED_RELEASE_ACCEPTANCE', current_frontend_loaded: true,
    account_eligible_for_financial_records: auth.body.data.user.verification_status === 'verified',
    corrected_reads: [], orobot: { request_attempts: 0, genuine_generation: false },
    resident_or_service_record_mutations: 0, credentials_printed: false, resident_rows_printed: false };
  for (const [module, route] of [
    ['appointment_settings_with_required_date', 'appointment/settings?date=' + date],
    ['document_queue_visibility', 'admin/documents/queue?page=1&per_page=1'],
    ['document_fee_status_visibility', 'services/fees'],
  ]) {
    const { response, body } = await request(route);
    const row = { module, http_status: response.status, success: body?.success === true };
    if (module === 'document_queue_visibility' && response.status === 200) {
      row.missing_policy_actions_remain_restricted = body?.data?.document_policy_configured === false
        && Array.isArray(body?.data?.requests)
        && body.data.requests.every(r => r.document_actions_available === false);
    }
    if (module === 'document_fee_status_visibility' && response.status === 200)
      row.fee_editing_restricted = body?.data?.can_configure === false;
    report.corrected_reads.push(row);
    if (response.status === 401) throw Error('SESSION_EXPIRED_STOP_NO_AI_REQUEST');
  }
  if (window.__oroOneRequestAcceptanceStarted === true)
    throw Error('EXISTING_AI_REQUEST_PRESERVE_NO_RETRY');
  const proof = await request('csrf-token');
  let token = proof.body?.data?.csrf_token;
  if (proof.response.status !== 200 || !/^[a-f0-9]{64}$/.test(token || ''))
    throw Error('CSRF_PROOF_REQUIRED_NO_AI_REQUEST');
  window.__oroOneRequestAcceptanceStarted = true;
  report.orobot.request_attempts = 1;
  const began = performance.now();
  try {
    const { response, body } = await request('services/assistant', {
      method: 'POST',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-Token': token },
      body: JSON.stringify({ question: 'How can I request an appointment?' }),
    });
    report.orobot = { request_attempts: 1, http_status: response.status,
      success: body?.success === true,
      genuine_generation: response.status === 200 && body?.data?.provider_used === true
        && body?.data?.mode === 'ai_grounded_conversation',
      mode: /^[a-z_]{1,80}$/.test(body?.data?.mode || '') ? body.data.mode : null,
      answer_present: typeof body?.data?.answer === 'string' && body.data.answer.trim().length > 0,
      public_sources_present: Array.isArray(body?.data?.sources) && body.data.sources.length > 0,
      elapsed_ms: Math.round(performance.now() - began), automatic_retry: false };
  } catch {
    report.orobot.outcome = 'UNCONFIRMED_PRESERVE_NO_RETRY';
  } finally { token = null; }
  report.authentication_after = (await request('me')).response.status;
  console.log('OROCONNECT_FOCUSED_ACCEPTANCE_BEGIN\n' + JSON.stringify(report)
    + '\nOROCONNECT_FOCUSED_ACCEPTANCE_END');
  return 'Copy only the sanitized JSON. An approved-guide fallback is not a genuine AI pass.';
})().catch(error => console.error('FOCUSED_ACCEPTANCE_STOP ' +
  (/^[A-Z_]+$/.test(error.message) ? error.message : 'UNCONFIRMED_NO_SECRET_OUTPUT')));
