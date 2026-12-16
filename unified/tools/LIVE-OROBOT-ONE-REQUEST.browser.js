// One genuine deployed application inference, not a benchmark. No personal input.
// Run only when instructed, in the existing official administrator browser session.
(async () => {
  'use strict';
  if (location.origin !== 'https://oroconnect.tech') throw Error('OFFICIAL_ORIGIN_REQUIRED');
  async function jsonRequest(route, options = {}) {
    const response = await fetch('/api/index.php/' + route, {
      credentials: 'same-origin', cache: 'no-store', redirect: 'error',
      signal: AbortSignal.timeout(options.method === 'POST' ? 90000 : 15000),
      ...options,
    });
    const raw = await response.text();
    if (raw.length > 1048576) throw Error('RESPONSE_LIMIT');
    let body = null;
    try { body = JSON.parse(raw); } catch { /* Never print response text. */ }
    return { response, body };
  }
  const auth = await jsonRequest('me', { method: 'GET' });
  if (auth.response.status !== 200 || auth.body?.data?.user?.role !== 'admin')
    throw Error('EXISTING_ADMINISTRATOR_SESSION_REQUIRED');
  if (window.__oroOneRequestAcceptanceStarted === true)
    throw Error('PRESERVE_EXISTING_REQUEST_NO_AUTOMATIC_RETRY');
  const proof = await jsonRequest('csrf-token', { method: 'GET' });
  let token = proof.body?.data?.csrf_token;
  if (proof.response.status !== 200 || !/^[a-f0-9]{64}$/.test(token || ''))
    throw Error('CSRF_PROOF_REQUIRED_NO_MODEL_REQUEST');
  window.__oroOneRequestAcceptanceStarted = true;
  const started = performance.now();
  const result = await jsonRequest('services/assistant', {
    method: 'POST',
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-Token': token },
    body: JSON.stringify({ question: 'How can I request an appointment?' }),
  });
  token = null;
  const data = result.body?.data;
  const report = {
    status: 'OFFICIAL_OROBOT_ONE_APPLICATION_REQUEST',
    http_status: result.response.status, success: result.body?.success === true,
    genuine_generation: data?.provider_used === true && data?.mode === 'ai_grounded_conversation',
    mode: /^[a-z_]{1,80}$/.test(data?.mode || '') ? data.mode : null,
    answer_present: typeof data?.answer === 'string' && data.answer.trim().length > 0,
    public_sources_present: Array.isArray(data?.sources) && data.sources.length > 0,
    elapsed_ms: Math.round(performance.now() - started),
    model_request_attempts: 1, automatic_retry: false,
    credentials_printed: false, personal_input: false, answer_text_printed: false,
    resident_or_service_records_created: false,
  };
  console.log('OROCONNECT_OROBOT_ACCEPTANCE_BEGIN\n' + JSON.stringify(report)
    + '\nOROCONNECT_OROBOT_ACCEPTANCE_END');
  return 'Copy only the sanitized acceptance JSON. A guide fallback is not a genuine AI pass.';
})().catch(error => console.error('OROBOT_ACCEPTANCE_STOP_PRESERVE_NO_RETRY ' +
  (/^[A-Z_]+$/.test(error.message) ? error.message : 'REQUEST_UNCONFIRMED')));
