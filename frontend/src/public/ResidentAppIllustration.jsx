import { FiBell, FiCalendar, FiChevronRight, FiFileText, FiGrid, FiHome, FiMessageSquare, FiShield, FiUser, FiWifi } from 'react-icons/fi'

/** Deliberately no names, dates, resident records, statistics, or fake statuses.
 * This is an illustrative composition, not a screenshot of the installed APK.
 */
export default function ResidentAppIllustration() {
  return <figure className="public-app-preview">
    <div className="public-phone" role="img" aria-label="Illustrative OroConnect Android interface showing appointments, document requests and community concerns; not an actual app screenshot">
      <div className="public-phone__screen" aria-hidden="true">
        <div className="public-phone__camera" />
        <div className="public-phone__status"><span>OroConnect</span><span><FiWifi /> <span className="public-phone__battery" /></span></div>
        <div className="public-phone__top">
          <div className="public-phone__brand"><img src="/oro-site-logo-transparent.png" alt="" width="45" height="45" /><span><strong><em>Oro</em>Connect</strong><small>Barangay 34 Oro Site</small></span></div>
          <div className="public-phone__greeting"><div><h2>Hello, Resident!</h2><p>Your barangay, within reach.</p></div><FiBell /></div>
        </div>
        <div className="public-phone__body">
          <div className="public-phone__services"><span><FiCalendar /><strong>Appointments</strong></span><span><FiFileText /><strong>Document<br />requests</strong></span><span><FiMessageSquare /><strong>Community<br />concerns</strong></span></div>
          <div className="public-phone__section-title"><strong>Barangay services</strong><FiGrid /></div>
          <div className="public-phone__row"><span className="public-phone__row-icon"><FiCalendar /></span><span><strong>Plan your visit</strong><small>Appointments with officials</small></span><FiChevronRight /></div>
          <div className="public-phone__row"><span className="public-phone__row-icon public-phone__row-icon--gold"><FiFileText /></span><span><strong>Request a document</strong><small>Supported barangay documents</small></span><FiChevronRight /></div>
          <div className="public-phone__row"><span className="public-phone__row-icon public-phone__row-icon--red"><FiMessageSquare /></span><span><strong>Have a concern?</strong><small>Connect with your barangay</small></span><FiChevronRight /></div>
          <div className="public-phone__assurance"><FiShield /><span><strong>Identity comes first</strong><small>Authorized administrator review</small></span></div>
        </div>
        <div className="public-phone__nav"><span><FiHome />Home</span><span><FiFileText />Requests</span><span><FiMessageSquare />Concerns</span><span><FiUser />Profile</span></div>
        <div className="public-phone__gesture" />
      </div>
    </div>
    <figcaption>Illustrative interface · not a live account or APK screenshot</figcaption>
  </figure>
}
