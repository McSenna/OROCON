export default function LocalDevelopmentNotice() {
  if (import.meta.env.MODE === 'public-demo' && import.meta.env.VITE_PUBLIC_DEMO === '1') {
    return <div role="status" className="mb-4 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm font-semibold text-navy-900">PUBLIC DEMONSTRATION — fictional records, demonstration fees, documents and receipts only. Not official. Email codes are captured for the demonstration. SMS and automated biometrics are disabled.</div>
  }
  if (!(import.meta.env.DEV || import.meta.env.MODE === 'unified') || import.meta.env.VITE_LOCAL_FICTIONAL !== '1') return null
  return <div role="status" className="mb-4 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm font-semibold text-navy-900">LOCAL DEVELOPMENT — fictional records and demonstration fees only. Email codes are captured locally. Automated biometrics are disabled.</div>
}
