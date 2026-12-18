/**
 * Gets the page ready for paper: every lazy photo loaded, every scroll animation finished and the
 * web fonts in. Used by the browser's "Save as PDF" and by the server PDF (Browsershot opens the page
 * with ?pdf=1 and waits for window.bookletReady).
 */
export async function prepareForPrint() {
  const images = [...document.querySelectorAll('.bk img')]
  images.forEach((img) => { img.loading = 'eager' })
  document.querySelectorAll('.bk .reveal').forEach((el) => el.classList.add('in'))
  await Promise.race([
    Promise.all([
      document.fonts?.ready,
      ...images.map((img) => (img.complete ? null : new Promise((done) => { img.onload = img.onerror = done }))),
    ]),
    new Promise((done) => setTimeout(done, 8000)),
  ])
}
