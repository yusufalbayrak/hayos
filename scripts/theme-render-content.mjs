// Canli sayfalarin rendered main HTML'ini alir (WPBakery/Elementor vb. icin).
// Kullanim: node scripts/theme-render-content.mjs --pages-json=/tmp/pages.json --out=/tmp/content.json [--width=1440]
import { chromium } from 'playwright'
import fs from 'node:fs'

const args = Object.fromEntries(process.argv.slice(2).map((a) => {
  const i = a.indexOf('=')
  return i === -1 ? [a.replace(/^--/, ''), '1'] : [a.slice(2, i), a.slice(i + 1)]
}))
if (!args['pages-json'] || !args.out) {
  console.error('Kullanim: node scripts/theme-render-content.mjs --pages-json=/tmp/pages.json --out=/tmp/content.json')
  process.exit(2)
}
const pages = JSON.parse(fs.readFileSync(args['pages-json'], 'utf8'))
const width = Number(args.width || 1440), height = Number(args.height || 900)
const channel = process.env.HAYOS_BROWSER_CHANNEL || 'chrome'
let browser
try { browser = await chromium.launch({ headless: true, channel }) } catch { browser = await chromium.launch({ headless: true }) }
const result = {}
try {
  const page = await browser.newPage({ viewport: { width, height }, deviceScaleFactor: 1 })
  for (const item of pages) {
    const out = { slug: item.slug, url: item.url, ok: false }
    try {
      await page.goto(item.url, { waitUntil: 'load', timeout: 25000 }).catch(() => {})
      await page.waitForTimeout(700)
      // RevSlider/The7 hero: slider ancak gorseller yuklendikten sonra gorunur olur.
      await page.waitForFunction(() => {
        const wrap = document.querySelector('#main-slideshow rs-module-wrap')
        return !wrap || getComputedStyle(wrap).visibility === 'visible'
      }, { timeout: 6000 }).catch(() => {})
      await page.waitForTimeout(1200)
      const data = await page.evaluate(() => {
        const main = document.querySelector('main#main-content') || document.querySelector('main#main') || document.querySelector('main') || document.querySelector('#main')
        document.querySelectorAll('iframe[data-litespeed-src], iframe[data-src]').forEach((f) => {
          const real = f.getAttribute('data-litespeed-src') || f.getAttribute('data-src')
          if (real && (!f.getAttribute('src') || f.getAttribute('src') === 'about:blank' || f.getAttribute('src').startsWith('data:'))) f.setAttribute('src', real)
        })
        document.querySelectorAll('img').forEach((img) => {
          const lazy = img.getAttribute('data-lazyload') || img.getAttribute('data-litespeed-src') || img.getAttribute('data-src')
          const src = img.getAttribute('src') || ''
          if (lazy && (!src || src.startsWith('data:') || /dummy\.png(?:\?|$)/i.test(src))) img.setAttribute('src', lazy)
          if (img.currentSrc && !/dummy\.png(?:\?|$)/i.test(img.currentSrc)) img.setAttribute('src', img.currentSrc)
        })
        const astraContent = document.querySelector('.entry-content')
        const pageEl = document.querySelector('#page')
        // RevSlider JS calistiktan sonra katman konumlarini hesaplayip stiller.
        // JS'siz statik snapshot'ta ayni gorunum icin hesaplanmis stilleri satir icine al.
        const slideshow = document.querySelector('#main-slideshow')
        if (slideshow) {
          const bakeProps = ['position', 'top', 'right', 'bottom', 'left', 'width', 'height', 'min-width', 'min-height', 'max-width', 'max-height', 'transform', 'transform-origin', 'opacity', 'visibility', 'display', 'z-index', 'overflow', 'font-family', 'font-size', 'font-weight', 'font-style', 'line-height', 'letter-spacing', 'text-align', 'text-transform', 'color', 'background-color', 'background-image', 'background-size', 'background-position', 'background-repeat', 'padding', 'margin', 'border', 'border-radius', 'white-space', 'box-sizing', 'pointer-events', 'cursor', 'flex', 'justify-content', 'align-items', 'text-shadow', 'filter']
          const bake = (el) => {
            const cs = getComputedStyle(el)
            for (const p of bakeProps) {
              const v = cs.getPropertyValue(p)
              if (v !== '') el.style.setProperty(p, v)
            }
          }
          bake(slideshow)
          slideshow.querySelectorAll('*').forEach(bake)
        }
        const mobileBar = document.querySelector('body > .mobile-contact-bar, body > .mobile-contact-bar-wrap')
        let the7PageHtml = (pageEl ? pageEl.innerHTML : '') + (mobileBar ? mobileBar.outerHTML : '')
        the7PageHtml = the7PageHtml
          .replace(/(?:https?:)?\/\/(?:www\.)?grafinmedya\.com/gi, location.origin)
          .replace(/http:\/\/127\.0\.0\.1:8899/gi, location.origin)
        return {
          the7_page_html: the7PageHtml,
          body_class: document.body ? document.body.className : '',
          main_id: main ? main.id : '',
          main_class: main ? main.className : '',
          main_role: main ? main.getAttribute('role') || '' : '',
          main_html: main ? main.innerHTML : '',
          astra_html: astraContent ? astraContent.innerHTML : '',
          styles: Array.from(document.querySelectorAll('style')).map((s) => s.textContent || '').filter((t) => t.trim() !== '').slice(0, 80),
          stylesheets: Array.from(document.querySelectorAll('link[rel~="stylesheet"]')).map((l) => l.href).filter(Boolean),
          has_woodmart: /woodmart/i.test(document.body ? document.body.className : '') || !!document.querySelector('.wd-page-wrapper, .whb-header'),
        }
      })
      Object.assign(out, data, { ok: true })
    } catch (e) {
      out.error = String(e && e.message ? e.message : e).slice(0, 200)
    }
    result[item.slug] = out
  }
} finally {
  await browser.close()
}
fs.writeFileSync(args.out, JSON.stringify(result))
console.log(JSON.stringify({ ok: true, count: Object.keys(result).length, out: args.out }))
