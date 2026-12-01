import { expect, test, type Route } from '@playwright/test'
import { pbkdf2Sync, randomBytes } from 'node:crypto'

/**
 * The customer screen (owner 2026-11-29): a second window on the same computer (?display=customer) shows the welcome,
 * each item as it is rung up and the total, then what was paid and the change, then thank you.
 */

const salt = randomBytes(16)
const grant = {
  v: 1, id: 'g1', tenant_id: 't1', device_id: 'dev-1', till_id: 'till-1', user_id: 'u-esi', user_name: 'Esi Cashier', username: 'esi',
  issued_at: new Date().toISOString(), expires_at: new Date(Date.now() + 72 * 3600_000).toISOString(),
  pin: { alg: 'PBKDF2-SHA256', iterations: 1000, salt: salt.toString('base64'), hash: pbkdf2Sync('482613', salt, 1000, 32, 'sha256').toString('base64') },
  sig: 'server-signature',
}
const catalog = {
  version: 'v1', generated_at: new Date().toISOString(),
  products: [{
    id: 'p-milo', sku: 'MILO-400', name: 'Milo 400g tin', track_stock: true, on_hand: '10.000', tax: [{ code: 'VAT', name: 'VAT', rate_bp: 1500 }],
    units: [{ id: 'pu-milo', uom_code: 'PC', uom_name: 'Piece', decimals: 0, factor: '1.000000', is_base: true, barcodes: ['200000900'] }],
    prices: [{ price_list_id: 'pl-retail', product_uom_id: 'pu-milo', min_qty: '1.000', amount_minor: 5000, starts_at: null, ends_at: null }],
  }],
}
const shift = { id: 'shift-1', status: 'open', opened_at: new Date().toISOString(), opened_by: 'Esi Cashier', opening_float_minor: 0,
  expected_cash_minor: null, counted_cash_minor: null, over_short_minor: null }
const bootstrap = {
  company: { name: 'Demo Ltd', currency: 'GHS', exponent: 2, timezone: 'Africa/Accra', legal_name: null, tin: null, vat_no: null },
  branch: { id: 'b1', code: 'HQ', name: 'Head Office', address: null, phone: null },
  till: { id: 'till-1', code: 'T01', name: 'Till 1', warehouse: 'Main' }, device: { id: 'dev-1', name: 'Front PC', receipt_series: 'A' },
  user: { id: 'u-esi', name: 'Esi Cashier' },
  price_lists: [{ id: 'pl-retail', code: 'RETAIL', name: 'Retail', prices_include_tax: true, is_default: true }],
  receipt_footer: 'Thank you', shift, last_device_seq: 0, catalog_version: 'v1', server_time: new Date().toISOString(), momo_confirm: 'manual',
  brand: { color: '#7A1F5C', on_color: '#FFFFFF', logo_url: null, logo_dark_url: null, icon_url: '', receipt_logo: false, powered_by: null, product: 'ZionEX', trading_name: 'Adom Mart Kasoa' },
}


test('shows the customer their sale on a second screen, live, from welcome to change', async ({ page, context }) => {
  const json = (route: Route, status: number, body: unknown) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) })
  await context.route('**/up', (r) => r.fulfill({ status: 200, body: 'ok' }))
  await context.route('**/api/v1/**', async (route) => {
    const req = route.request()
    const path = new URL(req.url()).pathname.replace('/api/v1/', '')
    switch (`${req.method()} ${path}`) {
      case 'POST devices/enroll': return json(route, 201, { device_id: 'dev-1', token: 'device-token', kind: 'pos' })
      case 'POST pos/login': return json(route, 200, { token: 'staff-token', expires_at: null, user: { id: 'u-esi', name: 'Esi Cashier' }, offline_grant: grant })
      case 'GET pos/bootstrap': return json(route, 200, bootstrap)
      case 'GET pos/catalog': return json(route, 200, catalog)
      case 'GET pos/customers': return json(route, 200, { version: 'c1', customers: [] })
      case 'POST pos/sales': {
        const b = req.postDataJSON()
        return json(route, 201, { replayed: false, sale: { id: b.id, receipt_no: 'HQ-T01A-000001', device_seq: b.device_seq, status: 'posted', occurred_at: b.occurred_at,
          cashier: 'Esi Cashier', currency: 'GHS', prices_include_tax: true, ...b.totals, paid_minor: 5000, change_minor: 5000, tax_breakdown: [], lines: [],
          payments: [{ method: 'cash', amount_minor: 5000, tendered_minor: 10000, reference: null }] } })
      }
    }
    return json(route, 404, { error: 'not_found', detail: path })
  })

  await page.goto('/')
  await page.getByPlaceholder('ABCD-EFGH-JKMN').fill('ABCD-EFGH-JKMN')
  await page.getByRole('button', { name: 'Enrol this device' }).click()
  await page.getByLabel('Username').fill('esi')
  await page.getByLabel('PIN', { exact: true }).fill('482613')
  await page.getByRole('button', { name: 'OK' }).click()
  await expect(page.getByLabel('Scan or search')).toBeVisible()

  // The customer screen: another window of this browser, on the same address.
  const screen = await context.newPage()
  await screen.goto('/?display=customer')
  const cd = screen.getByRole('main', { name: 'Customer screen' })
  await expect(cd).toContainText('Welcome to Adom Mart Kasoa') // the branch's trading name

  const scan = page.getByLabel('Scan or search')
  await scan.fill('200000900')
  await scan.press('Enter')
  await expect(cd.getByRole('list', { name: 'Your items' })).toContainText('Milo 400g tin')
  await expect(cd.getByRole('complementary', { name: 'To pay' })).toContainText('50.00')
  await expect(cd).toContainText('Adom Mart Kasoa')
  await expect(screen.locator('.cd')).toHaveCSS('--cd-brand', '#7A1F5C')

  await page.keyboard.press('F12')
  const pay = page.getByRole('dialog', { name: 'Payment' })
  // Part paid: the customer sees what is paid and what is still to pay.
  await pay.getByRole('textbox', { name: /Cash received/ }).fill('20')
  await pay.getByRole('button', { name: 'Add cash' }).click()
  await expect(cd.getByRole('complementary', { name: 'To pay' })).toContainText('To pay')
  await expect(cd.getByRole('complementary', { name: 'To pay' })).toContainText('30.00')
  await pay.getByRole('textbox', { name: /Cash received/ }).fill('80')
  await pay.getByRole('button', { name: 'Add cash' }).click()
  // Paid in full: the sale completes by itself, and the customer is thanked with their change.
  await expect(cd).toContainText('Thank you!')
  await expect(cd).toContainText('Your change')
  await expect(cd.locator('.cd-sums')).toContainText(/Paid\s*GH₵\s*100\.00/) // what the customer handed over

  // The next sale: the welcome again once the cashier starts it.
  await page.getByRole('button', { name: /New sale/ }).click()
  await expect(cd).toContainText('Welcome to Adom Mart Kasoa')
})

