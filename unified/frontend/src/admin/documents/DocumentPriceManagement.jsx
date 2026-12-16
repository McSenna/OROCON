import { useEffect, useRef, useState } from 'react'
import api from '../../api/axios.js'
import { documentCentavos } from './documentMoney.js'

const money = value => value == null ? 'Not configured' : `PHP ${(value / 100).toFixed(2)}`

/** Reused within Document Management and its existing finance view. */
export default function DocumentPriceManagement() {
  const [services, setServices] = useState([]), [permitted, setPermitted] = useState(false)
  const [type, setType] = useState(''), [price, setPrice] = useState('')
  const [message, setMessage] = useState(''), [busy, setBusy] = useState(false), [blocked, setBlocked] = useState(false)
  const mounted = useRef(true), flight = useRef(false), uncertain = useRef(false)
  const load = async () => {
    const response = await api.get('/services/fees')
    if (!Array.isArray(response.data?.data?.services)) throw Error('Price list unavailable.')
    if (mounted.current) { setServices(response.data.data.services); setPermitted(response.data.data.can_configure === true) }
  }
  useEffect(() => {
    mounted.current = true
    void load().catch(() => { if (mounted.current) setMessage('Prices unavailable. No price is assumed.') })
    return () => { mounted.current = false }
  }, [])
  const save = async event => {
    event.preventDefault()
    if (flight.current || uncertain.current || !permitted) return
    let amount
    try {
      amount = documentCentavos(price)
      if (!services.some(s => s.document_type === type)) throw Error('Choose a document to price.')
    } catch (error) { setMessage(error.message); return }
    flight.current = true; setBusy(true); setMessage('')
    try {
      await api.post('/admin/services/fees', { document_type: type, amount_centavos: amount, operation_id: crypto.randomUUID().replaceAll('-', '') })
      if (mounted.current) setMessage('Document price saved. Existing requests keep their saved prices.')
      await load()
    } catch (error) {
      if (!error.response || error.response.status >= 500) {
        uncertain.current = true
        if (mounted.current) { setBlocked(true); setMessage('Price save unconfirmed. Do not resubmit; reconcile the saved price first.') }
      } else if (mounted.current) setMessage(error.response.data?.message || 'Price was not saved.')
    } finally { flight.current = false; if (mounted.current) setBusy(false) }
  }
  return <section id="document-pricing" className="oc-workflow oc-section-card" aria-label="Document pricing">
    <div className="oc-section-heading"><div><h2>Document pricing</h2><p>Current prices</p></div><span className="oc-period-tag">Pay upon pickup</span></div>
    <p>Pay upon pickup at the Barangay Hall. Enter 0 for an approved free document. Saving a price never records a payment.</p>
    <p role="status">{message}</p>
    <div className="oc-table-scroll"><table><thead><tr><th>Document</th><th>Current price</th><th>Pricing status</th></tr></thead><tbody>{services.map(s => <tr key={s.document_type}><td>{s.document_type}</td><td>{money(s.fee?.amount_centavos)}</td><td><span className={`oc-state-badge oc-state-badge-${s.fee == null ? 'unconfigured' : s.fee.amount_centavos === 0 ? 'free' : 'priced'}`}>{s.fee == null ? 'Not set' : s.fee.amount_centavos === 0 ? 'Free' : 'Priced'}</span></td></tr>)}</tbody></table></div>
    {permitted ? <form className="oc-filter-grid" onSubmit={event => void save(event)}>
      <label>Document<select aria-label="Document service" required value={type} disabled={busy || blocked} onChange={event => {
        const selected = services.find(s => s.document_type === event.target.value)
        setType(event.target.value); setPrice(selected?.fee ? (selected.fee.amount_centavos / 100).toFixed(2) : '')
      }}><option value="">Choose service</option>{services.map(s => <option key={s.document_type}>{s.document_type}</option>)}</select></label>
      <label>Price in PHP<input aria-label="Price in PHP" inputMode="decimal" required value={price} disabled={busy || blocked} onChange={event => setPrice(event.target.value)} /></label>
      <div><button className="oc-btn-primary" disabled={busy || blocked}>Save document price</button></div>
    </form> : <p>Only administrators with document pricing permission may change prices.</p>}
  </section>
}
