import { useEffect, useState } from 'react'
import { useSite } from '@/context/SiteContext'
import { useReveal } from '@/hooks/useReveal'
import { mailLink, money, telLink, waLink } from '@/utils/format'
import TourRouteMap from '@/components/ui/TourRouteMap'
import logo from '@/assets/images/LG-crop.jpg'
import { dateRange, dayDate, hoursText, longDate, mealsText, plural } from './bookletFormat'
import { prepareForPrint } from './print'

/**
 * Chapters in page order. `section` = the admin "Pages in this booklet" switch; `has` hides a chapter
 * that would be empty. The cover is always shown.
 */
const CHAPTERS = [
  { id: 'welcome', label: 'Welcome', has: (b) => !!b.welcomeNote },
  { id: 'overview', label: 'At a glance', has: () => true },
  { id: 'itinerary', label: 'Day by day', has: (b) => b.itinerary?.length > 0 },
  { id: 'hotels', label: 'Stays', has: (b) => b.stays?.length > 0 },
  { id: 'pricing', label: 'Investment', has: (b) => b.prices?.length > 0 || b.inclusions?.length > 0 },
  { id: 'good_to_know', label: 'Good to know', has: (b) => !!b.goodToKnow },
  { id: 'terms', label: 'Terms', has: (b) => !!b.terms },
  { id: 'contact', label: 'Next step', has: () => true },
]

const anchor = (id) => `bk-${id.replace(/_/g, '-')}`

