import { IconUsers, IconFileText, IconCalendar, IconMessageReport, IconUserCheck, IconCircleCheck } from '@tabler/icons-react'

const icons = { residents: IconUsers, documents: IconFileText, appointments: IconCalendar, complaints: IconMessageReport, verification: IconUserCheck, approved: IconCircleCheck }
/** Presentation only. Every value must come from a validated server snapshot. */
export default function OperationalSummary({ items, label = 'Service summary' }) {
  return <div className="oc-summary-grid" aria-label={label}>{items.map(({ key, title, value, context, tone = 'navy' }) => {
    const Icon = icons[key] ?? IconFileText
    return <article key={title} className="oc-summary-card"><div className="oc-summary-heading"><h2>{title}</h2><span className={`oc-summary-icon oc-summary-icon-${tone}`} aria-hidden="true"><Icon size={20} stroke={1.8} /></span></div>
      <strong>{value}</strong><p>{context}</p>
    </article>
  })}</div>
}
