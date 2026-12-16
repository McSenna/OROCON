import { useEffect, useRef, useState } from 'react'
import api from '../../api/axios.js'
import Modal from '../../components/Modal.jsx'
import { Alert } from '../../components/Alert.jsx'

const operation = () => crypto.randomUUID().replaceAll('-', '')
async function message(error) {
  let data = error?.response?.data
  if (data instanceof Blob && data.size <= 65536) { try { data = JSON.parse(await data.text()) } catch { data = null } }
  if (typeof data?.message !== 'string') return 'PDF operation unconfirmed. Reload the retained state before taking another action.'
  const missing = Array.isArray(data.data?.missing_fields) ? data.data.missing_fields.filter(v => typeof v === 'string') : []
  const field = typeof data.data?.layout_field === 'string' ? data.data.layout_field : ''
  return data.message + (missing.length ? ` Missing: ${missing.join(', ')}.` : '') + (field ? ` Layout field: ${field}.` : '')
}

/** Review-only fields. Identity corrections use the existing audited Masterlist. */
export default function DocumentPdfReview({ requestId, onClose }) {
  const [view, setView] = useState(null), [url, setUrl] = useState(''), [busy, setBusy] = useState(false)
  const [error, setError] = useState(''), [reason, setReason] = useState(''), [reviewed, setReviewed] = useState(false)
  const [previewed, setPreviewed] = useState(''), [refresh, setRefresh] = useState(false)
  const live = useRef(false), locked = useRef(false), blobUrl = useRef(''), abort = useRef(null)
  const release = () => { if (blobUrl.current) URL.revokeObjectURL(blobUrl.current); blobUrl.current = ''; setUrl(''); setPreviewed(''); setReviewed(false) }
  useEffect(() => {
    live.current = true; const controller = new AbortController(); abort.current = controller
    api.get('/admin/documents/pdf-review', { params: { request_id: requestId }, signal: controller.signal })
      .then(r => { if (live.current) setView(r.data.data) }).catch(async e => { const m = await message(e); if (live.current) setError(m) })
    return () => { live.current = false; controller.abort(); abort.current?.abort(); if (blobUrl.current) URL.revokeObjectURL(blobUrl.current) }
  }, [requestId])
  async function act(work) {
    if (locked.current) return
    locked.current = true; setBusy(true); setError('')
    const controller = new AbortController(); abort.current = controller
    try { await work(controller.signal) } catch (e) { const m = await message(e); if (live.current) setError(m) }
    finally { locked.current = false; if (live.current) setBusy(false) }
  }
  async function reload(signal) { const r = await api.get('/admin/documents/pdf-review', { params: { request_id: requestId }, signal }); if (live.current) { release(); setView(r.data.data) } }
  async function loadPdf(artifact, signal) {
    const r = await api.get('/admin/documents/pdf-file', { params: { request_id: requestId, artifact_id: artifact.artifact_id }, responseType: 'blob', signal })
    if (!(r.data instanceof Blob) || r.data.size > 2097152 || await r.data.slice(0, 5).text() !== '%PDF-') throw Error('Invalid PDF response')
    if (!live.current || signal.aborted) return
    release(); blobUrl.current = URL.createObjectURL(r.data); setUrl(blobUrl.current); setPreviewed(artifact.artifact_id)
  }
  const artifact = view?.artifact, approved = artifact?.state === 'approved'
  const generate = () => act(async signal => {
    const r = await api.post('/admin/documents/pdf-generate', { request_id: requestId, expected_artifact_id: artifact?.artifact_id ?? null, operation_id: operation(), refresh_authoritative: refresh, correction_reason: refresh ? reason : '' }, { signal })
    if (!live.current) return
    setView(v => ({ ...v, artifact: r.data.data })); await loadPdf(r.data.data, signal)
  })
  const decide = decision => act(async signal => {
    await api.post('/admin/documents/pdf-decision', { request_id: requestId, artifact_id: artifact.artifact_id, pdf_sha256: artifact.pdf_sha256, decision, reason, operation_id: operation() }, { signal })
    await reload(signal); setReason('')
  })
  const output = kind => {
    if (locked.current) return
    const popup = kind === 'print' ? window.open('', '_blank') : null
    if (kind === 'print' && !popup) { setError('The PDF window was blocked. Allow this requested window or use Download approved PDF.'); return }
    if (popup) popup.opener = null
    void act(async signal => {
      try {
        const r = await api.post('/admin/documents/pdf-output', { request_id: requestId, artifact_id: artifact.artifact_id, pdf_sha256: artifact.pdf_sha256, kind, operation_id: operation() }, { responseType: 'blob', signal })
        if (!(r.data instanceof Blob) || await r.data.slice(0, 5).text() !== '%PDF-') throw Error('Invalid retained PDF')
        const digest = [...new Uint8Array(await crypto.subtle.digest('SHA-256', await r.data.arrayBuffer()))].map(v => v.toString(16).padStart(2, '0')).join('')
        if (digest !== artifact.pdf_sha256) throw Error('Retained PDF digest changed')
        if (!live.current || signal.aborted) { popup?.close(); return }
        release(); blobUrl.current = URL.createObjectURL(r.data); setUrl(blobUrl.current); setPreviewed(artifact.artifact_id)
        if (popup) popup.location.replace(blobUrl.current)
        else { const link = document.createElement('a'); link.href = blobUrl.current; link.download = `${artifact.reference}.pdf`; link.click() }
      } catch (e) { popup?.close(); throw e }
    })
  }
  return <Modal open title="Review populated document" subtitle="Review retained information and PDF before authorizing printing." onClose={onClose} wide>
    {error && <Alert tone="error">{error}</Alert>}
    {!view && !error && <p role="status">Loading retained document…</p>}
    {view && <>
      <div className="flex flex-wrap items-center gap-3"><strong>{artifact?.reference || `Request #${requestId}`}</strong><span className="oc-badge">{artifact?.state || 'Not generated'}</span>{artifact && <span>Issue date: {artifact.issue_date} · A4 · Revision {artifact.revision}</span>}</div>
      <p className="my-3 text-sm">Resident details are populated from retained verified records. Correct source information through the <a className="underline" href="/residents">audited Resident Masterlist</a>. This screen does not edit identity fields.</p>
      {artifact && <dl className="grid grid-cols-1 gap-3 rounded-lg border bg-slate-50 p-3 text-sm sm:grid-cols-2" aria-label="Populated document information">{Object.entries(artifact.fields).filter(([k]) => !['masterlist_status', 'verification_status', 'document_request_id'].includes(k)).map(([k, v]) => <div key={k}><dt className="font-semibold">{k.replaceAll('_', ' ')}</dt><dd className="break-words">{v ?? 'Not recorded'}</dd></div>)}</dl>}
      <div className="my-3 flex flex-wrap gap-2">
        {artifact && <button className="oc-btn-secondary" disabled={busy} onClick={() => void act(signal => loadPdf(artifact, signal))}>Review actual PDF</button>}
        {!approved && <button className="oc-btn-secondary" disabled={busy || (refresh && reason.trim().length < 10)} onClick={generate}>{artifact ? 'Generate replacement draft' : 'Generate populated draft'}</button>}
        <button className="oc-btn-secondary" disabled={busy} onClick={() => void act(reload)}>Reload retained state</button>
      </div>
      {url && <div className="h-[65vh] rounded-lg border bg-slate-100 p-2"><object data={url} type="application/pdf" aria-label="Actual retained document PDF" className="h-full w-full"><a href={url} target="_blank" rel="noreferrer">Open actual PDF</a></object></div>}
      {!approved && <>
        <p className="mt-3 text-sm">Draft copies are marked NOT FOR ISSUANCE. Service eligibility approval and final PDF content review are separate.</p>
        <label className="my-3 flex items-start gap-2"><input type="checkbox" checked={refresh} disabled={busy} onChange={e => setRefresh(e.target.checked)} /><span>Use corrected authoritative resident information in a new draft (assigned correction permission required).</span></label>
        <label className="block text-sm font-medium">Review or correction reason<textarea className="oc-input mt-1" value={reason} maxLength={1000} disabled={busy} onChange={e => setReason(e.target.value)} /></label>
        <label className="my-3 flex items-start gap-2"><input type="checkbox" checked={reviewed} disabled={busy || !artifact || previewed !== artifact.artifact_id} onChange={e => setReviewed(e.target.checked)} /><span>I reviewed this exact PDF and verified its populated information.</span></label>
        <div className="flex flex-wrap gap-2"><button className="oc-btn-primary" disabled={busy || !artifact || !reviewed || !reason.trim() || previewed !== artifact.artifact_id} onClick={() => decide('approve')}>Approve PDF content</button><button className="oc-btn-secondary" disabled={busy || !artifact || !reason.trim()} onClick={() => decide('reject')}>Reject draft PDF</button></div>
      </>}
      {approved && <div className="mt-3 flex flex-wrap gap-2"><button className="oc-btn-primary" disabled={busy} onClick={() => output('print')}>Print approved PDF</button><button className="oc-btn-secondary" disabled={busy} onClick={() => output('download')}>Download approved PDF</button></div>}
      <p className="mt-3 text-xs text-slate-600">Opening the PDF print viewer records a print request. Physical printing is not confirmed by the application.</p>
    </>}
  </Modal>
}
