import Card from '../../components/Card.jsx'
import StatusBadge from '../../components/StatusBadge.jsx'

function fmt(value) {
  if (!value) return '—'
  const d = new Date(value)
  if (Number.isNaN(d.getTime())) return '—'
  return new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeStyle: 'short' }).format(d)
}

export default function MyDocumentsScreen({ rows, loading }) {
  return (
    <div className="space-y-3">
      <div>
        <h2 className="text-base font-semibold oc-title">My Document Requests</h2>
        <p className="mt-1 text-sm oc-subtitle">Track request status updates from barangay admins.</p>
      </div>
      {loading ? (
        <p className="text-sm oc-subtitle">Loading your requests...</p>
      ) : rows.length === 0 ? (
        <Card>
          <p className="text-sm oc-subtitle">No document requests yet.</p>
        </Card>
      ) : (
        rows.map((r) => (
          <Card key={r.id}>
            <div className="flex flex-wrap items-start justify-between gap-2">
              <div className="min-w-0 flex-1">
                <p className="font-semibold oc-title">{r.document_type}</p>
                <p className="mt-1 text-sm oc-subtitle">{r.purpose}</p>
                <p className="mt-2 text-xs text-[#7b8794]">Requested: {fmt(r.created_at)}</p>
                <p className="mt-1 text-xs text-[#7b8794]">Processed: {fmt(r.processed_at)}</p>
                {r.admin_notes ? <p className="mt-1 text-xs text-[#C8922A]">Admin notes: {r.admin_notes}</p> : null}
              </div>
              <StatusBadge status={r.status} />
            </div>
          </Card>
        ))
      )}
    </div>
  )
}
