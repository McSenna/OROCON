/**
 * OroConnect — notification history table (email/SMS audit + retry).
 * Light-workspace styling to match the Notifications reference.
 *
 * Real backend fields only: id, type, recipient, template_type, message,
 * user_name/user_email, retry_count/max_retries, chain_child_count,
 * provider (derived from type: email → SMTP, sms → TextBee),
 * status, retry_of_id, created_at.
 */
import { useEffect, useRef, useState } from 'react'
import { FiEye, FiMail, FiMessageSquare, FiMoreVertical, FiRotateCcw } from 'react-icons/fi'
import EmptyState from '../../components/EmptyState.jsx'
import StatusBadge from '../../components/StatusBadge.jsx'

function providerFor(row) {
  const t = String(row?.type ?? '').toLowerCase()
  if (t === 'email') return 'SMTP'
  if (t === 'sms') return 'TextBee'
  return '—'
}

function truncate(str, max = 96) {
  if (str == null) return ''
  const s = String(str)
  return s.length <= max ? s : `${s.slice(0, max)}…`
}

function fmtWhen(iso) {
  if (!iso) return '—'
  const d = new Date(String(iso).includes('T') ? iso : `${String(iso).replace(' ', 'T')}`)
  if (Number.isNaN(d.getTime())) return '—'
  return new Intl.DateTimeFormat('en-PH', {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
  }).format(d)
}

function statusTone(status) {
  const s = String(status ?? '').toLowerCase().trim()
  if (s === 'success' || s === 'delivered') return 'green'
  if (s === 'failed') return 'red'
  if (s === 'pending' || s === 'queued') return 'amber'
  if (s === 'retrying' || s === 'processing') return 'blue'
  return 'slate'
}

function TypeBadge({ type }) {
  const t = String(type ?? '').toLowerCase()
  if (t === 'sms') {
    return (
      <span className="inline-flex items-center gap-1 whitespace-nowrap rounded-md bg-green-50 px-2 py-1 text-xs font-semibold text-green-700 ring-1 ring-inset ring-green-200">
        <FiMessageSquare className="h-3.5 w-3.5" aria-hidden />
        SMS
      </span>
    )
  }
  return (
    <span className="inline-flex items-center gap-1 whitespace-nowrap rounded-md bg-blue-50 px-2 py-1 text-xs font-semibold text-blue-700 ring-1 ring-inset ring-blue-200">
      <FiMail className="h-3.5 w-3.5" aria-hidden />
      Email
    </span>
  )
}

function RowMenu({ onView, onCopyRecipient }) {
  const [open, setOpen] = useState(false)
  const ref = useRef(null)

  useEffect(() => {
    if (!open) return undefined
    const onDoc = (e) => {
      if (ref.current && !ref.current.contains(e.target)) setOpen(false)
    }
    document.addEventListener('mousedown', onDoc)
    return () => document.removeEventListener('mousedown', onDoc)
  }, [open ])

  return (
    <div ref={ref} className="relative inline-block">
      <button
        type="button"
        aria-label="More actions"
        aria-haspopup="menu"
        aria-expanded={open}
        onClick={(e) => {
          e.stopPropagation()
          setOpen((v) => !v)
        }}
        className="inline-flex rounded-md p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-navy-800"
      >
        <FiMoreVertical className="h-4 w-4" />
      </button>
      {open ? (
        <div
          role="menu"
          className="absolute right-0 z-20 w-40 overflow-hidden rounded-lg border border-slate-200 bg-white py-1 shadow-lg"
          onClick={(e) => e.stopPropagation()}
        >
          <button
            type="button"
            role="menuitem"
            className="block w-full px-3 py-2 text-left text-[13px] text-slate-700 hover:bg-slate-50"
            onClick={() => {
              setOpen(false)
              onView?.()
            }}
          >
            View details
          </button>
          <button
            type="button"
            role="menuitem"
            className="block w-full px-3 py-2 text-left text-[13px] text-slate-700 hover:bg-slate-50"
            onClick={() => {
              setOpen(false)
              onCopyRecipient?.()
            }}
          >
            Copy recipient
          </button>
        </div>
      ) : null}
    </div>
  )
}

