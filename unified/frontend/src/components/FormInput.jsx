/**
 * Shared form controls — light inputs with consistent labels/errors.
 */
export function Field({ label, hint, error, children, htmlFor }) {
  return (
    <div>
      {label ? (
        <label htmlFor={htmlFor} className="mb-1 block text-sm font-medium text-navy-800">
          {label}
        </label>
      ) : null}
      {children}
      {error ? <p className="mt-1 text-xs font-medium text-red-600">{error}</p> : null}
      {!error && hint ? <p className="mt-1 text-xs text-slate-500">{hint}</p> : null}
    </div>
  )
}

export function FormInput({ className = '', ...rest }) {
  return <input className={`oc-input ${className}`.trim()} {...rest} />
}

export function FormSelect({ className = '', children, ...rest }) {
  return (
    <select className={`oc-input ${className}`.trim()} {...rest}>
      {children}
    </select>
  )
}

export function FormTextarea({ className = '', ...rest }) {
  return <textarea className={`oc-input ${className}`.trim()} {...rest} />
}
