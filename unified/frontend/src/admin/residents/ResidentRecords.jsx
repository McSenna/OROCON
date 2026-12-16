import { useEffect, useState } from 'react'
import api from '../../api/axios.js'
import { periodDates } from '../../pages/reportingPeriod.js'
import ResidentServiceHistory from './ResidentServiceHistory.jsx'

function useRecords(route, params, enabled, refresh = 0) {
  const query = JSON.stringify(params), requestKey = `${query}:${refresh}`
  const [state, setState] = useState({ requestKey: '', data: null, busy: false, error: '' })
  useEffect(() => {
    if (!enabled) return
    let retired = false
    const controller = new AbortController()
    api.get(route, { params: JSON.parse(query), signal: controller.signal }).then(r => {
      if (retired) return
      if (r.data.success === false || !r.data.data?.pagination) throw Error('Invalid record response')
      const d = r.data.data
      if (route.includes('resident-activity') ? !d.profile || !Array.isArray(d.activity) : !Array.isArray(d.transactions)) throw Error('Incomplete record response')
      setState({ requestKey, data: d, busy: false, error: '' })
    }).catch(() => { if (!retired) setState({ requestKey, data: null, busy: false, error: 'Records unavailable. No empty history inferred.' }) })
    return () => { retired = true; controller.abort() }
  }, [route, query, enabled, requestKey])
  return state.requestKey === requestKey ? state : { data: null, busy: enabled, error: '' }
}
function Pages({ page, setPage, pagination, busy }) {
  return <div className="flex gap-3 print:hidden"><button disabled={busy || page <= 1} onClick={() => setPage(page - 1)}>Previous records</button><span>Page {page} of {pagination.pages} · {pagination.total} recorded rows</span><button disabled={busy || page >= pagination.pages} onClick={() => setPage(page + 1)}>Next records</button></div>
}
const money = n => n === null ? 'Unknown' : `PHP ${(n / 100).toFixed(2)}`
export function TransactionRecords({ residentId, from, through, filters = {} }) {
  const [page, setPage] = useState(1), [search, setSearch] = useState(''), [refresh, setRefresh] = useState(0)
  const params = { from, through, ...filters, ...(residentId ? { resident_id: residentId } : {}), page, per_page: 25, q: search }
  const { data, busy, error } = useRecords('/services/transactions', params, true, refresh)
  return <section className="oc-workflow space-y-3 overflow-x-auto rounded-xl border border-slate-200 bg-white p-4"><h2 className="font-bold">Digital transaction records</h2><p>Request period: {from} through {through} (Manila). Current saved fee, receipt, reversal and release state.</p>
    <label className="print:hidden">Search transaction records<input value={search} maxLength={150} onChange={e => { setPage(1); setSearch(e.target.value) }} /></label><button className="oc-btn-secondary print:hidden" disabled={busy} onClick={() => setRefresh(n => n + 1)}>Refresh transactions</button>
    {busy && <p role="status">Loading transactions…</p>}{error && <p role="alert">{error}</p>}
    {data && <><p>{data.definition}</p><div className="overflow-x-auto"><table><thead><tr>{['Request / resident', 'Document', 'Saved fee', 'Recorded amount', 'Payment state', 'Receipt', 'Recorded at / staff', 'Release status', 'Reversal'].map(h => <th key={h}>{h}</th>)}</tr></thead>
      <tbody>{data.transactions.map(t => <tr key={t.request_id}><td>{t.reference} · {t.resident_name || `Resident #${t.resident_id ?? 'unlinked'}`}</td><td>{t.document_type}</td><td>{money(t.saved_fee_centavos)}</td><td>{money(t.recorded_amount_centavos)}</td><td>{t.payment_status}</td><td>{t.receipt_number || 'No receipt'}</td><td>{t.payment_recorded_at ? `${t.payment_recorded_at} UTC · ${t.staff_name || t.recorded_by}` : 'Not recorded'}</td><td>{t.release_status}</td><td>{t.reversal_kind ? `${t.reversal_kind} · ${t.reversal_reason} · ${t.reversal_recorded_at} UTC` : 'None recorded'}</td></tr>)}</tbody></table></div>
      {!data.transactions.length && <p>No matching transactions in this period.</p>}<Pages page={page} setPage={setPage} pagination={data.pagination} busy={busy} /></>}
  </section>
}
export default function ResidentRecords({ residentId }) {
  const [dates, setDates] = useState(() => periodDates('year')), [page, setPage] = useState(1), [enabled, setEnabled] = useState(false), [refresh, setRefresh] = useState(0)
  const { data, busy, error } = useRecords('/admin/services/resident-activity', { resident_id: residentId, ...dates, page, per_page: 25 }, enabled, refresh)
  return <section className="oc-workflow mt-4 space-y-3 overflow-x-auto"><h2 className="font-bold">Resident digital records and activity</h2>
    <ResidentServiceHistory residentId={residentId} />
    <div className="flex flex-wrap gap-2"><label>Activity from<input type="date" value={dates.from} onChange={e => { setPage(1); setDates(v => ({ ...v, from: e.target.value })) }} /></label><label>Activity through<input type="date" value={dates.through} onChange={e => { setPage(1); setDates(v => ({ ...v, through: e.target.value })) }} /></label><button disabled={busy} onClick={() => { setEnabled(true); setRefresh(n => n + 1) }}>Load resident activity</button></div>
    {busy && <p role="status">Loading resident records…</p>}{error && <p role="alert">{error}</p>}
    {data && <><p>{data.definition}</p><details><summary>Authorized resident profile</summary><dl>{Object.entries(data.profile).map(([key, value]) => <div key={key}><dt>{key.replaceAll('_', ' ')}</dt><dd>{value ?? 'Not recorded'}</dd></div>)}</dl></details>
      <table><thead><tr><th>Date (UTC)</th><th>Recorded source / reference</th><th>Activity / state</th><th>Evidence basis</th></tr></thead><tbody>{data.activity.map(e => <tr key={`${e.source}:${e.reference}`}><td>{e.recorded_at}</td><td>{e.source} #{e.reference}</td><td>{e.label} · {e.state}</td><td>{e.basis}</td></tr>)}</tbody></table>
      {!data.activity.length && <p>No matching recorded activity in this period.</p>}<Pages page={page} setPage={setPage} pagination={data.pagination} busy={busy} />
      <TransactionRecords residentId={residentId} from={dates.from} through={dates.through} />
    </>}
  </section>
}
