// Edition colours (owner request 2026-12-07): every edition keeps the ZionEX artwork and navy tile, with its own accent
// in place of the Suite's teal (the Z diagonal, the pale squares and "EX"), so the products are told apart by colour as
// well as name. Colours: brand.json "editions". Writes server/public/brand/<edition>/ (SVGs and PNG icons); the server
// uses them on an edition copy (Edition::applyBrand) and the till and back-office builds copy them in (PRODUCT_EDITION).
// Run from the pos folder: npm run brand:editions (npm run brand runs it too).
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { chromium } from '@playwright/test'

const here = dirname(fileURLToPath(import.meta.url))
const root = resolve(here, '../..')
const src = join(root, 'branding/product')
const brand = JSON.parse(readFileSync(join(src, 'brand.json'), 'utf8'))
const base = brand.editions.suite
const files = ['mark.svg', 'mark-flat.svg', 'mark-mono.svg', 'logo.svg', 'logo-dark.svg', 'logo-mono.svg']

/** The artwork with the Suite's teal family swapped for an edition's colours. */
export function recolour(svg, c) {
  const map = { [base.accent]: c.accent, [base.light]: c.light, [base.pale]: c.pale }
  // The app icon's tile takes a dark shade of the edition's colour too, so icons differ at taskbar size. Only the
  // tile gradient changes: navy elsewhere ("Zion", the squares on light backgrounds) stays the family's.
  return svg.replace(/#[0-9A-Fa-f]{6}/g, (hex) => map[hex.toUpperCase()] ?? hex)
    .replace(/(<linearGradient id="zx-tile"[^>]*>)(.*?)(<\/linearGradient>)/, (_, open, stops, close) =>
      open + stops.replace(base.tile[0], c.tile[0]).replace(base.tile[1], c.tile[1]) + close)
}

const browser = await chromium.launch()
const page = await browser.newPage()
async function png(svg, size, { pad = 0, background = 'transparent' } = {}) {
  const inner = Math.round(size * (1 - 2 * pad))
  await page.setViewportSize({ width: size, height: size })
  await page.setContent(`<html><body style="margin:0;width:${size}px;height:${size}px;display:grid;place-items:center;background:${background}">
    <div style="width:${inner}px;height:${inner}px">${svg.replace('<svg ', `<svg width="${inner}" height="${inner}" `)}</div></body></html>`)
  return page.screenshot({ omitBackground: background === 'transparent', type: 'png' })
}

for (const [key, c] of Object.entries(brand.editions)) {
  if (key === 'suite') continue // the Suite is the master artwork in server/public/brand itself
  const out = join(root, 'server/public/brand', key)
  mkdirSync(out, { recursive: true })
  for (const f of files) writeFileSync(join(out, f), recolour(readFileSync(join(src, f), 'utf8'), c))
  const mark = recolour(readFileSync(join(src, 'mark.svg'), 'utf8'), c)
  writeFileSync(join(out, 'favicon.svg'), mark)
  writeFileSync(join(out, 'favicon-32.png'), await png(mark, 32))
  writeFileSync(join(out, 'apple-touch-icon.png'), await png(mark, 180, { pad: 0.06, background: c.tile[1] }))
  writeFileSync(join(out, 'icon-192.png'), await png(mark, 192))
  writeFileSync(join(out, 'icon-512.png'), await png(mark, 512))
  writeFileSync(join(out, 'icon-maskable-512.png'), await png(mark, 512, { pad: 0.1, background: c.tile[1] }))
}
await browser.close()
console.log(`Edition artwork written to server/public/brand/<edition> (${Object.keys(brand.editions).length - 1} editions)`)
