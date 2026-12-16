import { useEffect, useRef, useState } from 'react'
import { Link, useLocation } from 'react-router-dom'
import { FiArrowUpRight, FiMapPin, FiMenu, FiSmartphone, FiUser, FiX } from 'react-icons/fi'
import './public-site.css'

const navigation = [
  ['Home', 'home'], ['Services', 'services'], ['How It Works', 'how-it-works'],
  ['Announcements', 'announcements'], ['About', 'about'], ['Contact', 'contact'],
]

export function PublicBrand({ compact = false }) {
  return <Link className={`public-brand${compact ? ' public-brand--compact' : ''}`} to="/" aria-label="OroConnect home">
    <img src="/oro-site-logo-transparent.png" alt="Barangay 34 Oro Site official logo" width="64" height="64" />
    <span className="public-brand__copy"><span className="public-brand__name"><span>Oro</span>Connect</span><span className="public-brand__place">Barangay 34 Oro Site · Legazpi City</span></span>
  </Link>
}

export default function PublicLayout({ children }) {
  const [menuAt, setMenuAt] = useState(null)
  const location = useLocation()
  const menuOpen = menuAt === `${location.pathname}${location.hash}`
  const toggle = useRef(null)
  const header = useRef(null)
  const homeHref = id => location.pathname === '/' ? `#${id}` : `/#${id}`

  useEffect(() => {
    if (!menuOpen) return
    const close = event => {
      if (event.key === 'Escape') { setMenuAt(null); toggle.current?.focus() }
      if (event.type === 'pointerdown' && !header.current?.contains(event.target)) setMenuAt(null)
    }
    document.addEventListener('keydown', close)
    document.addEventListener('pointerdown', close)
    return () => { document.removeEventListener('keydown', close); document.removeEventListener('pointerdown', close) }
  }, [menuOpen])

  useEffect(() => {
    // Hash navigation from /download is resolved after the home sections mount.
    const id = location.hash.slice(1)
    if (navigation.some(([, section]) => section === id) || id === 'privacy') {
      document.getElementById(id)?.scrollIntoView?.()
    }
  }, [location.pathname, location.hash])

  return <div className="oc-public">
    <a className="public-skip" href="#public-main">Skip to content</a>
    <header className="public-header" ref={header}>
      <div className="public-container public-header__inner">
        <PublicBrand />
        <nav className="public-desktop-nav" aria-label="Main navigation">{navigation.map(([label, id]) => <a key={id} href={homeHref(id)} aria-current={location.pathname === '/' && (location.hash === `#${id}` || (!location.hash && id === 'home')) ? 'location' : undefined}>{label}</a>)}</nav>
        <div className="public-header__actions">
          <Link className="public-button public-button--outline public-admin-link" to="/login" aria-label="Admin Login"><FiUser aria-hidden="true" /> <span>Admin Login</span></Link>
          <Link className="public-button public-button--gold public-header-download" to="/download"><FiSmartphone aria-hidden="true" /> Get the Android App</Link>
          <button className="public-menu-toggle" ref={toggle} type="button" aria-label={menuOpen ? 'Close navigation' : 'Open navigation'} aria-expanded={menuOpen} aria-controls="public-mobile-navigation" onClick={() => setMenuAt(menuOpen ? null : `${location.pathname}${location.hash}`)}>{menuOpen ? <FiX aria-hidden="true" /> : <FiMenu aria-hidden="true" />}</button>
        </div>
      </div>
      {menuOpen && <nav id="public-mobile-navigation" className="public-mobile-nav" aria-label="Mobile navigation">{navigation.map(([label, id]) => <a key={id} href={homeHref(id)} onClick={() => setMenuAt(null)}>{label}<FiArrowUpRight aria-hidden="true" /></a>)}<Link to="/download" onClick={() => setMenuAt(null)}>Android app availability<FiSmartphone aria-hidden="true" /></Link><Link to="/login" onClick={() => setMenuAt(null)}>Admin Login<FiUser aria-hidden="true" /></Link></nav>}
    </header>
    <main id="public-main" tabIndex={-1}>{children}</main>
    <footer className="public-footer" id="contact">
      <div className="public-container public-footer__grid">
        <div><PublicBrand compact /><p className="public-footer__description">Bringing barangay services closer to the Oro Site community. One connection at a time.</p><p className="public-location"><FiMapPin aria-hidden="true" /> Barangay 34 Oro Site, Legazpi City</p></div>
        <div><h2>Explore OroConnect</h2><a href={homeHref('services')}>Our services</a><a href={homeHref('how-it-works')}>How it works</a><a href={homeHref('announcements')}>Public announcements</a><Link to="/download">Android app availability</Link></div>
        <div><h2>Here to help</h2><p>For service requirements or account approval, coordinate with the barangay administration.</p><p className="public-footer__muted">Verified contact details and office hours have not been published on this page.</p><Link className="public-footer__admin" to="/login">Administrator login <FiArrowUpRight aria-hidden="true" /></Link></div>
      </div>
      <div className="public-container public-footer__bottom"><span>OroConnect · Barangay 34 Oro Site</span><span>Made for a more connected community</span><a href={homeHref('privacy')}>Privacy information</a></div>
    </footer>
  </div>
}
