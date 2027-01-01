// Ekran goruntusu alir: node scripts/theme-screenshot.mjs --url=... --out=... [--width=1440] [--height=900] [--full]
import { chromium } from 'playwright'

const args = Object.fromEntries(process.argv.slice(2).map((a) => {
  const i = a.indexOf('=')
  return i === -1 ? [a.replace(/^--/, ''), '1'] : [a.slice(2, i), a.slice(i + 1)]
}))
if (!args.url || !args.out) {
  console.error('Kullanim: node scripts/theme-screenshot.mjs --url=https://... --out=/tmp/shot.png [--width=1440] [--height=900] [--full]')
  process.exit(2)
}
const width = Number(args.width || 1440)
const height = Number(args.height || 900)
const channel = process.env.HAYOS_BROWSER_CHANNEL || 'chrome'
let browser
 try {
  browser = await chromium.launch({ headless: true, channel })
} catch {
  browser = await chromium.launch({ headless: true })
}
try {
  const page = await browser.newPage({ viewport: { width, height }, deviceScaleFactor: 1 })
  await page.goto(args.url, { waitUntil: 'networkidle', timeout: 45000 }).catch(() => {})
  await page.waitForTimeout(800)
  await page.screenshot({ path: args.out, fullPage: Boolean(args.full) })
  console.log(JSON.stringify({ ok: true, out: args.out, width, height }))
} finally {
  await browser.close()
}
