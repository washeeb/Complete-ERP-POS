import { expect, test, type Page, type Route } from '@playwright/test'
import { pbkdf2Sync, randomBytes } from 'node:crypto'

/**
 * The till end to end in a real browser (IndexedDB, WebCrypto, service code): enrol, sign in,
 * sell online, lose the server, sign in offline, sell offline, get the server back, and check the
 * queued work is sent in order with a device signature. The API is a mock that behaves like the
 * server contract in docs/api.md.
 */

const PIN = '482613'
const salt = randomBytes(16)
const grant = {
  v: 1, id: 'g1', tenant_id: 't1', device_id: 'dev-1', till_id: 'till-1', user_id: 'u-esi', user_name: 'Esi Cashier', username: 'esi',
  issued_at: new Date().toISOString(), expires_at: new Date(Date.now() + 72 * 3600_000).toISOString(),
  pin: { alg: 'PBKDF2-SHA256', iterations: 1000, salt: salt.toString('base64'), hash: pbkdf2Sync(PIN, salt, 1000, 32, 'sha256').toString('base64') },
  sig: 'server-signature',
}
const tax = [{ code: 'VAT', name: 'VAT', rate_bp: 1500 }, { code: 'NHIL', name: 'NHIL', rate_bp: 250 }, { code: 'GETFUND', name: 'GETFund levy', rate_bp: 250 }]
const catalog = {
  version: 'v1', generated_at: new Date().toISOString(),
  products: [{
    id: 'p-milo', sku: 'MILO-400', name: 'Milo 400g tin', track_stock: true, on_hand: '10.000', tax,
    units: [{ id: 'pu-milo', uom_code: 'PC', uom_name: 'Piece', decimals: 0, factor: '1.000000', is_base: true, barcodes: ['200000900'] }],
    prices: [{ price_list_id: 'pl-retail', product_uom_id: 'pu-milo', min_qty: '1.000', amount_minor: 5800, starts_at: null, ends_at: null }],
  }],
}
const bootstrap = (shift: unknown) => ({
  company: { name: 'Demo Ltd', currency: 'GHS', exponent: 2, timezone: 'Africa/Accra', legal_name: null, tin: null, vat_no: null },
  branch: { id: 'b1', code: 'HQ', name: 'Head Office', address: null, phone: null },
  till: { id: 'till-1', code: 'T01', name: 'Till 1', warehouse: 'Main' },
  device: { id: 'dev-1', name: 'Front PC', receipt_series: 'A' },
  user: { id: 'u-esi', name: 'Esi Cashier' },
  price_lists: [{ id: 'pl-retail', code: 'RETAIL', name: 'Retail', prices_include_tax: true, is_default: true }],
  receipt_footer: 'Thank you', shift, last_device_seq: 0,
  drawer: { payout_approval_minor: 10000, cash_limit_minor: 15000, categories: [{ id: 'acc-transport', name: 'Transport and fuel' }] }, catalog_version: 'v1', server_time: new Date().toISOString(),
})

type Server = { idleMinutes?: number; up: boolean; shift: unknown; syncBodies: { body: string; signature: string | null }[]; sales: unknown[]; expired?: boolean; drawer?: Record<string, unknown>[]; slowSalesMs?: number }

