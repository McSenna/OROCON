// Run once in the developer console of the existing signed-in official website.
// GET only. No cookie/storage access, images, exports, writes, OTP, or credentials.
// Only HTTP status and fixed response-contract booleans are printed.
(async () => {
  'use strict';
  if (location.origin !== 'https://oroconnect.tech') throw Error('OFFICIAL_ORIGIN_REQUIRED');
  const report = { status: 'LIVE_ADMIN_READ_ONLY_AUDIT', origin: location.origin,
    scripts: [...document.scripts].map(s => s.src).filter(s => s.startsWith(location.origin + '/assets/')).map(s => new URL(s).pathname),
    requests: [], credentials_printed: false, resident_rows_printed: false,
    images_requested: false, write_requests: 0, model_requests: 0 };
  async function read(route) {
    const controller = new AbortController(), timer = setTimeout(() => controller.abort(), 15000);
    try {
      const response = await fetch('/api/index.php/' + route, { method: 'GET',
        credentials: 'same-origin', cache: 'no-store', redirect: 'error',
        headers: { Accept: 'application/json' }, signal: controller.signal });
      const raw = await response.text();
      if (raw.length > 4194304) throw Error('RESPONSE_BOUND_EXCEEDED');
      let body = null;
      try { body = JSON.parse(raw); } catch { /* Report non-JSON; never print it. */ }
      return { response, body };
    } finally { clearTimeout(timer); }
  }
  const auth = await read('me');
  if (auth.response.status !== 200 || auth.body?.data?.user?.role !== 'admin')
    throw Error('EXISTING_AUTHENTICATED_ADMINISTRATOR_SESSION_REQUIRED');
  report.authenticated_admin = true;
  // Dates match the deployed dashboard's Manila calendar reporting period.
  const parts = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Manila',
    year: 'numeric', month: '2-digit', day: '2-digit' }).formatToParts(new Date());
  const value = type => parts.find(p => p.type === type).value;
  const today = `${value('year')}-${value('month')}-${value('day')}`;
  const range = `from=${today.slice(0, 7)}-01&through=${today}`;
  const routes = [
    ['capabilities', 'release/capabilities'],
    ['dashboard_and_reports', 'admin/services/analytics?' + range],
    ['residents', 'residents?limit=1&page=1'],
    ['appointments', 'appointments'],
    ['appointment_settings', 'appointment/settings'],
    ['appointment_availability', 'appointment/availability?date=' + today + '&timezone=Asia%2FManila'],
    ['appointment_officials_not_staff_permissions', 'admin/officials'],
    ['document_queue_read', 'admin/documents/queue?page=1&limit=20'],
    ['document_types', 'admin/document-types'],
    ['document_fee_configuration_status', 'services/fees'],
    ['complaints', 'complaints'],
    ['notification_analytics', 'notifications/analytics'],
    ['notification_logs', 'notifications?page=1&limit=10'],
    ['recent_notifications', 'notifications/recent?limit=1'],
    ['scheduled_notifications', 'notifications/scheduled'],
    ['activity_logs', 'admin/activity-logs?page=1&limit=10'],
    ['activity_summary', 'admin/activity-logs/summary'],
    ['announcements', 'admin/announcements'],
    ['admin_alerts', 'admin/alerts'],
    ['transaction_reporting', 'services/transactions?' + range],
    ['registration_policy_restriction', 'admin/registration-intake/queue'],
    ['ocr_policy_restriction', 'ocr/analytics'],
    ['facial_policy_restriction', 'face/analytics'],
  ];
  for (const [module, route] of routes) {
    try {
      const { response, body } = await read(route), data = body?.data;
      const row = { module, route, http_status: response.status, json: body !== null,
        success: typeof body?.success === 'boolean' ? body.success : null,
        policy_code: /^[A-Z][A-Z0-9_]{1,100}$/.test(data?.code || '') ? data.code : null };
      if (module === 'dashboard_and_reports') Object.assign(row, {
        consistent_snapshot: data?.snapshot_consistent === true,
        current_analytics_contract: data?.details?.contract === 'administrative-analytics.v1',
        resident_metrics_present: ['total_records','registered_residents','verified_active','new_resident_records']
          .every(k => Number.isSafeInteger(data?.details?.residents?.[k])),
        financial_metrics_present: typeof data?.financial === 'object' && data.financial !== null,
        service_metrics_present: typeof data?.details?.services === 'object' && data.details.services !== null,
      });
      if (module === 'capabilities') Object.assign(row, {
        real_registration_disabled: data?.registration_available === false,
        real_biometrics_disabled: data?.facial_kyc_available === false,
      });
      report.requests.push(row);
      if (response.status === 401) { report.session_expired_stop = true; break; }
    } catch (error) {
      report.requests.push({ module, route, http_status: null,
        failure: error.name === 'AbortError' ? 'REQUEST_TIMEOUT' : 'NETWORK_OR_PARSE_FAILURE' });
    }
  }
  report.authentication_after = (await read('me')).response.status;
  report.functional_write_acceptance = 'NOT_TESTED_BY_READ_ONLY_AUDIT';
  report.genuine_orobot_generation = 'NOT_TESTED_BY_READ_ONLY_AUDIT';
  console.log('OROCONNECT_LIVE_ADMIN_AUDIT_BEGIN\n' + JSON.stringify(report) + '\nOROCONNECT_LIVE_ADMIN_AUDIT_END');
  return 'Sanitized audit complete. Copy only the JSON between the audit markers.';
})().catch(error => console.error('LIVE_ADMIN_AUDIT_STOP ' +
  (/^[A-Z_]+$/.test(error.message) ? error.message : 'UNCONFIRMED_NO_SECRET_OUTPUT')));
