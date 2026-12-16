'use strict';
// OroConnect r3 signed-in acceptance (owner-run).  node accept-r3.cjs
// Signs in as one real Administrator (email OTP) and one real Resident, typed at the prompts
// (password hidden, nothing stored). Read-only except: the sign-ins themselves, one ordinary OroBot
// question from the resident, and sign-out. It creates no requests, payments, receipts, prices or accounts.
// The report holds status codes, counts and configured fees only: no names, emails or resident data.
const readline = require('node:readline'), fs = require('node:fs'), path = require('node:path');
const PROD = 'https://oroconnect.tech';
const ORIGIN = process.env.ORO_ACCEPT_ORIGIN === 'http://127.0.0.1:33939' ? process.env.ORO_ACCEPT_ORIGIN : PROD;
const API = ORIGIN + '/api/index.php/';
const TYPES = ['Barangay Business Clearance', 'Barangay Certification', 'Certificate of Indigency'];
const results = []; let adminId = null;
const day = d => d.toISOString().slice(0, 10), RANGE = `from=${day(new Date(Date.now() - 30 * 864e5))}&through=${day(new Date())}`;
function rec(group, name, pass, detail) { results.push({ group, name, pass: !!pass, detail: detail ?? null }); console.log(`${pass ? 'PASS' : 'FAIL'}  [${group}] ${name}${detail != null ? '  ' + JSON.stringify(detail) : ''}`); }

// ---------- prompts (password hidden on a terminal; plain lines when piped) ----------
const lines = []; let waiter = null, muted = false;
const rl = readline.createInterface({ input: process.stdin, output: process.stdout, terminal: process.stdin.isTTY });
const write = rl._writeToOutput.bind(rl); rl._writeToOutput = s => { if (!muted) write(s); };
rl.on('line', l => { if (waiter) { const w = waiter; waiter = null; w(l); } else lines.push(l); });
function ask(q, hidden = false) { process.stdout.write(q); muted = hidden && process.stdin.isTTY;
  return new Promise(res => { const done = v => { if (muted) process.stdout.write('\n'); muted = false; res(v.trim()); };
    lines.length ? done(lines.shift()) : (waiter = done); }); }

// ---------- HTTP session with its own cookie jar ----------
function session() {
  const jar = new Map();
  async function call(route, body) {
    const headers = { Accept: 'application/json' };
    const init = { headers, redirect: 'manual', signal: AbortSignal.timeout(40000) };
    if (body !== undefined) {
      const t = await call('csrf-token'); // establishes the session first
      init.method = 'POST'; headers['Content-Type'] = 'application/json';
      headers['X-CSRF-Token'] = t.json?.data?.csrf_token ?? ''; init.body = JSON.stringify(body);
    }
    if (jar.size) headers.Cookie = [...jar].map(([k, v]) => `${k}=${v}`).join('; ');
    const r = await fetch(API + route, init);
    for (const c of r.headers.getSetCookie()) { const [kv] = c.split(';'); const i = kv.indexOf('='); jar.set(kv.slice(0, i), kv.slice(i + 1)); }
    let json = null; try { json = JSON.parse(await r.text()); } catch {}
    return { status: r.status, json };
  }
  return { call };
}
const data = r => r.json?.data ?? {};
const list = v => Array.isArray(v) ? v : (v && typeof v === 'object' ? Object.values(v).find(Array.isArray) : null);
const why = r => r.status === 200 ? {} : { code: r.json?.data?.code ?? null, message: r.json?.message ?? null };
const count = r => { const l = list(data(r)); return l ? l.length : null; };

async function signIn(kind) {
  const s = session();
  const email = await ask(`${kind} email: `), password = await ask(`${kind} password (hidden): `, true);
  let r = await s.call('login', { email, password });
  if (r.status === 200 && data(r).pending_2fa === true) {
    const otp = await ask(`${kind} one-time code from the email: `);
    r = await s.call('admin/auth/verify-otp', { otp });
  }
  rec('sign-in', `${kind} signs in`, r.status === 200, { status: r.status, message: r.status === 200 ? undefined : r.json?.message });
  return r.status === 200 ? s : null;
}