export default function NotificationTable({
  rows,
  loading,
  emptyText = 'No notifications yet.',
  enableRetry = false,
  retryingIds = {},
  onRetry,
  onRowClick,
}) {
  if (loading) {
    return <div className="py-12 text-center text-sm text-slate-500">Loading notifications…</div>
  }

  if (!Array.isArray(rows) || rows.length === 0) {
    return <EmptyState title="No notifications found." description={emptyText} />
  }

  return (
    <div className="-mx-4 overflow-x-auto px-4 sm:-mx-5 sm:px-5">
      <table className="w-full min-w-[1080px] border-collapse text-left text-[13px]">
        <thead>
          <tr className="text-xs text-slate-500">
            <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2 font-medium">#</th>
            <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2 font-medium">Type</th>
            <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2 font-medium">Recipient</th>
            <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2 font-medium">Template</th>
            <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2 font-medium">Message</th>
            <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2 font-medium">User</th>
            <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2 text-center font-medium">Attempt</th>
            <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2 text-center font-medium">Out</th>
            <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2 font-medium">Provider</th>
            <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2 font-medium">Status</th>
            <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2 font-medium">Date</th>
            {enableRetry ? (
              <th scope="col" className="whitespace-nowrap bg-slate-50 px-3 py-2 text-right font-medium">Actions</th>
            ) : null}
          </tr>
        </thead>
        <tbody className="divide-y divide-slate-100">
          {rows.map((r, i) => {
            const failed = String(r.status).toLowerCase() === 'failed'
            const isRetryRow = r.retry_of_id != null && Number(r.retry_of_id) > 0
            const rc = Number(r.retry_count ?? 0)
            const mr = Number(r.max_retries ?? 0)
            const exhausted = failed && rc >= mr
            const children = Number(r.chain_child_count ?? 0)
            const busy = !!retryingIds[r.id]
            const clickable = typeof onRowClick === 'function'
            const recipient = String(r.recipient ?? '')

            const copyRecipient = async () => {
              try {
                await navigator.clipboard.writeText(recipient)
              } catch {
                /* clipboard unavailable — no-op */
              }
            }

            return (
              <tr
                key={r.id}
                role={clickable ? 'button' : undefined}
                tabIndex={clickable ? 0 : undefined}
                onClick={() => clickable && onRowClick(r.id)}
                onKeyDown={(e) => {
                  if (!clickable) return
                  if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault()
                    onRowClick(r.id)
                  }
                }}
                className={`text-slate-700 transition-colors last:border-0 ${clickable ? 'cursor-pointer hover:bg-slate-50' : ''}`}
              >
                <td className="whitespace-nowrap px-3 py-2.5 text-slate-400">{i + 1}</td>
                <td className="whitespace-nowrap px-3 py-2.5">
                  <TypeBadge type={r.type} />
                </td>
                <td className="max-w-[170px] break-all px-3 py-2.5 font-mono text-xs text-slate-600">
                  {r.recipient}
                </td>
                <td className="max-w-[150px] px-3 py-2.5">
                  {r.template_type ? (
                    <span className="inline-block max-w-full truncate rounded bg-blue-50 px-1.5 py-0.5 font-mono text-[11px] text-blue-700 ring-1 ring-inset ring-blue-100">
                      {r.template_type}
                    </span>
                  ) : (
                    <span className="text-slate-300">—</span>
                  )}
                </td>
                <td className="max-w-[220px] px-3 py-2.5 text-slate-600">
                  <span className="line-clamp-2 block" title={String(r.message ?? '')}>
                    {truncate(r.message, 90)}
                  </span>
                </td>
                <td className="max-w-[140px] px-3 py-2.5 text-xs text-slate-500">
                  {r.user_name || r.user_email ? (
                    <>
                      <span className="block truncate font-medium text-navy-900">{r.user_name || '—'}</span>
                      {r.user_email ? <span className="block truncate">{r.user_email}</span> : null}
                    </>
                  ) : (
                    <span className="text-slate-300">—</span>
                  )}
                </td>
                <td className="whitespace-nowrap px-3 py-2.5 text-center text-xs tabular-nums text-slate-500">
                  {rc}/{mr}
                </td>
                <td
                  className="whitespace-nowrap px-3 py-2.5 text-center text-xs tabular-nums text-slate-500"
                  title="Direct child retries"
                >
                  {children}
                </td>
                <td className="whitespace-nowrap px-3 py-2.5 text-xs text-slate-500">{providerFor(r)}</td>
                <td className="whitespace-nowrap px-3 py-2.5">
                  <div className="flex flex-wrap items-center gap-1.5">
                    <StatusBadge status={r.status} tone={statusTone(r.status)} />
                    {isRetryRow ? (
                      <span className="inline-flex whitespace-nowrap rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-slate-500 ring-1 ring-inset ring-slate-200">
                        Retried
                      </span>
                    ) : null}
                    {exhausted ? (
                      <span
                        className="whitespace-nowrap text-[11px] font-medium text-amber-700"
                        title={truncate(r.provider_response, 200) || 'Maximum retry attempts reached.'}
                      >
                        Max retries reached
                      </span>
                    ) : null}
                  </div>
                </td>
                <td className="whitespace-nowrap px-3 py-2.5 text-xs text-slate-500">{fmtWhen(r.created_at)}</td>
                {enableRetry ? (
                  <td className="whitespace-nowrap px-3 py-2.5 text-right" onClick={(e) => e.stopPropagation()}>
                    <div className="inline-flex items-center gap-0.5">
                      <button
                        type="button"
                        aria-label={`View notification ${r.id}`}
                        title="View details"
                        onClick={() => onRowClick?.(r.id)}
                        className="inline-flex rounded-md p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-navy-800"
                      >
                        <FiEye className="h-4 w-4" />
                      </button>
                      {failed && !exhausted ? (
                        <button
                          type="button"
                          aria-label={`Retry notification ${r.id}`}
                          title={busy ? 'Retrying…' : 'Retry delivery'}
                          disabled={busy}
                          onClick={() => onRetry?.(r.id)}
                          className="inline-flex rounded-md p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-navy-800 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                          <FiRotateCcw className={`h-4 w-4 ${busy ? 'animate-spin' : ''}`} />
                        </button>
                      ) : null}
                      <RowMenu onView={() => onRowClick?.(r.id)} onCopyRecipient={copyRecipient} />
                    </div>
                  </td>
                ) : null}
              </tr>
            )
          })}
        </tbody>
      </table>
    </div>
  )
}
