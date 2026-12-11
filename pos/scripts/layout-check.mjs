// Layout check (owner 2026-11-08, after the side-menu look broke unnoticed; moved to the new back office in part 43, when
// the classic one was switched off): opens real back-office pages in every look (menu across the top, side menu) at
// desktop and laptop sizes, scrolls, and fails if a layout rule is broken:
//   - the page scrolls sideways,
//   - a list is squashed (its table shorter than a third of the window while it has rows to show),
//   - the menu is out of reach after scrolling (the bar across the top, or the side menu),
//   - a menu panel opens outside the window,
//   - a bar pinned to the top or bottom of a page (save bar, Ask box, Settings bar…) does not reach that edge and both
//     sides: the page then shows beneath or beside it ("hangs"; owner reports 2026-11-26, 2026-12-04). Short pages get a
//     tall spacer for the measurement, so every pinned bar is checked whether or not the page has enough to scroll.
// Run from the pos folder with the dev server on 8010: npm run check:layout. Signs in with the development owner from
// the git-ignored .local-secrets/dev-owner.txt (nothing printed). Run it after any change to the look, menus or lists.
import { createHmac } from 'node:crypto'
import { readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { chromium } from '@playwright/test'

const here = dirname(fileURLToPath(import.meta.url))
const base = process.env.LAYOUT_BASE ?? 'http://127.0.0.1:8010'
const secrets = Object.fromEntries(readFileSync(resolve(here, '../../.local-secrets/dev-owner.txt'), 'utf8').split(/\r?\n/)
  .map((l) => l.match(/^([a-z_]+):\s*(.+)$/)).filter(Boolean).map((m) => [m[1], m[2].trim()]))
const PAGES = ['/office/products', '/office/audit-log', '/office/profile', '/office/stock/movements', '/office/sales', '/office/customers/new',
  '/office/invoices', '/office/adjustments', '/office/shifts', '/office/stock', '/office/counts', // these five: each list's Filters (or Item) panel
  '/office/ask', '/office/settings', // the Ask box pinned to the bottom, the Settings bar to the top
  '/office/review-queue'] // its Details and Resolve buttons in each row (2026-12-11)
const LOOKS = ['top', 'side']
const SIZES = [[1920, 1000], [1366, 720], [1280, 720], [390, 800]] // desktop, laptop, phone (a phone always gets the side menu)

function totp(secret) {
  const a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; let bits = ''
  for (const c of secret.replace(/=+$/, '').toUpperCase()) bits += a.indexOf(c).toString(2).padStart(5, '0')
  const key = Buffer.from(bits.match(/.{8}/g).map((b) => parseInt(b, 2))); const ctr = Buffer.alloc(8)
  ctr.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30000))); const h = createHmac('sha1', key).update(ctr).digest(); const o = h[h.length - 1] & 15
  return String((h.readUInt32BE(o) & 0x7fffffff) % 1_000_000).padStart(6, '0')
}

const browser = await chromium.launch()
const page = await browser.newPage({ viewport: { width: 1920, height: 1000 } })
await page.goto(`${base}/office/sign-in`)
await page.locator('input[autocomplete=username]').fill(secrets.email)
await page.locator('input[type=password]').fill(secrets.password)
await page.getByRole('button', { name: 'Sign in', exact: true }).click()
const code = page.locator('input[autocomplete="one-time-code"], input[inputmode="numeric"]').first()
await code.waitFor({ timeout: 15000 }); await code.fill(totp(secrets.totp_secret)); await code.press('Enter')
await page.waitForURL(/\/office\/(?!sign-in)/, { timeout: 20000 }).catch(async (e) => {
  await page.screenshot({ path: resolve(here, '../../.local-secrets/layout-check-signin.png') }) // git-ignored folder: never committed
  throw new Error('Sign-in did not finish; see .local-secrets/layout-check-signin.png. ' + e.message)
})

/** The look, as the person's menu sets it (saved for the account): menu across the top or at the side. */
const chooseLook = async (look) => {
  await page.evaluate(async (l) => {
    const xsrf = decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='))?.slice(11) ?? '')
    await fetch('/office-api/prefs', { method: 'POST', credentials: 'same-origin', body: JSON.stringify({ office_look: l }),
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf } })
  }, look)
}