test('shows the promotion slides between sales, and the mobile money QR code with the amount to pay', async ({ page, context }) => {
  // A tiny PNG for every picture (slides and the QR code).
  const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=', 'base64')
  await context.route('**/display/**', (r) => r.fulfill({ status: 200, contentType: 'image/png', body: png }))
  const withPictures = { ...bootstrap, display: { slide_seconds: 3, momo_qr: { url: 'http://localhost/display/demo/q?v=1', caption: 'MoMo merchant 123456' },
    slides: [{ url: 'http://localhost/display/demo/a?v=1', caption: 'Fresh bread every morning' }, { url: 'http://localhost/display/demo/b?v=1', caption: 'Kasoa weekend special' }] } }
  const json = (route: Route, status: number, body: unknown) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) })
  await context.route('**/up', (r) => r.fulfill({ status: 200, body: 'ok' }))
  await context.route('**/api/v1/**', async (route) => {
    const req = route.request()
    const path = new URL(req.url()).pathname.replace('/api/v1/', '')
    switch (`${req.method()} ${path}`) {
      case 'POST devices/enroll': return json(route, 201, { device_id: 'dev-1', token: 'device-token', kind: 'pos' })
      case 'POST pos/login': return json(route, 200, { token: 'staff-token', expires_at: null, user: { id: 'u-esi', name: 'Esi Cashier' }, offline_grant: grant })
      case 'GET pos/bootstrap': return json(route, 200, withPictures)
      case 'GET pos/catalog': return json(route, 200, catalog)
      case 'GET pos/customers': return json(route, 200, { version: 'c1', customers: [] })
    }
    return json(route, 404, { error: 'not_found', detail: path })
  })
  await page.goto('/')
  await page.getByPlaceholder('ABCD-EFGH-JKMN').fill('ABCD-EFGH-JKMN')
  await page.getByRole('button', { name: 'Enrol this device' }).click()
  await page.getByLabel('Username').fill('esi')
  await page.getByLabel('PIN', { exact: true }).fill('482613')
  await page.getByRole('button', { name: 'OK' }).click()
  await expect(page.getByLabel('Scan or search')).toBeVisible()

  const screen = await context.newPage()
  await screen.goto('/?display=customer')
  const cd = screen.getByRole('main', { name: 'Customer screen' })
  await expect(cd).toContainText('Fresh bread every morning') // the first slide's caption
  await expect(cd).toContainText('Kasoa weekend special', { timeout: 8000 }) // then the next one
  await expect(screen.locator('img.cd-slide')).toHaveCount(2)

  const scan = page.getByLabel('Scan or search')
  await scan.fill('200000900')
  await scan.press('Enter')
  await page.keyboard.press('F12')
  const pay = page.getByRole('dialog', { name: 'Payment' })
  await expect(cd.getByRole('figure', { name: 'Pay by mobile money' })).toHaveCount(0) // cash: no QR code
  await pay.getByRole('tab', { name: 'Mobile money' }).click()
  const qr = cd.getByRole('figure', { name: 'Pay by mobile money' })
  await expect(qr).toContainText('Scan to pay GH₵ 50.00')
  await expect(qr).toContainText('MoMo merchant 123456')
  await pay.getByRole('tab', { name: 'Cash' }).click()
  await expect(qr).toHaveCount(0)
})

