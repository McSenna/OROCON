import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { FiArrowUpRight, FiCalendar, FiVolume2 } from 'react-icons/fi'
import api from '../api/axios.js'

export default function PublicAnnouncements() {
  const [result, setResult] = useState({ status: 'loading', rows: [] })
  useEffect(() => {
    const controller = new AbortController()
    // Existing endpoint explicitly exposes only active public announcements.
    // No queue, resident, administrator, or notification-log endpoints are used.
    api.get('/announcements', { signal: controller.signal, skipAuthRedirect: true }).then(({ data }) => {
      if (controller.signal.aborted) return
      const rows = data?.data?.announcements
      if (data?.success !== true || !Array.isArray(rows) || rows.length > 100 || rows.some(row => !row || !Number.isSafeInteger(Number(row.id)) || Number(row.id) < 1 || typeof row.title !== 'string' || typeof row.message !== 'string')) throw new Error('Public feed unavailable')
      setResult({ status: 'ready', rows: rows.slice(0, 3) })
    }).catch(() => { if (!controller.signal.aborted) setResult({ status: 'error', rows: [] }) })
    return () => controller.abort()
  }, [])

  return <section className="public-section public-announcements" id="announcements" aria-labelledby="public-announcements-heading">
    <div className="public-container">
      <div className="public-section-heading public-section-heading--split"><div><span className="public-eyebrow">FROM YOUR BARANGAY</span><h2 id="public-announcements-heading">Stay in the loop.</h2><p>Public updates for the Oro Site community.</p></div><Link className="public-text-link" to="/download">Announcements in the app <FiArrowUpRight aria-hidden="true" /></Link></div>
      {result.status === 'loading' && <p className="public-feed-state" role="status"><FiVolume2 aria-hidden="true" /> Loading public announcements…</p>}
      {result.status === 'error' && <div className="public-feed-state" role="status"><FiVolume2 aria-hidden="true" /><div><strong>Public updates are temporarily unavailable.</strong><p>Please check again later or use the OroConnect app. No account is needed to view this public page.</p></div></div>}
      {result.status === 'ready' && result.rows.length === 0 && <div className="public-feed-state"><FiVolume2 aria-hidden="true" /><div><strong>No public announcements right now.</strong><p>Check back here for updates from your barangay.</p></div></div>}
      {result.status === 'ready' && result.rows.length > 0 && <div className="public-announcement-grid">{result.rows.map(row => <article className="public-announcement" key={row.id}><span className="public-announcement__label"><FiVolume2 aria-hidden="true" /> PUBLIC ANNOUNCEMENT</span><h3>{row.title.slice(0, 160)}</h3><p>{row.message.length > 280 ? `${row.message.slice(0, 280)}…` : row.message}</p>{typeof row.created_at === 'string' && /^\d{4}-\d{2}-\d{2}/.test(row.created_at) && <span className="public-announcement__date"><FiCalendar aria-hidden="true" /><time dateTime={row.created_at.slice(0, 10)}>{row.created_at.slice(0, 10)}</time></span>}</article>)}</div>}
    </div>
  </section>
}
