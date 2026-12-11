import { useCallback, useEffect, useState } from 'react'

const INITIAL = { overflow: false, index: 0, count: 0, atStart: true, atEnd: false }

/**
 * Prev/next arrows + position dots for a horizontal scroll-snap rail (`.rail` / `.rail-m` in global.css).
 * Renders nothing while the rail fits without scrolling (e.g. the desktop grid layout of a `.rail-m`).
 *
 * <div className="dest-grid rail-m" ref={railRef}>…</div>
 * <RailNav railRef={railRef} label="destination" />
 *
 * `items` selects the snap items inside the rail (default: direct children).
 */
export default function RailNav({ railRef, label = 'item', items = ':scope > *', className = '' }) {
  const [s, setS] = useState(INITIAL)

  const getItems = useCallback(() => [...(railRef.current?.querySelectorAll(items) || [])], [railRef, items])

  const measure = useCallback(() => {
    const rail = railRef.current
    if (!rail) return
    const els = getItems()
    const start = rail.getBoundingClientRect().left + (parseFloat(getComputedStyle(rail).paddingLeft) || 0)
    let index = 0
    let best = Infinity
    els.forEach((el, i) => {
      const d = Math.abs(el.getBoundingClientRect().left - start)
      if (d < best) [best, index] = [d, i]
    })
    const atEnd = rail.scrollLeft + rail.clientWidth >= rail.scrollWidth - 4
    const next = {
      overflow: rail.scrollWidth > rail.clientWidth + 4,
      index: atEnd ? els.length - 1 : index,
      count: els.length,
      atStart: rail.scrollLeft <= 4,
      atEnd,
    }
    setS((prev) => (Object.keys(next).every((k) => prev[k] === next[k]) ? prev : next))
  }, [railRef, getItems])

  useEffect(() => {
    const rail = railRef.current
    if (!rail) return
    let frame = 0
    const onScroll = () => {
      cancelAnimationFrame(frame)
      frame = requestAnimationFrame(measure)
    }
    measure()
    rail.addEventListener('scroll', onScroll, { passive: true })
    const ro = new ResizeObserver(onScroll)
    ro.observe(rail)
    // items change when data loads or a filter tab is chosen
    const mo = new MutationObserver(onScroll)
    mo.observe(rail, { childList: true, subtree: true })
    return () => {
      cancelAnimationFrame(frame)
      rail.removeEventListener('scroll', onScroll)
      ro.disconnect()
      mo.disconnect()
    }
  }, [railRef, measure])

  const go = (dir) => {
    const rail = railRef.current
    const target = getItems()[Math.min(Math.max(s.index + dir, 0), s.count - 1)]
    if (!rail || !target) return
    const pad = parseFloat(getComputedStyle(rail).paddingLeft) || 0
    const left = target.getBoundingClientRect().left - rail.getBoundingClientRect().left + rail.scrollLeft - pad
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches
    rail.scrollTo({ left, behavior: reduce ? 'auto' : 'smooth' })
  }

  if (!s.overflow) return null

  return (
    <div className={`rail-nav ${className}`}>
      <button type="button" className="rail-btn" onClick={() => go(-1)} disabled={s.atStart} aria-label={`Previous ${label}`}>
        <i className="bi bi-arrow-left" aria-hidden="true" />
      </button>
      <span className="rail-dots" aria-hidden="true">
        {Array.from({ length: s.count }, (_, i) => <span key={i} className={i === s.index ? 'on' : ''} />)}
      </span>
      <span className="sr-only" aria-live="polite">{`${label} ${s.index + 1} of ${s.count}`}</span>
      <button type="button" className="rail-btn" onClick={() => go(1)} disabled={s.atEnd} aria-label={`Next ${label}`}>
        <i className="bi bi-arrow-right" aria-hidden="true" />
      </button>
    </div>
  )
}