/** Highlights the chapter currently in the middle of the screen. */
function useActiveChapter(ids) {
  const [active, setActive] = useState(ids[0])
  const key = ids.join(',')
  useEffect(() => {
    const io = new IntersectionObserver(
      (entries) => entries.forEach((e) => e.isIntersecting && setActive(e.target.dataset.chapter)),
      { rootMargin: '-45% 0px -50% 0px' },
    )
    ids.forEach((id) => {
      const el = document.getElementById(anchor(id))
      if (el) io.observe(el)
    })
    return () => io.disconnect()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [key])
  return active
}

/** "Download PDF" without a server file yet: the browser's print dialog with the A4 print styles. */
async function printBooklet() {
  await prepareForPrint()
  window.print()
}

function DownloadButton({ booklet, className = '' }) {
  const label = <><i className="bi bi-file-earmark-arrow-down" aria-hidden="true" /><span>Download PDF</span></>
  return booklet.pdfUrl ? (
    <a className={`btn btn-gold btn-sm ${className}`} href={booklet.pdfUrl} rel="noreferrer" referrerPolicy="no-referrer">{label}</a>
  ) : (
    <button type="button" className={`btn btn-gold btn-sm ${className}`} onClick={printBooklet}>{label}</button>
  )
}

function Chapter({ id, tone, eyebrow, title, children }) {
  return (
    <section id={anchor(id)} data-chapter={id} className={`bk-chapter bk-${tone}`} aria-labelledby={`${anchor(id)}-title`}>
      <div className="container bk-container">
        <header className="bk-head reveal">
          <p className="eyebrow"><span className="eyebrow-line" aria-hidden="true" />{eyebrow}</p>
          <h2 className="section-title" id={`${anchor(id)}-title`}>{title}</h2>
        </header>
        {children}
      </div>
    </section>
  )
}

/** Rich text from the admin editor. Safe to render: purified on the server (config/purify.php "rich" allow-list). */
const Prose = ({ html, className = '' }) => <div className={`bk-prose ${className}`} dangerouslySetInnerHTML={{ __html: html }} />

function DayCard({ day }) {
  const meals = mealsText(day.meals)
  const facts = [
    day.overnight && { icon: 'bi-moon-stars', text: `Overnight in ${day.overnight.name}` },
    day.hotel && { icon: 'bi-building', text: day.hotel },
    meals && { icon: 'bi-cup-hot', text: meals },
    (day.distanceKm || day.driveHours) && {
      icon: 'bi-car-front',
      text: [day.distanceKm && `${day.distanceKm} km`, day.driveHours && hoursText(day.driveHours)].filter(Boolean).join(' · '),
    },
  ].filter(Boolean)

  return (
    <li className="bk-day reveal">
      <div className="bk-day-mark" aria-hidden="true">
        <span>Day</span>
        <strong>{day.day}</strong>
      </div>
      <article className={`bk-day-card${day.image ? ' has-image' : ''}`}>
        {day.image && <img className="bk-day-img" src={day.image} alt="" width="800" height="533" loading="lazy" decoding="async" />}
        <div className="bk-day-body">
          {/* the round marker already says "Day N" (hidden from screen readers), so name the day here once */}
          <p className={`bk-day-date${day.date ? '' : ' sr-only'}`}>
            <span className="sr-only">Day {day.day}{day.date ? ', ' : ''}</span>
            {day.date && dayDate(day.date)}
          </p>
          <h3>{day.title}</h3>
          {day.details && <p className="bk-day-text">{day.details}</p>}

          {day.destinations?.length > 0 && (
            <ul className="bk-places" aria-label="Places you visit">
              {day.destinations.map((p) => (
                <li key={p.id}>
                  {p.thumb ? <img src={p.thumb} alt="" width="400" height="300" loading="lazy" decoding="async" /> : <i className="bi bi-geo-alt" aria-hidden="true" />}
                  <span><strong>{p.name}</strong>{p.city && <small>{p.city}</small>}</span>
                </li>
              ))}
            </ul>
          )}

          {day.activities?.length > 0 && (
            <ul className="bk-activities" aria-label="Experiences">
              {day.activities.map((a) => <li key={a.id}><i className="bi bi-stars" aria-hidden="true" />{a.name}</li>)}
            </ul>
          )}

          {facts.length > 0 && (
            <ul className="bk-day-facts">
              {facts.map((f) => <li key={f.icon}><i className={`bi ${f.icon}`} aria-hidden="true" />{f.text}</li>)}
            </ul>
          )}
        </div>
      </article>
    </li>
  )
}

export default function BookletView({ booklet: b }) {
  const site = useSite()
  useReveal()

  const chapters = CHAPTERS.filter((c) => b.sections?.includes(c.id) && c.has(b))
  const shown = (id) => chapters.some((c) => c.id === id)
  const active = useActiveChapter(chapters.map((c) => c.id))

  const currency = b.currency || site.currency
  const dates = dateRange(b.startDate, b.endDate)
  const consultant = b.consultant?.name
  const dear = b.preparedFor ? `Dear ${b.preparedFor},` : 'Dear traveller,'
  const confirmText = `Hello${consultant ? ` ${consultant.split(' ')[0]}` : ''}, I have read my journey booklet ${b.reference} (${b.title}) and would like to `
  const stats = [
    { value: b.days, label: b.days === 1 ? 'Day' : 'Days' },
    { value: b.stats?.nights, label: b.stats?.nights === 1 ? 'Night' : 'Nights' },
    { value: b.stats?.places, label: b.stats?.places === 1 ? 'Place' : 'Places' },
    { value: b.stats?.km, label: 'Km by road' },
  ].filter((s) => s.value)

  return (
    <div className="bk">
      <a className="skip-link" href="#bk-content">Skip to your journey</a>

      {b.preview && (
        <p className="bk-preview" role="status">
          <i className="bi bi-eye" aria-hidden="true" />Staff preview. This is how the guest will see the booklet; the preview link expires soon.
        </p>
      )}

      <header className="bk-bar">
        <div className="container bk-bar-inner">
          <a className="bk-bar-brand" href="#bk-cover" aria-label={`${site.name}: back to the cover`}>
            <img src={logo} alt="" width="720" height="660" />
          </a>
          {chapters.length > 2 && (
            <nav className="bk-nav" aria-label="Booklet chapters">
              {chapters.map((c) => (
                <a key={c.id} href={`#${anchor(c.id)}`} className={active === c.id ? 'active' : undefined} aria-current={active === c.id ? 'true' : undefined}>
                  {c.label}
                </a>
              ))}
            </nav>
          )}
          <DownloadButton booklet={b} className="bk-bar-pdf" />
        </div>
      </header>

      <main id="bk-content" tabIndex={-1}>
        {/* ---------- Cover ---------- */}
        <section id="bk-cover" className={`bk-cover${b.imageLarge || b.image ? ' has-image' : ''}`} style={b.imageLarge || b.image ? { '--bk-cover': `url('${b.imageLarge || b.image}')` } : undefined}>
          <div className="container bk-cover-inner">
            <img className="bk-cover-logo" src={logo} alt={site.name} width="720" height="660" />
            <p className="eyebrow"><span className="eyebrow-line" aria-hidden="true" />{b.preparedFor ? 'A private journey prepared for' : 'A private journey through Sri Lanka'}</p>
            {b.preparedFor && <p className="bk-cover-for">{b.preparedFor}</p>}
            <h1>{b.title}</h1>
            {b.subtitle && <p className="bk-cover-sub">{b.subtitle}</p>}
            <ul className="bk-cover-facts">
              {dates && <li><i className="bi bi-calendar3" aria-hidden="true" />{dates}</li>}
              {b.duration && <li><i className="bi bi-clock" aria-hidden="true" />{b.duration}</li>}
              {b.travellers && <li><i className="bi bi-people" aria-hidden="true" />{b.travellers}</li>}
              <li><i className="bi bi-bookmark" aria-hidden="true" />Ref. {b.reference}</li>
            </ul>
          </div>
        </section>

        {/* ---------- Welcome letter ---------- */}
        {shown('welcome') && (
          <Chapter id="welcome" tone="light" eyebrow="Welcome" title={<>Your journey, <em>personally</em> planned</>}>
            <div className="bk-letter reveal">
              <p className="bk-letter-dear">{dear}</p>
              <Prose html={b.welcomeNote} />
              <p className="bk-letter-sign">
                {consultant && <span className="bk-signature">{consultant}</span>}
                {b.signOff && <span>{b.signOff}</span>}
              </p>
            </div>
          </Chapter>
        )}

        {/* ---------- At a glance ---------- */}
        {shown('overview') && (
          <Chapter id="overview" tone="light" eyebrow="At a glance" title={<>Your route across the <em>island</em></>}>
            <div className="bk-glance">
              <div className="bk-glance-text reveal">
                {stats.length > 0 && (
                  <dl className="bk-stats">
                    {stats.map((s) => <div key={s.label}><dt>{s.label}</dt><dd>{s.value}</dd></div>)}
                  </dl>
                )}
                {b.highlights?.length > 0 && (
                  <>
                    <h3 className="bk-sub">Highlights</h3>
                    <ul className="check-list">
                      {b.highlights.map((h) => <li key={h}><i className="bi bi-check2-circle" aria-hidden="true" />{h}</li>)}
                    </ul>
                  </>
                )}
                <ol className="bk-mini-plan" aria-label="Days in brief">
                  {b.itinerary?.map((d) => (
                    <li key={d.day}><span>Day {d.day}</span>{d.title}</li>
                  ))}
                </ol>
              </div>
              <TourRouteMap itinerary={b.itinerary} className="bk-map" />
            </div>
          </Chapter>
        )}

        {/* ---------- Day by day ---------- */}
        {shown('itinerary') && (
          <Chapter id="itinerary" tone="dark" eyebrow="Day by day" title={<>{b.duration || 'Your days'} in <em>Sri Lanka</em></>}>
            <ol className="bk-days">
              {b.itinerary.map((day) => <DayCard key={day.day} day={day} />)}
            </ol>
          </Chapter>
        )}

        {/* ---------- Stays ---------- */}
        {shown('hotels') && (
          <Chapter id="hotels" tone="light" eyebrow="Where you’ll stay" title={<>Rest well, <em>wake inspired</em></>}>
            <ul className="bk-stays">
              {b.stays.map((s) => (
                <li key={s.fromDay} className="bk-stay reveal">
                  {s.image ? <img src={s.image} alt="" width="400" height="300" loading="lazy" decoding="async" /> : <i className="bi bi-building" aria-hidden="true" />}
                  <div>
                    <h3>{s.hotel || `Your hotel in ${s.city}`}</h3>
                    <p>
                      {[s.city, plural(s.nights, 'night'), s.checkIn ? `from ${dayDate(s.checkIn)}` : `from day ${s.fromDay}`].filter(Boolean).join(' · ')}
                    </p>
                  </div>
                </li>
              ))}
            </ul>
          </Chapter>
        )}

        {/* ---------- Investment ---------- */}
        {shown('pricing') && (
          <Chapter id="pricing" tone="dark" eyebrow="Your investment" title={<>Clear prices, <em>no surprises</em></>}>
            <div className="bk-pricing">
              {b.prices?.length > 0 && (
                <div className="bk-price-card reveal">
                  <table className="bk-prices">
                    <caption className="sr-only">Prices in {currency}</caption>
                    <tbody>
                      {b.prices.map((p, i) => (
                        <tr key={i}>
                          <th scope="row">{p.label}</th>
                          <td>
                            <strong>{money(p.amount, currency)}</strong>
                            <small>{p.unit === 'per_person' ? 'per person' : 'total'}</small>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                  {b.priceNote && <p className="bk-price-note">{b.priceNote}</p>}
                  {b.validUntil && <p className="bk-valid"><i className="bi bi-hourglass-split" aria-hidden="true" />Prices valid until {longDate(b.validUntil)}</p>}
                </div>
              )}
              <div className="bk-incl reveal">
                {b.inclusions?.length > 0 && (
                  <div>
                    <h3 className="bk-sub">Included</h3>
                    <ul className="check-list">
                      {b.inclusions.map((x) => <li key={x}><i className="bi bi-check-lg" aria-hidden="true" />{x}</li>)}
                    </ul>
                  </div>
                )}
                {b.exclusions?.length > 0 && (
                  <div>
                    <h3 className="bk-sub">Not included</h3>
                    <ul className="check-list bk-excl">
                      {b.exclusions.map((x) => <li key={x}><i className="bi bi-dash-lg" aria-hidden="true" />{x}</li>)}
                    </ul>
                  </div>
                )}
              </div>
            </div>
          </Chapter>
        )}

        {/* ---------- Good to know / Terms ---------- */}
        {shown('good_to_know') && (
          <Chapter id="good_to_know" tone="light" eyebrow="Good to know" title={<>Before you <em>travel</em></>}>
            <Prose html={b.goodToKnow} className="bk-columns reveal" />
          </Chapter>
        )}
        {shown('terms') && (
          <Chapter id="terms" tone="light" eyebrow="Terms & payment" title={<>The <em>fine print</em>, kept simple</>}>
            <Prose html={b.terms} className="bk-columns bk-small reveal" />
          </Chapter>
        )}

        {/* ---------- Next step ---------- */}
        {shown('contact') && (
        <section id={anchor('contact')} data-chapter="contact" className="bk-chapter bk-dark bk-contact" aria-labelledby="bk-contact-title">
          <div className="container bk-container center">
            <img className="bk-contact-logo" src={logo} alt="" width="720" height="660" />
            <p className="eyebrow"><span className="eyebrow-line" aria-hidden="true" />Next step</p>
            <h2 className="section-title" id="bk-contact-title">Ready to make it <em>yours</em>?</h2>
            <p className="lead-muted bk-contact-lead">
              Tell {consultant || 'us'} what you think. Every day can still be changed: more beach, fewer drives, a special dinner. Just say the word.
            </p>
            <div className="hero-actions bk-contact-actions">
              <a className="btn btn-gold" href={waLink(site.whatsapp, `${confirmText}confirm it.`)} target="_blank" rel="noopener noreferrer">
                <i className="bi bi-whatsapp" aria-hidden="true" />Confirm on WhatsApp
              </a>
              <a className="btn btn-ghost" href={waLink(site.whatsapp, `${confirmText}change something: `)} target="_blank" rel="noopener noreferrer">
                <i className="bi bi-pencil" aria-hidden="true" />Ask for a change
              </a>
            </div>
            <ul className="bk-contact-list">
              <li><i className="bi bi-telephone" aria-hidden="true" /><a href={telLink(site.phone)}>{site.phone}</a></li>
              <li><i className="bi bi-envelope" aria-hidden="true" /><a href={mailLink(site.email, `My journey booklet ${b.reference}`)}>{site.email}</a></li>
              <li><i className="bi bi-clock" aria-hidden="true" />{site.hours}</li>
            </ul>
            <p className="bk-ref">{site.name} · Booklet {b.reference}</p>
          </div>
        </section>
        )}
      </main>

      <DownloadButton booklet={b} className="bk-fab" />
    </div>
  )
}