async function mockServer(page: Page, s: Server) {
  const json = (route: Route, status: number, body: unknown) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) })
  await page.route('**/up', (r) => (s.up ? r.fulfill({ status: 200, body: 'ok' }) : r.fulfill({ status: 502, body: 'Bad Gateway' })))
  await page.route('**/api/v1/**', async (route) => {
    if (!s.up) return route.fulfill({ status: 502, body: 'Bad Gateway' }) // what a proxy answers when the app server is down
    const req = route.request()
    const path = new URL(req.url()).pathname.replace('/api/v1/', '')
    // The person's sign-in ran out: every till call is refused (as Sanctum answers) until they sign in again.
    if (s.expired && path.startsWith('pos/') && path !== 'pos/login') return json(route, 401, { message: 'Unauthenticated.' })
    switch (`${req.method()} ${path}`) {
      case 'POST devices/enroll': return json(route, 201, { device_id: 'dev-1', token: 'device-token' })
      case 'POST pos/login': s.expired = false; return json(route, 200, { token: 'staff-token', expires_at: null, user: { id: 'u-esi', name: 'Esi Cashier' }, offline_grant: grant })
      case 'GET pos/bootstrap': return json(route, 200, { ...bootstrap(s.shift), idle_lock_minutes: s.idleMinutes ?? 0 })
      case 'GET pos/catalog': return req.headers()['if-none-match'] === '"v1"' ? route.fulfill({ status: 304 }) : json(route, 200, catalog)
      case 'POST pos/shifts/open': {
        const b = req.postDataJSON()
        s.shift = { id: b.id, status: 'open', opened_at: new Date().toISOString(), opened_by: 'Esi Cashier', opening_float_minor: b.opening_float_minor,
          expected_cash_minor: null, counted_cash_minor: null, over_short_minor: null }
        return json(route, 201, { shift: s.shift })
      }
      case 'POST pos/sales': {
        if (s.slowSalesMs) await new Promise((r) => setTimeout(r, s.slowSalesMs)) // a slow network: the answer comes late
        const b = req.postDataJSON()
        s.sales.push(b)
        return json(route, 201, { replayed: false, sale: { id: b.id, receipt_no: `HQ-T01A-${String(b.device_seq).padStart(6, '0')}`, device_seq: b.device_seq,
          status: 'posted', occurred_at: b.occurred_at, cashier: 'Esi Cashier', currency: 'GHS', prices_include_tax: true, ...b.totals,
          paid_minor: b.totals.total_minor, change_minor: 0, tax_breakdown: [], lines: [], payments: [] } })
      }
      case 'POST pos/sync': {
        const body = req.postData() ?? ''
        s.syncBodies.push({ body, signature: req.headers()['x-device-signature'] ?? null })
        return json(route, 200, { results: JSON.parse(body).events.map((e: { id: string }) => ({ id: e.id, status: 'accepted' })) })
      }
      case 'POST pos/drawer': {
        const b = req.postDataJSON()
        ;(s.drawer ??= []).push(b)
        return json(route, 201, { event: { id: b.id, kind: b.kind, amount_minor: b.amount_minor ?? 0, approved_by: b.approval ? 'Kojo Supervisor' : null } })
      }
      case 'POST pos/logout': return json(route, 200, { ok: true })
    }
    return json(route, 404, { error: 'not_found', detail: path })
  })
}

async function signIn(page: Page) {
  await page.getByLabel('Username').fill('esi')
  await page.getByLabel('PIN', { exact: true }).fill(PIN)
  await page.getByRole('button', { name: 'OK' }).click()
}

async function sellOneMilo(page: Page) {
  const scan = page.getByLabel('Scan or search')
  await scan.fill('200000900')
  await scan.press('Enter')
  await page.keyboard.press('F12')
  await page.getByRole('dialog', { name: 'Payment' }).getByRole('button', { name: /GH₵ 58\.00/ }).first().click() // exact cash
}

test('sells online, keeps selling with the server down, then sends the signed queue', async ({ page }) => {
  const s: Server = { up: true, shift: null, syncBodies: [], sales: [] }
  await mockServer(page, s)
  await page.goto('/')

  // Enrol and sign in online (this stores the offline grant).
  await page.getByPlaceholder('ABCD-EFGH-JKMN').fill('ABCD-EFGH-JKMN')
  await page.getByRole('button', { name: 'Enrol this device' }).click()
  await signIn(page)
  await page.getByPlaceholder('0.00').fill('100')
  await page.getByRole('button', { name: 'Open shift' }).click()

  await sellOneMilo(page)
  await expect(page.getByText('Receipt HQ-T01A-000001')).toBeVisible()
  expect(s.sales).toHaveLength(1)
  await page.getByRole('button', { name: 'New sale' }).click()

  // The server goes down.
  s.up = false
  await expect(page.getByText('Offline — selling continues')).toBeVisible({ timeout: 20_000 })

  // Sign out and back in: the PIN unlocks the grant offline; a wrong PIN is refused.
  await page.getByRole('button', { name: 'Sign out' }).click()
  await page.getByLabel('Username').fill('esi')
  await page.getByLabel('PIN', { exact: true }).fill('111999')
  await page.getByRole('button', { name: 'OK' }).click()
  await expect(page.getByRole('alert')).toHaveText('Wrong username or PIN.')
  await page.getByLabel('PIN', { exact: true }).fill(PIN)
  await page.getByRole('button', { name: 'OK' }).click()

  await sellOneMilo(page)
  await expect(page.getByLabel(/^Receipt /)).toBeVisible()
  await expect(page.getByText(/while offline|sent to the server/)).toHaveCount(0) // nothing about the connection on the receipt
  await expect(page.getByText('Receipt HQ-T01A-000002')).toBeVisible()
  await page.getByRole('button', { name: 'New sale' }).click()
  await expect(page.getByText(/1 sale kept on this till/)).toBeVisible()
  expect(s.syncBodies).toHaveLength(0)

  // The server comes back: the queue is sent, signed, and the banner clears.
  s.up = true
  await expect(page.getByText(/kept on this till/)).toBeHidden({ timeout: 30_000 })
  expect(s.syncBodies.length).toBeGreaterThan(0)
  const sent = JSON.parse(s.syncBodies[0].body)
  expect(sent.events.map((e: { type: string }) => e.type)).toEqual(['sale'])
  expect(sent.events[0].payload.device_seq).toBe(2)
  expect(sent.events[0].grant).toEqual(grant) // exactly as the server signed it
  expect(Buffer.from(s.syncBodies[0].signature ?? '', 'base64')).toHaveLength(64) // ECDSA P-256 raw r||s
})

