/**
 * OroConnect — OCR scan details modal (admin).
 *
 * Opened from OCR Analytics → Recent scans → View. Data comes from a live
 * `GET /ocr/detail/{id}` request per scan (fields: id, user_id, id_type,
 * extracted_name/address/birthdate/id_number, confidence [high|medium|low],
 * raw_text, processing_time_ms, status, created_at).
 *
 * Honesty notes:
 * - Confidence is categorical (same thresholds as the analytics page:
 *   high = 4/4 fields, medium = 2-3, low = fewer than 2). No numeric
 *   percentage exists in the API, so none is shown.
 * - The detail endpoint does not return `image_path`, so the Scanned Image
 *   card shows a clean fallback. If a future response includes `image_path`,
 *   the viewer below renders it automatically (relative backend path resolved
 *   against the API host) with zoom/Fit/fullscreen + same-URL download.
 * - Previous/Next navigation walks the already-loaded table order passed in
 *   via `scanIds`; no extra analytics refetch, page state preserved.
 */
import { useEffect, useMemo, useRef, useState } from 'react'
import {
  FiCalendar,
  FiCheck,
  FiCheckCircle,
  FiChevronDown,
  FiChevronLeft,
  FiChevronRight,
  FiClock,
  FiCopy,
  FiCreditCard,
  FiDownload,
  FiFileText,
  FiHome,
  FiImage,
  FiMaximize2,
  FiMinus,
  FiPlus,
  FiSettings,
  FiUser,
  FiX,
  FiXCircle,
} from 'react-icons/fi'
import { HiOutlineIdentification } from 'react-icons/hi2'
import api from '../../api/axios.js'
import { resolveOcrImageUrl } from './ocrImageUrl.js'

/** Display-only friendly labels; underlying values are never changed. */
const ID_TYPE_LABELS = {
  national_id: 'National ID',
  postal_id: 'Postal ID',
  drivers_license: "Driver's License",
}

const CONF_HINT = { high: 'all 4 fields', medium: '2–3 fields', low: 'fewer than 2' }

function friendlyIdType(t) {
  const k = String(t || '').toLowerCase()
  return ID_TYPE_LABELS[k] ?? (t || '—')
}

function fmtDateTime(iso) {
  if (!iso) return { date: '—', time: '' }
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return { date: '—', time: '' }
  return {
    date: d.toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' }),
    time: d.toLocaleTimeString('en-PH', { hour: 'numeric', minute: '2-digit' }),
  }
}

function fmtFull(iso) {
  if (!iso) return '—'
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return '—'
  return new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeStyle: 'short' }).format(d)
}

function prettyJson(obj) {
  try {
    return JSON.stringify(obj, null, 2)
  } catch {
    return String(obj)
  }
}

async function copyText(text, isCurrent) {
  if (!isCurrent()) return false
  try {
    await navigator.clipboard.writeText(text)
    return isCurrent()
  } catch {
    if (!isCurrent()) return false
    try {
      const ta = document.createElement('textarea')
      ta.value = text
      ta.style.position = 'fixed'
      ta.style.opacity = '0'
      document.body.appendChild(ta)
      ta.select()
      document.execCommand('copy')
      document.body.removeChild(ta)
      return true
    } catch {
      return false
    }
  }
}

/** Render one pretty-printed JSON line with light syntax coloring (React nodes, no HTML injection). */
function JsonLine({ line }) {
  const m = /^(\s*)("(?:[^"\\]|\\.)*")(\s*:\s*)?(.*)$/.exec(line)
  if (!m) return <span className="text-slate-300">{line || ' '}</span>
  const [, indent, key, colon, rest] = m
  let restNode = null
  if (rest !== '') {
    const rm = /^("(?:[^"\\]|\\.)*")?(.*)$/.exec(rest)
    const [, str, tail] = rm
    if (str) {
      restNode = (
        <>
          <span className="text-[#F2DD94]">{str}</span>
          <JsonTail tail={tail} />
        </>
      )
    } else {
      restNode = <JsonTail tail={rest} />
    }
  }
  return (
    <span>
      <span className="text-slate-300">{indent}</span>
      <span className="text-[#9CE8B7]">{key}</span>
      {colon ? <span className="text-slate-400">{colon}</span> : null}
      {restNode}
    </span>
  )
}