const ESSENTIAL = 'existing module (essential)';
async function admin(s) {
  const me = await s.call('me'); const u = data(me).user ?? {};
  adminId = Number.isInteger(u.id) ? u.id : Number(u.id) || null;
  rec(ESSENTIAL, 'admin /me is an Administrator', me.status === 200 && u.role === 'admin', { role: u.role, verified: u.verification_status, capabilities: u.service_capabilities ?? null });
  for (const [route, label] of [
    ['residents', 'Masterlist / resident profiles'], ['appointments', 'appointments'], ['complaints', 'complaints'],
    ['documents', 'document requests'], ['admin/alerts', 'dashboard alerts'], ['admin/activity-logs', 'activity logs'],
    ['admin/activity-logs/summary', 'activity summary'], ['notifications/recent', 'notifications'], ['announcements', 'announcements'],
    ['admin/officials', 'officials'], ['notifications/analytics', 'reports: notifications']]) {
    const r = await s.call(route); rec(ESSENTIAL, `admin ${label}`, r.status === 200 && r.json?.success !== false, { status: r.status, items: count(r), ...why(r) });
  }
  // Identity-scope routes: closed by CoreReleasePolicy (unchanged by r3) until registration is activated.
  // That exact 503 is incomplete revision 4, not a regression; any other failure stays essential.
  for (const [route, label] of [['ocr/analytics', 'reports: OCR'], ['admin/registration-intake/queue', 'registration review queue']]) {
    const r = await s.call(route), scope = r.status === 503 && (r.json?.data?.code ?? null) === 'KYC_POLICY_APPROVAL_REQUIRED';
    if (scope) rec('capstone revision', `admin ${label} (closed until registration activation, revision 4)`, false, { status: r.status, ...why(r) });
    else rec(ESSENTIAL, `admin ${label}`, r.status === 200 && r.json?.success !== false, { status: r.status, items: count(r), ...why(r) });
  }
  for (const [route, label] of [['admin/document-types', 'document types (revision 2)'], ['admin/documents/queue', 'document processing queue (revision 1)'],
    ['services/fees', 'configured prices (revision 2)'], ['services/receipts', 'receipts (revision 3)'], [`services/transactions?${RANGE}`, 'payment records (revision 3)'],
    [`admin/services/payment-summary?${RANGE}`, 'payment summary (revision 3, new route)']]) {
    const r = await s.call(route); rec('capstone revision', `admin ${label}`, r.status === 200, { status: r.status, items: count(r), message: r.status === 200 ? undefined : r.json?.message });
  }
}

