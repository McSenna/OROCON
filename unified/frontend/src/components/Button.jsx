/**
 * Shared button — variants map to the navy/gold/light system.
 * Props: variant (primary|secondary|ghost|danger|navy), size (sm|md), className, ...rest
 */
const VARIANTS = {
  primary: 'bg-gold-500 text-navy-900 hover:bg-gold-400 border border-gold-500',
  navy: 'bg-navy-800 text-white hover:bg-navy-700 border border-navy-800',
  secondary: 'bg-white text-navy-800 border border-slate-300 hover:bg-slate-50',
  ghost: 'bg-transparent text-slate-600 hover:bg-slate-100 border border-transparent',
  danger: 'bg-red-600 text-white hover:bg-red-500 border border-red-600',
}

const SIZES = {
  sm: 'px-2.5 py-1.5 text-xs',
  md: 'px-4 py-2.5 text-sm',
}

export default function Button({ variant = 'secondary', size = 'md', className = '', ...rest }) {
  return (
    <button
      type={rest.type ?? 'button'}
      className={`inline-flex items-center justify-center gap-1.5 rounded-lg font-semibold transition duration-150 disabled:cursor-not-allowed disabled:opacity-60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gold-500/60 ${VARIANTS[variant] ?? VARIANTS.secondary} ${SIZES[size] ?? SIZES.md} ${className}`.trim()}
      {...rest}
    />
  )
}
