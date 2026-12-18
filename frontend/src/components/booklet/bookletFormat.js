/** Formatting helpers for the journey booklet page. */

/** 'YYYY-MM-DD' → local Date (no time-zone shift, unlike new Date('2027-01-10')). */
export const parseDate = (iso) => {
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(iso || '')
  return m ? new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3])) : null
}

const fmt = (iso, options) => {
  const d = parseDate(iso)
  return d ? new Intl.DateTimeFormat('en-GB', options).format(d) : ''
}

/** "Tue 12 Jan" */
export const dayDate = (iso) => fmt(iso, { weekday: 'short', day: 'numeric', month: 'short' })

/** "12 January 2027" */
export const longDate = (iso) => fmt(iso, { day: 'numeric', month: 'long', year: 'numeric' })

/** "12 – 24 January 2027", "28 Jan – 6 Feb 2027" */
export const dateRange = (start, end) => {
  const a = parseDate(start)
  const b = parseDate(end)
  if (!a) return ''
  if (!b || +a === +b) return longDate(start)
  const sameMonth = a.getMonth() === b.getMonth() && a.getFullYear() === b.getFullYear()
  const left = sameMonth ? String(a.getDate()) : fmt(start, { day: 'numeric', month: 'short', ...(a.getFullYear() !== b.getFullYear() && { year: 'numeric' }) })
  return `${left} – ${fmt(end, sameMonth ? { day: 'numeric', month: 'long', year: 'numeric' } : { day: 'numeric', month: 'short', year: 'numeric' })}`
}

const MEALS = { breakfast: 'Breakfast', lunch: 'Lunch', dinner: 'Dinner' }

/** ['breakfast', 'dinner'] → "Breakfast & dinner" */
export const mealsText = (meals = []) => {
  const names = meals.map((m) => MEALS[m]).filter(Boolean)
  if (!names.length) return ''
  const text = names.length > 1 ? `${names.slice(0, -1).join(', ')} & ${names.at(-1)}` : names[0]
  return text.charAt(0) + text.slice(1).toLowerCase()
}

export const plural = (n, one, many = `${one}s`) => `${n} ${n === 1 ? one : many}`

/** Hours as "1½ h", "3 h" */
export const hoursText = (h) => {
  if (h == null || h === '') return ''
  const whole = Math.floor(h)
  const half = h - whole >= 0.5
  return `${whole || (half ? '' : 0)}${half ? '½' : ''} h`
}