test('a sign-in that ran out mid-sale: the cashier enters their PIN and the same sale completes', async ({ page }) => {
  const s: Server = { up: true, shift: null, syncBodies: [], sales: [] }
  await mockServer(page, s)
  await page.goto('/')
  await page.getByPlaceholder('ABCD-EFGH-JKMN').fill('ABCD-EFGH-JKMN')
  await page.getByRole('button', { name: 'Enrol this device' }).click()
  await signIn(page)
  await page.getByPlaceholder('0.00').fill('100')
  await page.getByRole('button', { name: 'Open shift' }).click()

  await expect(page.getByLabel('Scan or search')).toBeVisible()
  s.expired = true
  await sellOneMilo(page)
  const dialog = page.getByRole('dialog', { name: 'Sign in again' })
  await expect(dialog.getByText('Your sign-in on this till has ended')).toBeVisible()
  await expect(page.getByText('No offline sign-in')).toBeHidden()
  await dialog.getByLabel('Your username').fill('esi')
  await dialog.getByLabel('Your PIN').fill(PIN)
  await dialog.getByRole('button', { name: 'Sign in and complete the sale' }).click()
  await expect(page.getByText('Receipt HQ-T01A-000001')).toBeVisible()
  expect(s.sales).toHaveLength(1)
})

test('the drawer: an expense paid out, a cash drop by a supervisor, and the cash-limit warning', async ({ page }) => {
  const s: Server = { up: true, shift: null, syncBodies: [], sales: [] }
  await mockServer(page, s)
  await page.goto('/')
  await page.getByPlaceholder('ABCD-EFGH-JKMN').fill('ABCD-EFGH-JKMN')
  await page.getByRole('button', { name: 'Enrol this device' }).click()
  await signIn(page)
  await page.getByPlaceholder('0.00').fill('100')
  await page.getByRole('button', { name: 'Open shift' }).click()

  // Pay out GH₵ 20 for transport: within the limit, no supervisor.
  await page.getByRole('button', { name: 'Drawer' }).click()
  const d = page.getByRole('dialog', { name: 'Drawer' })
  await d.getByLabel(/^Amount/).fill('20')
  await d.getByLabel('Spent on').selectOption('acc-transport')
  await d.getByLabel('What for').fill('Taxi to the bank')
  await expect(d.getByText('Supervisor PIN')).toBeHidden()
  await d.getByRole('button', { name: 'Pay out (expense)' }).last().click()
  // The slip prints (print window in a browser) and stays on screen for another copy.
  const slip = page.getByRole('dialog', { name: 'Slip' })
  await expect(slip.getByText('Paid out GH₵ 20.00.')).toBeVisible()
  await expect(slip.getByText('PAY-OUT (EXPENSE)')).toBeVisible()
  await expect(slip.getByText('Received by', { exact: true })).toBeVisible()
  await slip.getByRole('button', { name: 'Done' }).click()
  expect(s.drawer?.[0]).toMatchObject({ kind: 'payout', amount_minor: 2000, account_id: 'acc-transport', reason: 'Taxi to the bank', approval: null })

  // A sale takes the drawer to 100 − 20 + 58 = 138: under the GH₵ 150 limit. A second sale goes over it.
  await sellOneMilo(page)
  await page.getByRole('button', { name: 'New sale' }).click()
  await expect(page.getByText(/Cash in the drawer is above/)).toBeHidden()
  await sellOneMilo(page)
  await page.getByRole('button', { name: 'New sale' }).click()
  await expect(page.getByText(/Cash in the drawer is above GH₵ 150\.00/)).toBeVisible()
  expect(s.drawer?.some((e) => e.kind === 'limit_alert' && e.amount_minor === 19600)).toBe(true)

  // Cash drop from the banner: the supervisor's PIN is needed; the warning clears.
  await page.getByRole('button', { name: 'Cash drop' }).click()
  await d.getByLabel(/^Amount/).fill('150')
  await d.getByRole('button', { name: 'Cash drop' }).last().click()
  // The supervisor is at the till: card or username, and PIN (online, "Ask a supervisor" would send it to their phone).
  const ok = page.getByRole('dialog', { name: 'Supervisor approval' })
  const here = ok.getByRole('button', { name: /Supervisor is here/ })
  if (await here.isVisible()) await here.click()
  await ok.getByLabel(/card, or type their username/).fill('kojo')
  await ok.getByLabel('Supervisor PIN').fill('7391')
  await ok.getByRole('button', { name: 'Approve' }).click()
  await expect(slip.getByText('Cash drop of GH₵ 150.00 recorded.')).toBeVisible()
  await expect(slip.getByText('Kojo Supervisor')).toBeVisible() // taken by
  await expect(slip.getByText('Supervisor (took the cash)', { exact: true })).toBeVisible()
  await slip.getByRole('button', { name: 'Done' }).click()
  await expect(page.getByText(/Cash in the drawer is above/)).toBeHidden()
  expect(s.drawer?.at(-1)).toMatchObject({ kind: 'drop', amount_minor: 15000, approval: { username: 'kojo', pin: '7391' } })
})

