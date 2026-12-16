/**
 * Shared feedback — inline banner + lightweight toast stack.
 * Replaces window.alert() without changing API behavior.
 */
const TONES = {
  error: 'border-red-200 bg-red-50 text-red-700',
  success: 'border-green-200 bg-green-50 text-green-700',
  info: 'border-slate-200 bg-slate-50 text-slate-700',
  warning: 'border-amber-200 bg-amber-50 text-amber-800',
}

export function Alert({ tone = 'error', children, className = '' }) {
  if (!children) return null
  return (
    <div className={`rounded-lg border px-3 py-2 text-sm ${TONES[tone] ?? TONES.info} ${className}`.trim()} role="alert">
      {children}
    </div>
  )
}

export function ToastStack({ toasts, onDismiss }) {
  if (!toasts?.length) return null
  return (
    <div className="pointer-events-none fixed bottom-4 right-4 z-[60] flex w-[min(92vw,360px)] flex-col gap-2">
      {toasts.map((t) => (
        <div
          key={t.id}
          className={`pointer-events-auto flex items-start justify-between gap-3 rounded-xl border bg-white px-3 py-2.5 text-sm shadow-lg ${TONES[t.tone] ?? TONES.info}`}
          role="status"
        >
          <span>{t.message}</span>
          <button type="button" aria-label="Dismiss" onClick={() => onDismiss?.(t.id)} className="text-current opacity-60 hover:opacity-100">
            ×
          </button>
        </div>
      ))}
    </div>
  )
}
