/**
 * Shared white section card for the light workspace.
 */
export default function Card({ children, className = '', title, subtitle, actions }) {
  return (
    <section className={`oc-card p-5 ${className}`.trim()}>
      {title || subtitle || actions ? (
        <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
          <div>
            {title ? <h3 className="text-base font-bold text-navy-800">{title}</h3> : null}
            {subtitle ? <p className="mt-0.5 text-sm text-slate-500">{subtitle}</p> : null}
          </div>
          {actions ? <div className="flex flex-wrap items-center gap-2">{actions}</div> : null}
        </div>
      ) : null}
      {children}
    </section>
  )
}
