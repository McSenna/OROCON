/**
 * OROCONNECT Sidebar — dark navy shell, gold active state, fixed desktop fit.
 * All routes preserved from SIDEBAR_SECTIONS. No removals.
 * Vertical budget (≈743px total) fits a 768px viewport with margin:
 *   branding ≈113px (56px seal) + navigation ≈581px (14 rows × 32px)
 *   + footer ≈49px. The nav keeps `overflow-y-auto`, which renders NO
 * scrollbar while content fits and acts only as a fallback for short
 * viewports / zoom. No scrollbar-hiding CSS is used anywhere.
 * Layout roles: sidebar is fixed h-screen; the page <main> scrolls
 * independently. Mobile drawer behavior unchanged.
 */
import { NavLink } from 'react-router-dom'
import { SIDEBAR_SECTIONS } from '../constants/sidebarSections.js'
// Admin-only navigation. Resident experience is mobile-first in Expo app (mobile/).

function Item({ to, label, icon, onNavigate }) {
  const Icon = icon
  return (
    <NavLink
      to={to}
      onClick={onNavigate}
      className={({ isActive }) =>
        [
          'group flex min-h-8 items-center gap-2 rounded-lg px-3 py-1.5 text-[13px] font-medium transition-colors duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gold-500/70',
          isActive
            ? 'bg-gold-500 font-semibold text-navy-900 shadow-sm'
            : 'text-slate-300 hover:bg-white/10 hover:text-white',
        ].join(' ')
      }
    >
      <Icon className="h-4 w-4 shrink-0 opacity-90" aria-hidden />
      <span className="min-w-0 whitespace-normal break-words leading-snug">{label}</span>
    </NavLink>
  )
}

function SidebarBody({ onNavigate }) {
  return (
    <>
      <div className="flex shrink-0 flex-col items-center px-4 pb-2 pt-3 text-center">
        <img
          src="/oro-site-logo-transparent.png"
          alt="Barangay 34 Oro Site official logo"
          className="h-14 w-auto max-w-[120px] object-contain drop-shadow-sm"
          width={56}
          height={56}
        />
        <p className="mt-1 text-base font-bold leading-none tracking-tight">
          <span className="text-gold-400">Oro</span>
          <span className="text-white">Connect</span>
        </p>
        <p className="mt-0.5 text-[10px] text-slate-300">Barangay Admin Panel</p>
      </div>

      <nav className="min-h-0 flex-1 overflow-y-auto px-2.5 pb-1" aria-label="Admin navigation">
        {SIDEBAR_SECTIONS.map((section, sectionIndex) => (
          <div key={section.title} className={sectionIndex === 0 ? 'space-y-0.5' : 'mt-1.5 space-y-0.5 border-t border-white/10 pt-1'}>
            <p className="px-3 pb-1 text-[10px] font-semibold uppercase tracking-[0.14em] text-gold-300/80">
              {section.title}
            </p>
            {section.items.map((item) => (
              <Item key={item.to} to={item.to} label={item.label} icon={item.icon} onNavigate={onNavigate} />
            ))}
          </div>
        ))}
      </nav>

      <div className="shrink-0 border-t border-white/10 px-4 py-1.5 text-center">
        <p className="flex items-center justify-center gap-1.5 text-[11px] text-slate-300">
          <span className="h-1.5 w-1.5 rounded-full bg-gold-400" aria-hidden />
          Official administration
        </p>
        <p className="mt-0.5 font-serif text-[11px] italic leading-snug text-slate-300">Serbisyong Mas Malapit sa Mamamayan</p>
      </div>
    </>
  )
}

export default function Sidebar({ open, onClose }) {
  return (
    <>
      {/* Desktop */}
      <aside className="fixed left-0 top-0 z-30 hidden h-screen w-60 flex-col bg-navy-800 lg:flex">
        <SidebarBody />
      </aside>

      {/* Mobile / tablet drawer */}
      {open ? (
        <div className="fixed inset-0 z-40 lg:hidden" role="dialog" aria-modal="true" aria-label="Navigation menu">
          <button type="button" aria-label="Close navigation" onClick={onClose} className="absolute inset-0 bg-navy-950/60" />
          <aside className="absolute left-0 top-0 flex h-full w-72 max-w-[85vw] flex-col bg-navy-800 shadow-xl">
            <div className="flex justify-end px-3 pt-3">
              <button
                type="button"
                onClick={onClose}
                aria-label="Close menu"
                className="rounded-lg px-2 py-1 text-xl leading-none text-slate-300 hover:bg-white/10 hover:text-white"
              >
                ×
              </button>
            </div>
            <div className="flex min-h-0 flex-1 flex-col">
              <SidebarBody onNavigate={onClose} />
            </div>
          </aside>
        </div>
      ) : null}
    </>
  )
}
