export function manilaToday() {
  const parts = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Manila', year: 'numeric', month: '2-digit', day: '2-digit' }).formatToParts(new Date())
  const read = type => parts.find(p => p.type === type).value
  return `${read('year')}-${read('month')}-${read('day')}`
}
export function periodDates(preset, today = manilaToday()) {
  const day = new Date(`${today}T00:00:00Z`)
  let from = today
  if (preset === 'week') { day.setUTCDate(day.getUTCDate() - (day.getUTCDay() + 6) % 7); from = day.toISOString().slice(0, 10) }
  if (preset === 'month') from = `${today.slice(0, 7)}-01`
  if (preset === 'year') from = `${today.slice(0, 4)}-01-01`
  return { from, through: today }
}
export function bucketTrend(rows, granularity, from, through) {
  if (from && through) {
    const daily = new Map((rows ?? []).map(r => [r.day, r]))
    rows = []
    const end = new Date(`${through}T00:00:00Z`)
    for (const date = new Date(`${from}T00:00:00Z`); date <= end; date.setUTCDate(date.getUTCDate() + 1)) {
      const day = date.toISOString().slice(0, 10)
      rows.push(daily.get(day) ?? { day, total: 0 })
    }
  }
  const values = new Map()
  for (const row of rows ?? []) {
    let day = row.day
    if (granularity === 'month') day = day.slice(0, 7)
    if (granularity === 'week') { const d = new Date(`${day}T00:00:00Z`); d.setUTCDate(d.getUTCDate() - (d.getUTCDay() + 6) % 7); day = d.toISOString().slice(0, 10) }
    values.set(day, (values.get(day) ?? 0) + Number(row.total ?? row.amount_centavos ?? 0))
  }
  return Array.from(values, ([day, total]) => ({ day, total })).sort((a, b) => a.day.localeCompare(b.day))
}
export function validAdministrativeReport(d) {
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
