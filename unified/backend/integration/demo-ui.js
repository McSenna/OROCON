/* Browser-only adapter over the same SDK54 IntegrationClient and Group D model. No independent validation/backend. */
(() => {
  'use strict';
  const { IntegrationClient } = window.Module01A.client; const m = window.Module01A.review;
  const c = new IntegrationClient(true); let s = m.initialReview(); let busy = false; let generation = 0;
  const el = id => document.getElementById(id); const value = id => el(id).value;
  function sync() {
    if (s.notices) { s = m.consent(s, 'registration_submission', el('final').checked); s = { ...s, informationConfirmed: el('confirmed').checked }; }
  }
  function render() {
    el('fields').replaceChildren();
    for (const field of m.DETAIL_FIELDS) {
      const label = document.createElement('label'); label.textContent = field;
      const source = document.createElement('small'); source.textContent = s.source?.suggested_values[field] ? 'Original OCR: ' + s.source.suggested_values[field] : 'Resident-entered / missing OCR';
      const input = document.createElement('input'); input.value = s.details[field]; input.autocomplete = 'off'; input.dataset.field = field;
      input.addEventListener('change', () => { s = m.editField(s, field, input.value); el('confirmed').checked = el('final').checked = false; render(); });
      label.append(source, input);
      if (m.changedIdentity(s, field)) {
        const select = document.createElement('select'); const empty = new Option('Choose correction/manual-entry reason', ''); select.append(empty);
        for (const reason of m.REASONS) select.append(new Option(reason, reason)); select.value = s.reasons[field] || '';
        select.addEventListener('change', () => { s = { ...s, reasons: { ...s.reasons, [field]: select.value }, finalAccepted: false, informationConfirmed: false }; el('confirmed').checked = el('final').checked = false; }); label.append(select);
      } el('fields').append(label);
    }
  }
  function bind(id, work) { el(id).addEventListener('click', async () => {
    if (busy) return; busy = true; const current = generation; document.querySelectorAll('button,input,select').forEach(n => { n.disabled = true; });
    try { await work(); if (current === generation) el('message').textContent = 'Step completed. Still synthetic and pending-only.'; }
    catch (e) { if (current === generation) el('message').textContent = e.message || 'Step denied. Reconcile uncertain writes before retrying.'; }
    finally { busy = false; document.querySelectorAll('button,input,select').forEach(n => { n.disabled = false; }); }
  }); }
  bind('policy', async () => { const notices = await c.policy(); s = m.setNotices(s, notices); el('notices').textContent = Object.values(notices).map(n => n.version + '\n' + n.body).join('\n\n'); el('upload').checked = el('final').checked = el('confirmed').checked = false; });
  bind('extract', async () => { if (!el('upload').checked) throw Error('Explicit synthetic upload permission required.'); await c.start(value('kind'), true); s = await c.uploadAndExtract(); render(); });
  bind('review', async () => { sync(); const errors = m.validateReview(s, value('password'), value('confirmation'), new Date().toISOString().slice(0, 10)); if (Object.keys(errors).length) { el('result').textContent = JSON.stringify(errors, null, 2); throw Error('Review field errors.'); } await c.confirm(s, value('password'), value('confirmation')); });
  bind('issue', async () => { sync(); await c.requestOtp(s); el('result').textContent = 'Fake OTP saved only in private lab inbox. No email sent.'; });
  bind('verify', async () => { sync(); const code = value('otp'); el('otp').value = ''; await c.verify(s, code); });
  bind('submit', async () => { sync(); const r = await c.submit(s, value('password')); el('password').value = el('confirmation').value = ''; el('result').textContent = JSON.stringify(r, null, 2); });
  bind('admin-login', async () => { await c.policy(); const password = value('admin-password'); el('admin-password').value = ''; await c.adminLogin(value('admin-email'), password); });
  bind('admin-verify', async () => { const code = value('admin-otp'); el('admin-otp').value = ''; await c.adminVerify(code); });
  bind('queue', async () => { el('result').textContent = JSON.stringify(await c.adminQueue(), null, 2); });
  bind('logout', async () => { await c.logout(); });
  window.addEventListener('pagehide', () => { generation++; c.reset(); for (const id of ['password','confirmation','otp','admin-password','admin-otp']) el(id).value = ''; });
  render();
})();
