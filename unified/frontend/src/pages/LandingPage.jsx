import { createElement } from 'react'
import { Link } from 'react-router-dom'
import { FiArrowRight, FiArrowUpRight, FiCalendar, FiCheck, FiCheckCircle, FiDownload, FiFileText, FiMapPin, FiMessageSquare, FiShield, FiSmartphone, FiUsers, FiZap } from 'react-icons/fi'
import PublicLayout from '../public/PublicLayout.jsx'
import ResidentAppIllustration from '../public/ResidentAppIllustration.jsx'
import PublicAnnouncements from '../public/PublicAnnouncements.jsx'
import { useAndroidReleaseStatus } from '../public/useAndroidRelease.js'
import { ANDROID_STARTUP_FAILURE_NOTICE } from '../public/androidRelease.js'

const services = [
  { icon: FiCalendar, tone: 'gold', name: 'Online Appointments', text: 'Schedule appointments with barangay officials and monitor your requests.' },
  { icon: FiFileText, tone: 'blue', name: 'Barangay Documents', text: 'Request supported barangay documents and track their processing status.' },
  { icon: FiMessageSquare, tone: 'red', name: 'Complaints & Concerns', text: 'Submit community concerns and monitor their progress.' },
]
const steps = [
  ['Get the app', 'Download the official OroConnect Android application when the verified release is available.'],
  ['Enter your details', 'Prepare your personal information and the required identity documents.'],
  ['Verify your email', 'Complete email verification as part of your registration.'],
  ['Administrator review', 'Wait for authorized barangay staff to review and approve your account.'],
  ['Connect & access', 'Once approved, log in and access the supported barangay services.'],
]