const problems = []
try {
  for (const look of LOOKS) {
    await chooseLook(look)
    for (const [w, h] of SIZES) {
      await page.setViewportSize({ width: w, height: h })
      for (const path of PAGES) {
        await page.goto(base + path); await page.waitForLoadState('networkidle')
        await page.getByRole('navigation', { name: 'Menu' }).waitFor({ timeout: 15000 }).catch(() => problems.push(`${look} ${w}×${h} ${path}: no menu`))
        await page.waitForTimeout(400)
        await page.mouse.move(w / 2, h / 2); await page.mouse.wheel(0, 900); await page.waitForTimeout(400)
        const r = await page.evaluate(() => {
          const table = document.querySelector('main table, [role=main] table, table')
          const rows = table ? table.querySelectorAll('tbody tr').length : 0
          // Squashed = the list's own box hides rows (it scrolls inside); a short list shown whole is fine.
          let box = table?.parentElement; while (box && box.tagName !== 'MAIN' && !/(auto|scroll)/.test(getComputedStyle(box).overflowY)) box = box.parentElement
          const hidden = !!box && box.tagName !== 'MAIN' && box.scrollHeight > box.clientHeight + 2 && !box.contains(document.querySelector('[role=region][aria-label=Save]'))
          const nav = document.querySelector('nav[aria-label="Menu"]')
          const n = nav ? nav.getBoundingClientRect() : null
          // Every bar pinned to the top or bottom of its page (position: sticky, at least 60% of the page wide) is flush
          // with that edge and both sides while the page scrolls under it.
          const edges = []
          for (const el of document.querySelectorAll('body *')) {
            const cs = getComputedStyle(el)
            if (cs.position !== 'sticky' || !el.offsetParent || el.closest('[role=dialog], table')) continue
            const side = cs.bottom !== 'auto' ? 'bottom' : cs.top !== 'auto' ? 'top' : null
            let sc = el.parentElement; while (sc && sc !== document.body && !/(auto|scroll)/.test(getComputedStyle(sc).overflowY)) sc = sc.parentElement
            if (!side || !sc || sc === document.body || el.getBoundingClientRect().width < sc.clientWidth * 0.6) continue
            const spacer = document.createElement('div'); spacer.style.cssText = 'height: 3000px; flex: none'
            const was = sc.scrollTop
            const o = sc.getBoundingClientRect()
            const left = o.left + sc.clientLeft, right = left + sc.clientWidth, top = o.top + sc.clientTop, bottom = top + sc.clientHeight
            // Scrolled so the bar's own column has started above the window: a sticky bar never leaves its column, so
            // above that point it simply sits in its place (My profile on a phone, under the menu of the page).
            if (side === 'bottom') { el.before(spacer); sc.scrollTop = 0; sc.scrollTop = Math.max(0, el.parentElement.getBoundingClientRect().top - top + 1) }
            else { el.after(spacer); sc.scrollTop = 1500 }
            const b = el.getBoundingClientRect()
            const gap = Math.round(side === 'bottom' ? bottom - b.bottom : b.top - top)
            // A bar inside a column (My profile: menu on the left) reaches the column's edges, not the page's.
            const box = el.parentElement.getBoundingClientRect(), pad = getComputedStyle(sc)
            const inL = Math.max(0, box.left - left - parseFloat(pad.paddingLeft)), inR = Math.max(0, right - box.right - parseFloat(pad.paddingRight))
            const sides = Math.round(Math.max(b.left - left - inL, right - b.right - inR))
            if (Math.abs(gap) > 1 || sides > 1) edges.push(`${el.getAttribute('aria-label') ?? el.tagName.toLowerCase()} pinned to the ${side} is ${gap}px from it and ${sides}px from a side`)
            spacer.remove(); sc.scrollTop = was
          }
          // The top row's controls (search, Create, industry, bell, your name) never cover one another.
          const ctl = [...(document.querySelector('header')?.querySelectorAll('button, input, select') ?? [])].map((e) => e.getBoundingClientRect()).filter((r) => r.width && r.height)
          const overlap = ctl.some((a, i) => ctl.some((b, j) => j > i && a.left < b.right - 1 && b.left < a.right - 1 && a.top < b.bottom - 1 && b.top < a.bottom - 1 && !(a.left >= b.left && a.right <= b.right) && !(b.left >= a.left && b.right <= a.right)))
          return { sideways: document.documentElement.scrollWidth - innerWidth, innerHeight, innerWidth, rows, edges, overlap, hidden, boxHeight: box ? box.clientHeight : 0,
            table: table ? table.getBoundingClientRect().height : null, nav: n ? { top: n.top, bottom: n.bottom, left: n.left, right: n.right } : null }
        })
        const where = `${look} ${w}×${h} ${path}`
        if (r.sideways > 1) problems.push(`${where}: the page scrolls sideways by ${r.sideways}px`)
        if (r.overlap) problems.push(`${where}: controls in the top row cover one another`)
        for (const e of r.edges) problems.push(`${where}: ${e}`)
        if (r.table !== null && r.rows > 5 && r.hidden && r.boxHeight < r.innerHeight / 3) problems.push(`${where}: list squashed to ${Math.round(r.boxHeight)}px, hiding rows`)
        if (look === 'side' && r.nav && (r.nav.bottom < 100 || r.nav.left < 0)) problems.push(`${where}: the side menu is out of reach after scrolling`)
        if (look === 'top' && r.nav && (r.nav.bottom < 0 || r.nav.top > r.innerHeight)) problems.push(`${where}: the menu bar is off the screen`)
        const filters = page.getByRole('button', { name: /^(Filters|Item)\b/ }).first()
        if (await filters.isVisible().catch(() => false)) {
          // The Filters panel fits the window and its Apply is always in view (owner report 2026-12-03: Apply was off-screen).
          await filters.click(); await page.waitForTimeout(400)
          const panel = await page.locator('[role=dialog]:visible').last().boundingBox().catch(() => null)
          const apply = await page.getByRole('button', { name: 'Apply', exact: true }).boundingBox().catch(() => null)
          if (!panel) problems.push(`${where}: the Filters panel did not open`)
          else if (panel.x < -1 || panel.x + panel.width > w + 1) problems.push(`${where}: the Filters panel runs past the window's edge`)
          if (!apply || apply.y + apply.height > h + 1 || apply.x + apply.width > w + 1) problems.push(`${where}: Apply in the Filters panel is out of view`)
          const wide = await page.evaluate(() => { const d = [...document.querySelectorAll('[role=dialog]')].pop(); return d ? d.scrollWidth - d.clientWidth : 0 })
          if (wide > 1) problems.push(`${where}: the Filters panel's fields are wider than the panel by ${wide}px`)
          if (process.env.LAYOUT_SHOTS) await page.screenshot({ path: resolve(process.env.LAYOUT_SHOTS, `${look}-${w}x${h}${path.replaceAll('/', '-')}-filters.png`) })
          await page.keyboard.press('Escape'); await page.waitForTimeout(250)
        }
        if (path === PAGES[0]) {
          // Each area of the menu opens its panel inside the window.
          const tabs = page.getByRole('navigation', { name: 'Menu' }).getByRole('button')
          for (let i = 0; i < await tabs.count(); i++) {
            const tab = tabs.nth(i)
            const name = ((await tab.getAttribute('aria-label')) ?? (await tab.textContent()) ?? '').trim()
            if (!(await tab.isVisible()) || /^(Home|To-do|Recent|Favourites|Create)\b/.test(name)) continue
            await tab.click(); await page.waitForTimeout(300)
            const panel = await page.locator('[role=dialog]:visible, [role=navigation][aria-label]:not([aria-label="Menu"]):visible').last().boundingBox().catch(() => null)
            if (panel && (panel.x < 0 || panel.x + panel.width > w + 1 || panel.y < 0)) problems.push(`${where}: menu "${name}" opens outside the window`)
            await page.keyboard.press('Escape'); await page.waitForTimeout(150)
          }
        }
      }
    }
  }
} finally {
  await chooseLook('top').catch(() => undefined) // back to the default look for the next person using this dev account
  await browser.close()
}
if (problems.length) {
  console.error(`Layout check: ${problems.length} problem(s)\n - ` + problems.join('\n - '))
  process.exit(1)
}
console.log(`Layout check passed: ${LOOKS.length} looks × ${SIZES.length} sizes × ${PAGES.length} pages`)