function JsonTail({ tail }) {
  const t = String(tail || '')
  if (/^\s*(null)\s*([,}]*)\s*$/.test(t)) {
    const m = /^(\s*)(null)(\s*)([,}]*)\s*$/.exec(t)
    return (
      <span>
        <span className="text-slate-300">{m[1]}</span>
        <span className="text-[#F87171]">null</span>
        <span className="text-slate-300">{m[3]}</span>
        <span className="text-slate-400">{m[4]}</span>
      </span>
    )
  }
  const m = /^(\s*)(-?\d[\d.]*|true|false)(\s*)([,}]*)\s*$/.exec(t)
  if (m) {
    return (
      <span>
        <span className="text-slate-300">{m[1]}</span>
        <span className="text-[#93C5FD]">{m[2]}</span>
        <span className="text-slate-300">{m[3]}</span>
        <span className="text-slate-400">{m[4]}</span>
      </span>
    )
  }
  return <span className="text-slate-400">{t}</span>
}

function IconTile({ tone, children }) {
  const tones = {
    purple: 'bg-violet-100 text-violet-700',
    blue: 'bg-blue-100 text-blue-600',
    gold: 'bg-amber-100 text-amber-600',
    green: 'bg-green-100 text-green-600',
    slate: 'bg-slate-100 text-slate-500',
  }
  return (
    <span className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-lg ${tones[tone] ?? tones.blue}`} aria-hidden>
      {children}
    </span>
  )
}

export default function OcrDetailModal(props) {
  if (!props.open || !props.scanId) return null
  return <OcrDetailSession key={String(props.scanId)} {...props} />
}

function OcrDetailSession({ scanId, open, onClose, scanIds = [], onNavigate }) {
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [retryKey, setRetryKey] = useState(0)
  const [row, setRow] = useState(null)
  const [copiedRaw, setCopiedRaw] = useState(false)
  const [copiedJson, setCopiedJson] = useState(false)
  const [metaOpen, setMetaOpen] = useState(false)
  const [zoom, setZoom] = useState(1)
  const [imgError, setImgError] = useState(false)
  const [expanded, setExpanded] = useState(false)
  const closeRef = useRef(null)
  const copyTimer = useRef(null)
  const active = useRef(false)

  useEffect(() => {
    let mounted = true
    const controller = new AbortController()
    async function load() {
      try {
        const res = await api.get(`/ocr/detail/${scanId}`, { signal: controller.signal })
        if (!mounted) return
        if (!res.data?.success) throw new Error(res.data?.message || 'Could not load scan.')
        const scan = res.data?.data?.scan ?? null
        if (scan && String(scan.id) !== String(scanId)) throw new Error('Scan response did not match the selected record.')
        setRow(scan)
      } catch (e) {
        if (mounted) setError(e.response?.data?.message || e.message || 'Failed to load.')
      } finally {
        if (mounted) setLoading(false)
      }
    }
    load()
    return () => {
      mounted = false
      controller.abort()
    }
  }, [scanId, retryKey])

  // Lock background scroll + focus management + Escape to close.
  useEffect(() => {
    if (!open) return undefined
    const prev = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    const t = window.setTimeout(() => closeRef.current?.focus(), 60)
    const onKey = (e) => {
      if (e.key === 'Escape') onClose?.()
    }
    document.addEventListener('keydown', onKey)
    return () => {
      document.body.style.overflow = prev
      document.removeEventListener('keydown', onKey)
      window.clearTimeout(t)
    }
  }, [open, onClose])

  useEffect(() => {
    active.current = true
    return () => {
      active.current = false
      if (copyTimer.current) window.clearTimeout(copyTimer.current)
    }
  }, [])

  const ids = useMemo(() => (Array.isArray(scanIds) ? scanIds.filter((x) => x != null) : []), [scanIds])
  const idx = ids.findIndex((x) => Number(x) === Number(scanId))
  const canNav = typeof onNavigate === 'function' && idx >= 0 && ids.length > 1
  const prevId = canNav && idx > 0 ? ids[idx - 1] : null
  const nextId = canNav && idx >= 0 && idx < ids.length - 1 ? ids[idx + 1] : null

  const jsonObj = useMemo(() => {
    if (!row) return null
    // Real detail fields only; raw_text is displayed in its own section.
    return {
      id: row.id,
      user_id: row.user_id,
      id_type: row.id_type,
      confidence: row.confidence,
      status: row.status,
      processing_time_ms: row.processing_time_ms,
      created_at: row.created_at,
      extracted_data: {
        name: row.extracted_name ?? null,
        address: row.extracted_address ?? null,
        birthdate: row.extracted_birthdate ?? null,
        id_number: row.extracted_id_number ?? null,
      },
    }
  }, [row])
  const jsonText = useMemo(() => (jsonObj ? prettyJson(jsonObj) : ''), [jsonObj])
  const jsonLines = useMemo(() => jsonText.split('\n'), [jsonText])

  const rawText = String(row?.raw_text ?? '')
  const when = fmtDateTime(row?.created_at)
  const isSuccess = String(row?.status || '').toLowerCase() === 'success'
  const confKey = String(row?.confidence || 'low').toLowerCase()

  // Image: only when the API actually returns an image path (currently it does not).
  const imageUrl = useMemo(() => {
    return resolveOcrImageUrl(row?.image_path, api.defaults.baseURL)
  }, [row])

  const extracted = useMemo(
    () => [
      { key: 'name', label: 'FULL NAME', value: row?.extracted_name || '', icon: <FiUser className="h-4 w-4" />, tone: 'blue' },
      { key: 'address', label: 'ADDRESS', value: row?.extracted_address || '', icon: <FiHome className="h-4 w-4" />, tone: 'green' },
      { key: 'birthdate', label: 'BIRTHDATE', value: row?.extracted_birthdate || '', icon: <FiCalendar className="h-4 w-4" />, tone: 'blue' },
      { key: 'id_number', label: 'ID NUMBER', value: row?.extracted_id_number || '', icon: <HiOutlineIdentification className="h-4 w-4" />, tone: 'gold' },
    ],
    [row],
  )
  const fieldsFound = extracted.filter((f) => String(f.value || '').trim() !== '').length

  const flashCopied = (which) => {
    if (which === 'raw') {
      setCopiedRaw(true)
      setCopiedJson(false)
    } else {
      setCopiedJson(true)
      setCopiedRaw(false)
    }
    if (copyTimer.current) window.clearTimeout(copyTimer.current)
    copyTimer.current = window.setTimeout(() => {
      setCopiedRaw(false)
      setCopiedJson(false)
    }, 2000)
  }

  if (!open) return null

  const zoomPct = Math.round(zoom * 100)
  const zoomClamp = (z) => Math.min(3, Math.max(0.5, Math.round(z * 100) / 100))

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-6" role="dialog" aria-modal="true" aria-labelledby="ocr-detail-title">
      <button type="button" className="absolute inset-0 bg-navy-950/60" aria-label="Close" onClick={onClose} />
      <div className="relative z-10 flex max-h-[90vh] w-full max-w-[1120px] flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">
        {/* Header */}
        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-4 py-3 sm:px-6">
          <div className="flex min-w-0 items-center gap-3">
            <IconTile tone="purple">
              <HiOutlineIdentification className="h-5 w-5" />
            </IconTile>
            <div className="min-w-0">
              <h2 id="ocr-detail-title" className="text-lg font-bold leading-tight text-navy-900">
                OCR Scan Details
              </h2>
              <p className="truncate text-xs text-slate-500">
                Scan #{scanId ?? '—'} • Identity Document Inspection{row?.id_type ? ` • ${friendlyIdType(row.id_type)}` : ''}
              </p>
            </div>
          </div>
          <div className="flex items-center gap-2">
            {row && !loading && !error ? (
              <span
                className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold ${
                  isSuccess ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-600'
                }`}
              >
                {isSuccess ? <FiCheckCircle className="h-3.5 w-3.5" aria-hidden /> : <FiXCircle className="h-3.5 w-3.5" aria-hidden />}
                {isSuccess ? 'Success' : 'Failed'}
              </span>
            ) : null}
            <button
              type="button"
              onClick={() => prevId != null && onNavigate(prevId)}
              disabled={prevId == null}
              aria-label="Previous scan"
              className="rounded-lg border border-slate-200 p-2 text-slate-500 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
            >
              <FiChevronLeft className="h-4 w-4" aria-hidden />
            </button>
            <button
              type="button"
              onClick={() => nextId != null && onNavigate(nextId)}
              disabled={nextId == null}
              aria-label="Next scan"
              className="rounded-lg border border-slate-200 p-2 text-slate-500 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
            >
              <FiChevronRight className="h-4 w-4" aria-hidden />
            </button>
            <button
              ref={closeRef}
              type="button"
              onClick={onClose}
              aria-label="Close details"
              className="rounded-lg p-2 text-slate-500 transition hover:bg-slate-100"
            >
              <FiX className="h-5 w-5" aria-hidden />
            </button>
          </div>
        </div>

        {/* Body */}
        <div className="min-h-0 flex-1 overflow-y-auto bg-slate-50/60 px-4 py-4 sm:px-6">
          {loading ? (
            <div className="grid animate-pulse gap-4 lg:grid-cols-5" aria-label="Loading scan details">
              <div className="space-y-4 lg:col-span-3">
                <div className="h-24 rounded-xl bg-white" />
                <div className="h-56 rounded-xl bg-white" />
                <div className="h-40 rounded-xl bg-white" />
              </div>
              <div className="space-y-4 lg:col-span-2">
                <div className="h-64 rounded-xl bg-white" />
                <div className="h-56 rounded-xl bg-white" />
              </div>
            </div>
          ) : error ? (
            <div className="rounded-xl border border-red-200 bg-red-50 px-4 py-6 text-center">
              <p className="text-sm font-semibold text-red-700">Failed to load scan details.</p>
              <p className="mt-1 text-xs text-red-600/80">{error}</p>
              <button
                type="button"
                onClick={() => {
                  setLoading(true)
                  setError('')
                  setRow(null)
                  setRetryKey((k) => k + 1)
                }}
                className="oc-btn-secondary mt-3 px-4 py-2 text-sm"
              >
                Retry
              </button>
            </div>
          ) : !row ? (
            <p className="rounded-xl bg-white py-10 text-center text-sm text-slate-400">Scan not found.</p>
          ) : (
            <div className="grid items-start gap-4 lg:grid-cols-5">
              {/* Left column */}
              <div className="min-w-0 space-y-4 lg:col-span-3">
                {/* Summary metrics */}
                <div className="grid grid-cols-2 divide-slate-100 rounded-xl border border-slate-100 bg-white p-4 sm:grid-cols-4 sm:divide-x">
                  <div className="px-2 py-1">
                    <IconTile tone="blue">
                      <FiCreditCard className="h-4 w-4" />
                    </IconTile>
                    <p className="mt-2 text-[11px] text-slate-500">ID Type</p>
                    <p className="text-sm font-bold text-navy-900">{friendlyIdType(row.id_type)}</p>
                  </div>
                  <div className="px-2 py-1 sm:pl-4">
                    <IconTile tone="gold">
                      <FiClock className="h-4 w-4" />
                    </IconTile>
                    <p className="mt-2 text-[11px] text-slate-500">Confidence</p>
                    <p className="text-sm font-bold capitalize text-navy-900">{confKey}</p>
                    <p className="text-[11px] text-slate-400">{CONF_HINT[confKey] ?? ''}</p>
                  </div>
                  <div className="px-2 py-1 sm:pl-4">
                    <IconTile tone="purple">
                      <FiClock className="h-4 w-4" />
                    </IconTile>
                    <p className="mt-2 text-[11px] text-slate-500">Processing Time</p>
                    <p className="text-sm font-bold tabular-nums text-navy-900">
                      {row.processing_time_ms != null ? `${row.processing_time_ms} ms` : '—'}
                    </p>
                  </div>
                  <div className="px-2 py-1 sm:pl-4">
                    <p className="text-[11px] text-slate-500">Scanned On</p>
                    <p className="mt-1 flex items-center gap-1.5 text-sm font-bold text-navy-900">
                      <FiCalendar className="h-4 w-4 text-blue-500" aria-hidden />
                      {when.date}
                    </p>
                    <p className="text-[11px] tabular-nums text-slate-400">{when.time}</p>
                  </div>
                </div>

                {/* Extracted information */}
                <section className="rounded-xl border border-slate-100 bg-white p-4">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex items-center gap-2.5">
                      <IconTile tone="blue">
                        <FiFileText className="h-4 w-4" />
                      </IconTile>
                      <div>
                        <h3 className="text-sm font-bold text-navy-900">Extracted Information</h3>
                        <p className="text-xs text-slate-500">Information detected from the ID.</p>
                      </div>
                    </div>
                    <span
                      className={`inline-flex items-center gap-1 rounded-md px-2.5 py-1 text-xs font-semibold ${
                        fieldsFound > 0 ? 'bg-green-100 text-green-700' : 'bg-amber-100 text-amber-800'
                      }`}
                    >
                      {fieldsFound > 0 ? (
                        <>
                          <FiCheck className="h-3.5 w-3.5" aria-hidden /> Fields Extracted
                        </>
                      ) : (
                        'No Fields Detected'
                      )}
                    </span>
                  </div>
                  <ul className="mt-3 space-y-2">
                    {extracted.map((f) => (
                      <li key={f.key} className="flex items-center gap-3 rounded-lg border border-slate-100 px-3 py-2.5">
                        <IconTile tone={f.tone}>{f.icon}</IconTile>
                        <span className="w-24 shrink-0 text-[11px] font-semibold tracking-wide text-slate-500">{f.label}</span>
                        <span className="min-w-0 flex-1 truncate text-[13px] text-navy-800" title={String(f.value || '—')}>
                          {String(f.value || '').trim() !== '' ? f.value : <span className="text-slate-300">—</span>}
                        </span>
                      </li>
                    ))}
                  </ul>
                </section>

                {/* Raw OCR text */}
                <section className="rounded-xl border border-slate-100 bg-white p-4">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex items-center gap-2.5">
                      <IconTile tone="blue">
                        <FiFileText className="h-4 w-4" />
                      </IconTile>
                      <div>
                        <h3 className="text-sm font-bold text-navy-900">Raw OCR Text</h3>
                        <p className="text-xs text-slate-500">Unprocessed text extracted from the image.</p>
                      </div>
                    </div>
                    <button
                      type="button"
                      onClick={async () => {
                        if (!rawText) return
                        if (await copyText(rawText, () => active.current)) flashCopied('raw')
                      }}
                      disabled={!rawText}
                      className="oc-btn-secondary inline-flex items-center gap-1.5 px-3 py-1.5 text-xs disabled:opacity-50"
                    >
                      {copiedRaw ? <FiCheck className="h-3.5 w-3.5 text-green-600" aria-hidden /> : <FiCopy className="h-3.5 w-3.5" aria-hidden />}
                      {copiedRaw ? 'Copied' : 'Copy'}
                    </button>
                  </div>
                  <pre className="mt-3 max-h-44 overflow-auto whitespace-pre-wrap rounded-lg bg-slate-100 p-3 font-mono text-xs leading-relaxed text-slate-600">
                    {rawText || '(no raw text stored)'}
                  </pre>
                </section>

                {/* Processing metadata */}
                <section className="overflow-hidden rounded-xl border border-slate-100 bg-white">
                  <button
                    type="button"
                    onClick={() => setMetaOpen((v) => !v)}
                    aria-expanded={metaOpen}
                    className="flex w-full items-center gap-2.5 p-4 text-left transition hover:bg-slate-50"
                  >
                    <IconTile tone="blue">
                      <FiSettings className="h-4 w-4" />
                    </IconTile>
                    <span className="min-w-0 flex-1">
                      <span className="block text-sm font-bold text-navy-900">Processing Metadata</span>
                      <span className="block text-xs text-slate-500">Technical details about the scan.</span>
                    </span>
                    <FiChevronDown className={`h-4 w-4 shrink-0 text-slate-400 transition-transform ${metaOpen ? 'rotate-180' : ''}`} aria-hidden />
                  </button>
                  {metaOpen ? (
                    <dl className="grid grid-cols-1 gap-x-6 gap-y-2 border-t border-slate-100 px-4 py-3 text-[13px] sm:grid-cols-2">
                      {[
                        ['Scan ID', String(row.id ?? '—')],
                        ['Resident ref', row.user_id != null ? `User #${row.user_id}` : '—'],
                        ['ID type (raw)', String(row.id_type || '—')],
                        ['Confidence', confKey],
                        ['Processing', row.processing_time_ms != null ? `${row.processing_time_ms} ms` : '—'],
                        ['Status', String(row.status || '—')],
                        ['Created', fmtFull(row.created_at)],
                      ].map(([k, v]) => (
                        <div key={k} className="flex items-baseline justify-between gap-3 border-b border-dashed border-slate-100 py-1.5 last:border-0">
                          <dt className="shrink-0 text-slate-500">{k}</dt>
                          <dd className="truncate font-medium tabular-nums text-navy-800" title={String(v)}>
                            {v}
                          </dd>
                        </div>
                      ))}
                    </dl>
                  ) : null}
                </section>
              </div>

              {/* Right column */}
              <div className="min-w-0 space-y-4 lg:col-span-2">
                {/* Scanned image */}
                <section className="rounded-xl border border-slate-100 bg-white p-4">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex items-center gap-2.5">
                      <IconTile tone="blue">
                        <FiImage className="h-4 w-4" />
                      </IconTile>
                      <div>
                        <h3 className="text-sm font-bold text-navy-900">Scanned Image</h3>
                        <p className="text-xs text-slate-500">The uploaded image used for OCR.</p>
                      </div>
                    </div>
                    {imageUrl && !imgError ? (
                      <a
                        href={imageUrl}
                        download
                        target="_blank"
                        rel="noreferrer"
                        className="oc-btn-secondary inline-flex items-center gap-1.5 px-3 py-1.5 text-xs"
                      >
                        <FiDownload className="h-3.5 w-3.5" aria-hidden /> Download
                      </a>
                    ) : null}
                  </div>
                  {imageUrl && !imgError ? (
                    <>
                      <div className="mt-3 flex items-center justify-center overflow-hidden rounded-lg bg-navy-900" style={{ minHeight: 220 }}>
                        <img
                          src={imageUrl}
                          alt={`Scanned ${friendlyIdType(row.id_type)} for scan #${row.id}`}
                          className="max-h-[320px] w-auto max-w-full object-contain transition-transform"
                          style={{ transform: `scale(${zoom})` }}
                          onError={() => setImgError(true)}
                        />
                      </div>
                      <div className="mt-3 flex flex-wrap items-center justify-center gap-2">
                        <button
                          type="button"
                          onClick={() => setZoom((z) => zoomClamp(z - 0.25))}
                          disabled={zoom <= 0.5}
                          aria-label="Zoom out"
                          className="rounded-lg border border-slate-200 p-2 text-slate-600 transition hover:bg-slate-50 disabled:opacity-40"
                        >
                          <FiMinus className="h-4 w-4" aria-hidden />
                        </button>
                        <span className="w-14 text-center text-xs font-semibold tabular-nums text-slate-600">{zoomPct}%</span>
                        <button
                          type="button"
                          onClick={() => setZoom((z) => zoomClamp(z + 0.25))}
                          disabled={zoom >= 3}
                          aria-label="Zoom in"
                          className="rounded-lg border border-slate-200 p-2 text-slate-600 transition hover:bg-slate-50 disabled:opacity-40"
                        >
                          <FiPlus className="h-4 w-4" aria-hidden />
                        </button>
                        <button
                          type="button"
                          onClick={() => setZoom(1)}
                          className="oc-btn-secondary px-4 py-1.5 text-xs"
                        >
                          Fit
                        </button>
                        <button
                          type="button"
                          onClick={() => setExpanded(true)}
                          aria-label="Expand image viewer"
                          className="oc-btn-secondary p-2 text-xs"
                        >
                          <FiMaximize2 className="h-4 w-4" aria-hidden />
                        </button>
                      </div>
                    </>
                  ) : (
                    <div className="mt-3 rounded-lg bg-slate-50 px-4 py-10 text-center">
                      <FiImage className="mx-auto h-8 w-8 text-slate-300" aria-hidden />
                      <p className="mt-2 text-sm font-medium text-slate-500">No scan image available</p>
                      <p className="mt-1 text-xs text-slate-400">This record has no stored image exposed by the OCR detail API.</p>
                    </div>
                  )}
                </section>

                {/* Formatted JSON */}
                <section className="rounded-xl border border-slate-100 bg-white p-4">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex items-center gap-2.5">
                      <IconTile tone="blue">
                        <FiFileText className="h-4 w-4" />
                      </IconTile>
                      <div>
                        <h3 className="text-sm font-bold text-navy-900">Formatted JSON</h3>
                        <p className="text-xs text-slate-500">Structured output from the OCR engine.</p>
                      </div>
                    </div>
                    <button
                      type="button"
                      onClick={async () => {
                        if (!jsonText) return
                        if (await copyText(jsonText, () => active.current)) flashCopied('json')
                      }}
                      className="oc-btn-secondary inline-flex items-center gap-1.5 px-3 py-1.5 text-xs"
                    >
                      {copiedJson ? <FiCheck className="h-3.5 w-3.5 text-green-600" aria-hidden /> : <FiCopy className="h-3.5 w-3.5" aria-hidden />}
                      {copiedJson ? 'Copied' : 'Copy JSON'}
                    </button>
                  </div>
                  <div className="mt-3 overflow-auto rounded-lg bg-navy-900 p-3 font-mono text-[11px] leading-relaxed" style={{ maxHeight: 320 }}>
                    <code className="block min-w-max">
                      {jsonLines.map((line, i) => (
                        <span key={i} className="flex">
                          <span className="w-7 shrink-0 select-none pr-3 text-right text-slate-500">{i + 1}</span>
                          <span className="whitespace-pre">
                            <JsonLine line={line} />
                          </span>
                        </span>
                      ))}
                    </code>
                  </div>
                </section>
              </div>
            </div>
          )}
        </div>

        {/* Footer */}
        <div className="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 bg-white px-4 py-3 sm:px-6">
          <button
            type="button"
            onClick={() => prevId != null && onNavigate(prevId)}
            disabled={prevId == null}
            className="oc-btn-secondary inline-flex items-center gap-1.5 px-4 py-2 text-sm disabled:opacity-40"
          >
            <FiChevronLeft className="h-4 w-4" aria-hidden /> Previous Scan
          </button>
          <div className="flex flex-wrap items-center gap-2">
            <button
              type="button"
              onClick={() => nextId != null && onNavigate(nextId)}
              disabled={nextId == null}
              className="oc-btn-secondary inline-flex items-center gap-1.5 px-4 py-2 text-sm disabled:opacity-40"
            >
              Next Scan <FiChevronRight className="h-4 w-4" aria-hidden />
            </button>
            <button
              type="button"
              onClick={onClose}
              className="rounded-lg bg-blue-600 px-6 py-2 text-sm font-semibold text-white transition hover:bg-blue-700"
            >
              Close
            </button>
          </div>
        </div>
      </div>

      {/* Expanded image overlay (viewer only, no data change) */}
      {expanded && imageUrl && !imgError ? (
        <div className="absolute inset-0 z-20 flex flex-col items-center justify-center gap-3 rounded-2xl bg-navy-950/95 p-6" role="dialog" aria-modal="true" aria-label="Expanded scan image">
          <img
            src={imageUrl}
            alt={`Scanned ${friendlyIdType(row?.id_type)} for scan #${row?.id}`}
            className="max-h-full max-w-full rounded-lg object-contain"
            onError={() => {
              setImgError(true)
              setExpanded(false)
            }}
          />
          <button
            type="button"
            onClick={() => setExpanded(false)}
            className="rounded-lg bg-white px-5 py-2 text-sm font-semibold text-navy-900"
            autoFocus
          >
            Close viewer
          </button>
        </div>
      ) : null}
    </div>
  )
}