export default function LandingPage() {
  const { release, startupFailure } = useAndroidReleaseStatus()
  return <PublicLayout>
    <section className="public-hero" id="home" aria-labelledby="public-hero-title">
      <img className="public-hero__background" src="/login-bg-mayon.png" alt="" fetchPriority="high" width="1536" height="1024" />
      <div className="public-hero__overlay" />
      <div className="public-container public-hero__grid">
        <div className="public-hero__copy">
          <span className="public-place-badge"><FiMapPin aria-hidden="true" /> BARANGAY 34 ORO SITE <span>· LEGAZPI CITY</span></span>
          <h1 id="public-hero-title"><span>Oro</span>Connect</h1>
          <h2>Barangay Services,<br className="public-hero__line-break" /> Made More Accessible.</h2>
          <p className="public-hero__description">Request barangay documents, schedule appointments, and submit community concerns through the OroConnect Android application.</p>
          <div className="public-hero__buttons">{release ? <a className="public-button public-button--gold public-button--large" href={release.url} download="OroConnect.apk"><FiSmartphone aria-hidden="true" /> Download APK <FiArrowRight aria-hidden="true" /></a> : <Link className="public-button public-button--gold public-button--large" to="/download"><FiSmartphone aria-hidden="true" /> Get the Android App <FiArrowRight aria-hidden="true" /></Link>}<a className="public-button public-button--outline public-button--large" href="#services">Explore Services <FiArrowUpRight aria-hidden="true" /></a></div>
          <p className="public-hero__availability">{release ? `Android ${release.versionName} - build ${release.versionCode} - ${release.size}. ` : startupFailure ? ANDROID_STARTUP_FAILURE_NOTICE + " " : "Android release availability pending verification. "}<Link to="/download">View download information</Link></p>
          <div className="public-benefits">{[[FiShield, 'Secure and', 'Verified'], [FiZap, 'Convenient', 'Transactions'], [FiUsers, 'Accessible', 'Services'], [FiCheckCircle, 'Connected', 'Community']].map(([Icon, first, second]) => <div key={first}>{createElement(Icon, { 'aria-hidden': true })}<span>{first}<br />{second}</span></div>)}</div>
        </div>
        <ResidentAppIllustration />
      </div>
      <svg className="public-hero__wave" viewBox="0 0 1440 120" preserveAspectRatio="none" aria-hidden="true"><path fill="#ffbd2e" d="M0 88C235-5 385 126 726 74S1160 15 1440 0V120H0Z" /><path fill="#ffda79" d="M0 101C235 0 400 130 732 84S1160 29 1440 14V120H0Z" /><path fill="#f6f8fc" d="M0 116C230 27 409 133 735 102S1180 66 1440 80V120H0Z" /></svg>
    </section>

    <section className="public-services" id="services" aria-labelledby="public-services-heading">
      <div className="public-container"><h2 className="public-visually-hidden" id="public-services-heading">Barangay services in the Android app</h2><div className="public-services__tray">{services.map(({ icon: Icon, tone, name, text }) => <Link className={`public-service-card public-service-card--${tone}`} to="/download" key={name}><span className="public-service-card__icon">{createElement(Icon, { 'aria-hidden': true })}</span><span className="public-service-card__copy"><h3>{name}</h3><p>{text}</p></span><span className="public-service-card__arrow"><FiArrowRight aria-hidden="true" /></span></Link>)}</div><p className="public-services__note">Resident requests are made in the Android app. This public website introduces the services.</p></div>
    </section>

    <section className="public-section public-how" id="how-it-works" aria-labelledby="public-how-heading"><div className="public-container"><div className="public-section-heading public-section-heading--center"><span className="public-eyebrow">A SIMPLE WAY TO GET STARTED</span><h2 id="public-how-heading">A few steps. A closer connection.</h2><p>Identity checks and authorized administrator approval come before access.</p></div><ol className="public-steps">{steps.map(([title, description], index) => <li key={title}><span className="public-step-number">0{index + 1}</span><h3>{title}</h3><p>{description}</p></li>)}</ol><div className="public-review-note"><FiShield aria-hidden="true" /><span>For your protection, registration requires administrator review. A matching Master List name does not automatically approve an account.</span></div></div></section>

    <PublicAnnouncements />

    <section className="public-section public-about" id="about" aria-labelledby="public-about-heading"><div className="public-container public-about__grid"><div className="public-about__art"><span className="public-about__orbit" /><img src="/oro-site-logo-transparent.png" alt="Barangay 34 Oro Site official logo" width="220" height="220" loading="lazy" /><span className="public-about__location"><FiMapPin aria-hidden="true" /> Oro Site, Legazpi City</span></div><div><span className="public-eyebrow">BUILT AROUND OUR COMMUNITY</span><h2 id="public-about-heading">Local services.<br />One connected community.</h2><p>OroConnect is a barangay service management application developed for Barangay 34 Oro Site, Legazpi City.</p><p>It connects residents with supported barangay services through an Android application, while authorized administrators manage requests through a separate, protected portal.</p><div className="public-about__points"><span><FiCheck aria-hidden="true" /> Resident access through Android</span><span><FiCheck aria-hidden="true" /> Identity review by authorized staff</span><span><FiCheck aria-hidden="true" /> A separate administrator portal</span></div></div></div></section>

    <section className="public-download-strip" id="get-the-app" aria-labelledby="public-download-heading"><div className="public-container public-download-strip__inner"><div><span className="public-eyebrow">OROCONNECT FOR ANDROID</span><h2 id="public-download-heading">Your barangay,<br />in your pocket.</h2><p>Find app availability and installation guidance in one place.</p>{release ? <a className="public-button public-button--gold public-button--large" href={release.url} download="OroConnect.apk"><FiDownload aria-hidden="true" /> Download APK <FiArrowRight aria-hidden="true" /></a> : <Link className="public-button public-button--gold public-button--large" to="/download"><FiDownload aria-hidden="true" /> View download information <FiArrowRight aria-hidden="true" /></Link>}</div><div className="public-release-status"><span className="public-release-status__icon"><FiSmartphone aria-hidden="true" /></span><div><span className="public-status-pill">{release ? "OFFICIAL ANDROID RELEASE" : startupFailure ? "ANDROID UPDATE IN PREPARATION" : "RELEASE VERIFICATION PENDING"}</span><h3>Only the official release.</h3><p>{release ? "Download directly from OroConnect. No Expo account is required." : startupFailure ? ANDROID_STARTUP_FAILURE_NOTICE : "A public download will be enabled after the signed APK, version, integrity and destination are verified. No development build is offered here."}</p></div></div></div></section>

    <section className="public-privacy" id="privacy" aria-labelledby="public-privacy-heading"><div className="public-container public-privacy__inner"><FiShield aria-hidden="true" /><div><h2 id="public-privacy-heading">Your information belongs in the right hands.</h2><p>This public page does not accept registration documents. Complete identity submission through the OroConnect app and authorized barangay process. Never share passwords, OTPs or ID images through public channels.</p><p className="public-privacy__notice">This is a brief privacy notice, not a substitute for the application’s full privacy policy.</p></div></div></section>
  </PublicLayout>
}