test('a slow server does not hold up the receipt: the till carries on and sends the sale afterwards', async ({ page }) => {
  const s: Server = { up: true, shift: null, syncBodies: [], sales: [] }
  await mockServer(page, s)
  await page.goto('/')
  await page.getByPlaceholder('ABCD-EFGH-JKMN').fill('ABCD-EFGH-JKMN')
  await page.getByRole('button', { name: 'Enrol this device' }).click()
  await signIn(page)
  await page.getByPlaceholder('0.00').fill('100')
  await page.getByRole('button', { name: 'Open shift' }).click()

  s.slowSalesMs = 15_000
  const started = Date.now()
  await sellOneMilo(page)
  await expect(page.getByText('Receipt HQ-T01A-000001')).toBeVisible({ timeout: 8_000 })
  expect(Date.now() - started).toBeLessThan(8_000) // a few seconds at most, not the server's 15
  await expect(page.getByLabel(/^Receipt /)).toBeVisible()
  await expect(page.getByText(/while offline|sent to the server/)).toHaveCount(0) // nothing about the connection on the receipt

  // The sale still reaches the server, from the queue.
  s.slowSalesMs = 0
  await page.getByRole('button', { name: 'New sale' }).click()
  await expect.poll(() => s.syncBodies.some((b) => b.body.includes('"type":"sale"')), { timeout: 20_000 }).toBe(true)
})

test('a locked till stays locked when the page is reloaded or opened again later, online and offline', async ({ page }) => {
  const s: Server = { up: true, shift: null, syncBodies: [], sales: [], idleMinutes: 5 }
  await page.clock.install()
  await mockServer(page, s)
  await page.goto('/')
  await page.getByPlaceholder('ABCD-EFGH-JKMN').fill('ABCD-EFGH-JKMN')
  await page.getByRole('button', { name: 'Enrol this device' }).click()
  await signIn(page)
  await page.getByPlaceholder('0.00').fill('100')
  await page.getByRole('button', { name: 'Open shift' }).click()
  const scan = page.getByLabel('Scan or search')
  const lock = page.getByRole('dialog', { name: /locked/i })
  await expect(scan).toBeVisible()
  await page.reload() // a reload while someone is selling does not ask for the PIN
  await expect(scan).toBeVisible()
  await expect(lock).toBeHidden()

  await page.clock.runFor(6 * 60_000)
  await expect(lock).toBeVisible()
  await page.reload()
  await expect(scan).toBeVisible()
  await expect(lock).toBeVisible() // F5 is not a way round the PIN
  await lock.getByLabel('PIN').fill('111999')
  await lock.getByRole('button', { name: 'Unlock' }).click()
  await expect(lock.getByText('4 tries left')).toBeVisible()
  await page.reload() // ... nor a way to more tries
  await lock.getByLabel('PIN').fill('111999')
  await lock.getByRole('button', { name: 'Unlock' }).click()
  await expect(lock.getByText('3 tries left')).toBeVisible()
  await lock.getByLabel(/PIN/).fill(PIN)
  await lock.getByRole('button', { name: /Unlock/ }).click()
  await expect(lock).toBeHidden()

  // Closed (here: away on another page, so nothing runs) and opened again after the idle time, with the server down.
  s.up = false
  await page.goto('about:blank')
  await page.clock.setSystemTime(Date.now() + 3600_000)
  await page.goto('/')
  await expect(lock).toBeVisible()

  // Signing out and in again starts afresh.
  await lock.getByRole('button', { name: /Sign out/ }).click()
  await signIn(page)
  await expect(scan).toBeVisible()
  await expect(lock).toBeHidden()
})