async function resident(s) {
  const me = await s.call('me'); const u = data(me).user ?? {};
  rec(ESSENTIAL, 'resident /me is a Resident', me.status === 200 && u.role === 'resident', { role: u.role });
  const id = Number(u.id);
  for (const [route, label] of [[`appointment/user/${id}`, 'own appointments'], [`complaint/user/${id}`, 'own complaints'], [`document/user/${id}`, 'own documents'], [`documents/my-requests/${id}`, 'own document requests'], ['notifications/my', 'own notifications']]) {
    const r = await s.call(route); rec(ESSENTIAL, `resident ${label}`, r.status === 200 && r.json?.success !== false, { status: r.status, items: count(r) });
  }
  const bot = await s.call('services/assistant', { question: 'What documents can I request and how much are they?' });
  const answer = JSON.stringify(data(bot));
  rec(ESSENTIAL, 'resident OroBot answers', bot.status === 200 && answer.length > 20, { status: bot.status });
  // Administrator-only areas stay closed to the Resident actor.
  // Ownership: another account's records are refused; payment records are limited to own requests.
  if (adminId && adminId !== id) for (const route of [`document/user/${adminId}`, `appointment/user/${adminId}`, `complaint/user/${adminId}`, `documents/my-requests/${adminId}`]) {
    const r = await s.call(route); rec('permission', `resident refused another account's ${route.split('/')[0]}`, r.status === 401 || r.status === 403, { status: r.status });
  }
  const mine = new Set((data(await s.call(`documents/my-requests/${id}`)).requests ?? []).map(x => Number(x.id)));
  const tx = await s.call(`services/transactions?${RANGE}&per_page=100`); const rows = data(tx).transactions ?? [];
  rec('permission', 'resident payment records are own requests only', tx.status === 200 && rows.every(x => mine.has(Number(x.request_id))), { status: tx.status, rows: rows.length });
  for (const route of ['residents', 'admin/activity-logs', 'admin/document-types', 'admin/documents/queue', `admin/services/payment-summary?${RANGE}`]) {
    const r = await s.call(route); rec('permission', `resident blocked from ${route.split('?')[0]}`, r.status === 401 || r.status === 403, { status: r.status });
  }
  const types = await s.call('documents/types'); const t = list(data(types).document_types ?? data(types)) ?? [];
  const pending = /Service Configuration Pending|Fee Not Configured/i.test(JSON.stringify(types.json ?? ''));
  rec('capstone revision', 'resident sees all 3 document services available (revision 1/2)', types.status === 200 && t.length === 3 && !pending, { status: types.status, services: t.length, pending_message: pending });
  const fees = await s.call('services/fees'); const sv = data(fees).services ?? [];
  const priced = Object.fromEntries(TYPES.map(n => { const f = sv.find(x => x.document_type === n)?.fee; return [n, f && Number.isInteger(f.amount_centavos) ? f.amount_centavos / 100 : null]; }));
  rec('capstone revision', 'resident sees configured prices (revision 2)', fees.status === 200 && Object.values(priced).every(v => v !== null), { status: fees.status, pesos: priced });
}

async function main() {
  console.log(`OroConnect r3 signed-in acceptance against ${ORIGIN}\nNothing typed here is stored. Use real staff and resident accounts.\n`);
  const anon = session();
  const reg = await anon.call('register/basic-capabilities');
  rec('capstone revision', 'public registration open (revision 4)', reg.status === 200, { status: reg.status, code: reg.json?.data?.code ?? reg.json?.code ?? null });
  const a = await signIn('Administrator'); if (a) { await admin(a); await a.call('logout', {}); }
  const r = await signIn('Resident'); if (r) { await resident(r); await r.call('logout', {}); }
  rl.close();
  const essentialFail = results.filter(x => !x.pass && (x.group === ESSENTIAL || x.group === 'permission' || x.group === 'sign-in'));
  const revisionFail = results.filter(x => !x.pass && x.group === 'capstone revision');
  const verdict = essentialFail.length ? 'ESSENTIAL_REGRESSION_ROLLBACK_REQUIRED' : revisionFail.length ? 'EXISTING_MODULES_OK_REVISIONS_INCOMPLETE' : 'ACCEPTED';
  const out = path.join(__dirname, 'results', `accept-r3-${new Date().toISOString().replace(/[:.]/g, '-')}.json`);
  fs.mkdirSync(path.dirname(out), { recursive: true });
  fs.writeFileSync(out, JSON.stringify({ origin: ORIGIN, at: new Date().toISOString(), verdict, results }, null, 2));
  console.log(`\nVERDICT: ${verdict}\nessential failures: ${essentialFail.length}, revision items not yet working: ${revisionFail.length}\nreport: ${out}`);
  process.exitCode = essentialFail.length ? 2 : revisionFail.length ? 1 : 0;
}
main().catch(e => { console.error('ACCEPTANCE_TOOL_ERROR', e.message); rl.close(); process.exitCode = 3; });
