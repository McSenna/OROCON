import { createContext, useContext } from 'react'

// UI availability only. Server authorization and biometric policy gates remain
// authoritative; this context never grants access or supplies synthetic records.
export const IdentityPolicyContext = createContext(false)
export const useIdentityPolicyRestriction = () => useContext(IdentityPolicyContext)

export function IdentityPolicyBoundary({ restricted, children }) {
  return <IdentityPolicyContext.Provider value={restricted}>
    {restricted && <div role="status" className="mb-4 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-navy-900">
      <h2 className="font-semibold">Identity workflow — authorization pending</h2>
      <p className="mt-1">Real identity records, evidence, processing and approval actions are locked pending institutional authorization. Unavailable statistics are shown as —, not zero.</p>
      <details className="mt-2"><summary className="cursor-pointer font-medium">Activation and review requirements</summary><p className="mt-1">No identity records are requested in this locked view. Authorized reviewer permissions must also be configured. The basic registration workflow uses ID information and an ordinary face photo for manual staff review, without automated facial matching or identity approval. Staff review is not automatic approval or validated anti-spoofing.</p></details>
    </div>}
    <fieldset disabled={restricted} className={`m-0 min-w-0 border-0 p-0${restricted ? ' oc-identity-locked' : ''}`} aria-label={restricted ? 'Identity workflow locked pending authorization' : undefined}>
      {children}
    </fieldset>
  </IdentityPolicyContext.Provider>
}
