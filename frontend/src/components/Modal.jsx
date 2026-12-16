/**
 * Shared modal shell — accessible dialog with light card styling.
 * Controlled via `open`. No data fetching inside.
 */
import { useId, useLayoutEffect, useRef } from 'react'

export default function Modal({ open, title, subtitle, onClose, children, footer, wide }) {
  const titleId = useId()
  const subtitleId = useId()
  const dialogRef = useRef(null)
  const panelRef = useRef(null)
  const closeRef = useRef(onClose)

  useLayoutEffect(() => { closeRef.current = onClose }, [onClose])

  useLayoutEffect(() => {
    if (!open) return undefined
    const dialog = dialogRef.current
    const panel = panelRef.current
    const opener = document.activeElement
    const isTopDialog = () => [...document.querySelectorAll('[data-shared-modal]')].at(-1) === dialog
    const controls = () => [...panel.querySelectorAll('button, a[href], input, select, textarea, [tabindex]')]
      .filter((element) => element.tabIndex >= 0 && !element.matches(':disabled, [type="hidden"]') && !element.closest('[hidden], [inert], [aria-hidden="true"]'))
    if (isTopDialog()) (controls()[0] || panel).focus()
    const onKey = (e) => {
      if (!isTopDialog()) return
      if (e.key === 'Escape') {
        e.preventDefault()
        closeRef.current?.()
      }
      if (e.key === 'Tab') {
        const focusable = controls()
        const first = focusable[0] || panel
        const last = focusable.at(-1) || panel
        if (!panel.contains(document.activeElement) || (e.shiftKey ? document.activeElement === first : document.activeElement === last)) {
          e.preventDefault()
          ;(e.shiftKey ? last : first).focus()
        }
      }
    }
    window.addEventListener('keydown', onKey)
    return () => {
      window.removeEventListener('keydown', onKey)
      if (opener?.isConnected) opener.focus()
    }
  }, [open])

  if (!open) return null

  return (
    <div ref={dialogRef} data-shared-modal="" className="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-center" role="dialog" aria-modal="true" aria-labelledby={titleId} aria-describedby={subtitle ? subtitleId : undefined}>
      <button type="button" tabIndex={-1} aria-label="Close dialog" onClick={onClose} className="absolute inset-0 bg-navy-950/50" />
      <div ref={panelRef} tabIndex={-1} className={`relative w-full overflow-hidden rounded-xl bg-white shadow-xl ${wide ? 'max-w-3xl' : 'max-w-lg'}`}>
        <div className="flex items-start justify-between gap-3 border-b border-slate-200 px-5 py-4">
          <div>
            <h3 id={titleId} className="text-base font-bold text-navy-800">{title}</h3>
            {subtitle ? <p id={subtitleId} className="mt-0.5 text-sm text-slate-500">{subtitle}</p> : null}
          </div>
          <button
            type="button"
            onClick={onClose}
            aria-label="Close"
            className="rounded-lg px-2 py-1 text-lg leading-none text-slate-400 hover:bg-slate-100 hover:text-navy-800"
          >
            ×
          </button>
        </div>
        <div className="max-h-[70vh] overflow-y-auto px-5 py-4">{children}</div>
        {footer ? <div className="flex flex-wrap justify-end gap-2 border-t border-slate-200 bg-slate-50 px-5 py-3">{footer}</div> : null}
      </div>
    </div>
  )
}
