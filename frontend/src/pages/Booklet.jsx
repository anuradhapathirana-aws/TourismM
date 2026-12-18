import { useEffect } from 'react'
import { Link, useLocation, useParams } from 'react-router-dom'
import { useApi } from '@/hooks/useApi'
import { usePageTitle } from '@/hooks/usePageTitle'
import { useSite } from '@/context/SiteContext'
import { getBooklet } from '@/services/api'
import { waLink } from '@/utils/format'
import PageLoader from '@/components/ui/PageLoader'
import BookletView from '@/components/booklet/BookletView'
import { prepareForPrint } from '@/components/booklet/print'
import logo from '@/assets/images/LG-crop.jpg'

/**
 * Head tags for a private page: not indexed, and the token in the URL is never sent as a Referer
 * when the guest follows a link (WhatsApp, maps …). Restored when leaving the page.
 */
function usePrivatePage() {
  useEffect(() => {
    const added = [
      ['robots', 'noindex, nofollow, noarchive'],
      ['referrer', 'no-referrer'],
    ].map(([name, content]) => {
      const meta = document.createElement('meta')
      meta.name = name
      meta.content = content
      document.head.appendChild(meta)
      return meta
    })
    return () => added.forEach((meta) => meta.remove())
  }, [])
}

/**
 * Server PDF mode (?pdf=1, opened by Browsershot): once the booklet is on screen, load everything and
 * raise window.bookletReady, which the PDF job waits for before printing. A no-op for guests.
 */
function usePdfSignal(ready, search) {
  useEffect(() => {
    if (!ready || !new URLSearchParams(search).has('pdf')) return
    let live = true
    prepareForPrint().then(() => { if (live) window.bookletReady = true })
    return () => { live = false }
  }, [ready, search])
}

/** Full-screen message for "not found" / "expired" / errors, in the booklet's dark style. */
function BookletMessage({ eyebrow, title, children }) {
  const site = useSite()
  return (
    <main id="main" className="bk-message section-dark">
      <div className="container">
        <img className="bk-message-logo" src={logo} alt={site.name} width="720" height="660" />
        <p className="eyebrow"><span className="eyebrow-line" aria-hidden="true" />{eyebrow}</p>
        <h1>{title}</h1>
        {children}
      </div>
    </main>
  )
}

/**
 * /booklet/:token: a guest's personalised journey plan (private link sent by the consultant).
 * Rendered outside the site Layout: it reads like a document, with its own slim top bar.
 */
export default function Booklet() {
  const { token } = useParams()
  const { search } = useLocation()
  const site = useSite()
  const { data, loading, error } = useApi(() => getBooklet(token, search), [token, search])
  usePrivatePage()
  usePdfSignal(data?.status === 'ok', search)
  usePageTitle(data?.booklet ? data.booklet.title : 'Your journey booklet')

  if (loading) return <PageLoader />

  const askUs = (text) => (
    <div className="hero-actions">
      <a className="btn btn-gold" href={waLink(site.whatsapp, text)} target="_blank" rel="noopener noreferrer">
        <i className="bi bi-whatsapp" aria-hidden="true" />Message us on WhatsApp
      </a>
      <Link className="btn btn-ghost" to="/">Visit our website</Link>
    </div>
  )

  if (error) {
    return (
      <BookletMessage eyebrow="Journey booklet" title="We couldn’t open your booklet">
        <p className="section-sub left" role="alert">
          {error.tooMany ? error.message : 'Please check your internet connection and refresh the page.'} If it keeps happening, message us and we will send it again.
        </p>
        {askUs('Hello, I could not open my journey booklet. Could you send it again?')}
      </BookletMessage>
    )
  }
  if (data?.status === 'expired') {
    return (
      <BookletMessage eyebrow="Journey booklet" title="This link has expired">
        <p className="section-sub left">For your privacy, booklet links work for a limited time. Message us and we will send you a fresh one, with up-to-date prices.</p>
        {askUs('Hello, my journey booklet link has expired. Could you send me a new one?')}
      </BookletMessage>
    )
  }
  if (data?.status !== 'ok') {
    return (
      <BookletMessage eyebrow="Journey booklet" title="Booklet not found">
        <p className="section-sub left">Please check that you opened the full link from our message. Links are long and sometimes get cut when copied.</p>
        {askUs('Hello, I could not open my journey booklet link.')}
      </BookletMessage>
    )
  }

  return <BookletView booklet={data.booklet} />
}
