/**
 * Shared empty state — icon, title, description, optional action.
 */
import { useIdentityPolicyRestriction } from './IdentityPolicyContext.jsx'
export default function EmptyState({ title = 'No records found.', description, action }) {
  const restricted = useIdentityPolicyRestriction()
  return (
    <div className="flex flex-col items-center justify-center px-6 py-10 text-center">
      <div className="flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-xl text-slate-400" aria-hidden>
        ○
      </div>
      <p className="mt-3 text-sm font-semibold text-navy-800">{restricted ? 'Records restricted pending authorization' : title}</p>
      {restricted || description ? <p className="mt-1 max-w-sm text-sm text-slate-500">{restricted ? 'No records were queried. This is an unavailable state, not a count of zero submissions.' : description}</p> : null}
      {!restricted && action ? <div className="mt-4">{action}</div> : null}
    </div>
  )
}
