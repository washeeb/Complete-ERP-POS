/**
 * The new back office talks to the server it is served from, with the person's back-office sign-in (the session cookie).
 * Signed out: back to the sign-in page, which returns here afterwards.
 */
import { inputAge } from './idle'
import { requestDone } from './unsaved'
import { ConnectionError, failureText, reach } from './connection'

export type MenuItem = { label: string; url: string; icon: string | null; badge: string | null }
export type MenuGroup = { label: string | null; items: MenuItem[] }
export type MenuSection = { label: string; groups: MenuGroup[] }
export type MenuTab = { label: string; icon: string; sections: MenuSection[] }
export type Menu = { home: string; tabs: MenuTab[]; create: { label: string; items: { label: string; url: string }[] }[] }
export type Prefs = { home: string; rows: number; theme: 'system' | 'light' | 'dark'; date: string; density: string; office_look: 'top' | 'side' }
export type Me = {
  /** IT and support: minutes without a click or key before the page signs itself out; null for everyone else. */
  idle_minutes?: number | null
  user: { id: string; name: string; role: string; photo: string | null; initials: string }
  company: { name: string; color: string; on_color: string; menu_color: string | null; logo: string | null; logo_dark: string | null; icon: string | null }
  prefs: Prefs
  favourites: { url: string; label: string }[]
  /** Not set up yet, and this person may set it up: the setup wizard first. */
  setup: string | null
  /** Not licensed yet: the licence page first. */
  licence: string | null
  /** Which industry and branch the back office shows ('' = all), and the choices; null with fewer than two branches. */
  scope: Scope | null
}
/** A notice across the top of every page: the licence, the practice company, support connected, the owner doing IT's work. */
export type FrameBanner = { kind: 'licence' | 'practice' | 'support' | 'owner_technical'; tone: 'error' | 'warning' | 'info' | 'practice'; text: string; link: string | null; link_label: string | null }
export type Frame = { banners: FrameBanner[]; powered_by: { text: string; product?: string; logo: string; logo_dark: string; website: string | null } | null; can_let_support_connect: boolean }
export type Scope = {
  industry: string; branch: string
  industries: { id: string; label: string; branches: { id: string; label: string }[] }[]
  recent: { industry: string; branch: string; label: string }[]
}
/** Sales → Till favourites: the tiles a branch's tills show first, in order. */
export type TillFavourite = { id: string; name: string; sku: string; price: string | null }
/** The customer screen's pictures (owner 2026-11-29): promotion slides and the mobile money QR code. */
export type DisplayPicture = { id: string; kind: 'slide' | 'momo_qr'; caption: string | null; active: boolean; url: string; about: string }
export type DisplayPictures = { every: boolean; branches: { id: string; label: string }[]; branch: string | null; max_slides: number; slides: DisplayPicture[]; momo_qr: DisplayPicture | null }
type DisplayAnswer = { message: string; slides: DisplayPicture[]; momo_qr: DisplayPicture | null }
/** Duplicates (owner 2026-11-28): likely ones while typing, Possible duplicates, Merge into… */
export type MergeKind = 'product' | 'supplier' | 'customer' | 'category' | 'brand'
export type MergeMatch = { id: string; name: string; detail: string | null; why: string }
export type MergeGroup = { why: string; records: { id: string; name: string; detail: string | null; created_at: string | null }[] }
export type MergeBlock = { into: { id: string; name: string } | null; from: { id: string; name: string; detail: string | null }[]; can: boolean }
export type TillFavourites = { branches: { id: string; label: string }[]; branch: string | null; max: number; favourites: TillFavourite[] }
export type SearchResult = { group: string; title: string; url: string; details: string }
export type TodoItem = {
  id: string; title: string; detail: string; who: string | null; where: string | null; amount: number | null; percent: number | null
  at: string; expires_at: string | null; lines: string[]; url: string
}
export type TodoGroup = { key: string; label: string; hint: string; count: number; url: string | null; inline: boolean; items: TodoItem[] }
export type Todo = { currency: string; exponent: number; groups: TodoGroup[]; total: number }
export type SaleRow = { id: string; receipt_no: string; occurred_at: string; kind: string; branch: string | null; till: string | null; cashier: string | null; total: number; paid_by: string[] }
export type SalesList = {
  currency: string; exponent: number; total: number; sum: number; mix: { method: string; amount: number }[]
  page: number; per: number; sort: string; dir: 'asc' | 'desc'; rows: SaleRow[]
}
export type Option = { id: string; label: string }
export type SalesOptions = { branches: Option[]; tellers: Option[]; methods: Option[]; per: number[] }
export type SaleDetail = {
  currency: string; exponent: number; id: string; receipt_no: string; occurred_at: string; kind: string; return_reason: string | null
  cashier: string | null; where: string; net: number; tax: number; total: number; change: number; discount: number; discount_note: string | null; points: number
  customer: { id: string | null; walk_in_name: string | null; walk_in_phone: string | null; details: { label: string; value: string }[]; comment: string | null; comment_on_receipt: boolean }
  lines: { name: string; qty: string; unit_price: number; tax: number; total: number; dosage: string | null }[]
  tax_breakdown: { name: string; amount: number }[]
  payments: { method: string; amount: number; reference: string | null }[]
  actions: { print: string; preview: string; save_customer: boolean; return: boolean }
}
export type ShiftRow = {
  id: string; where: string; status: 'open' | 'closed'; shift_name: string | null; opened_by: string | null; sellers: string | null
  opened_at: string | null; closed_at: string | null; left_open: string | null; vault: string | null; vault_waiting: boolean
  sales: number; takings: number; float: number; expected: number | null; counted: number | null; corrected: boolean; over_short: number | null
  drawer: string | null; checks: string; note: string | null
}
export type ShiftsList = { currency: string; exponent: number; total: number; open: number; over_short: number; page: number; per: number; sort: string; dir: 'asc' | 'desc'; rows: ShiftRow[] }
export type ReportSheet = { title: string; headings: string[]; rows: string[][]; numeric?: number[]; foot?: string[] }
export type ShiftDetail = ShiftRow & {
  currency: string; exponent: number; branch: string; cash_vault: boolean
  tiles: { label: string; value: string; tone?: 'good' | 'warn' | 'bad' | null }[]
  facts: Record<string, string>
  sheets: ReportSheet[]
  expected_now: number | null
  denominations: { key: string; label: string; value: number; kind: 'note' | 'coin' }[]
  vault_recounts: number
  actions: { report: boolean; close: boolean; correct: boolean; count_vault: boolean }
}
export type ShiftsOptions = { branches: Option[]; tellers: Option[]; people: Option[]; kinds: Option[]; per: number[] }
export type DrawerRow = {
  id: string; occurred_at: string | null; where: string; kind: string; kind_label: string; amount: number | null; spent_on: string | null
  reason: string | null; payee: string | null; by: string | null; approved_by: string | null; receipt: string | null; offline: boolean; shift_id: string
}
export type DrawerList = { currency: string; exponent: number; total: number; page: number; per: number; dir: 'asc' | 'desc'
  kinds: { id: string; label: string; count: number; amount: number }[]; rows: DrawerRow[] }
export type ProductRow = {
  id: string; sku: string; name: string; category: string | null; location: string | null; schedule: string | null; industry: string | null
  active: boolean; batches: boolean; price: number | null; on_hand: string | null; unit: string | null; tracked: boolean; archived: boolean
}
export type ProductsList = {
  currency: string; exponent: number; price_list: string | null; stock_shown: boolean; total: number; active: number; out: number | null
  page: number; per: number; sort: string; dir: 'asc' | 'desc'; rows: ProductRow[]
}
export type ProductsOptions = {
  industries: Option[]; categories: Option[]; schedules: Option[]; per: number[]
  can: { manage: boolean; prices: boolean; labels: boolean; cost_run: boolean; schedule: boolean; move_industry: boolean; stock: boolean }
  links: { create?: string; import?: string; update?: string; import_prices?: string }
  batches_off: number; batches_note: string
  labels: { kinds: Option[]; layouts: (Option & { sheet: boolean })[]; price_lists: Option[] }
  brands: Option[]; tax_groups: Option[]; uoms: Option[]; industry_choices: Option[]; medicine_schedules: Option[]
}
export type ProductDetail = {
  merge?: MergeBlock
  currency: string; exponent: number; id: string; sku: string; name: string; active: boolean; schedule: string | null; description: string | null
  unit: string | null; tracked: boolean; facts: Record<string, string>; medicine: Record<string, string>
  units: { unit: string; factor: string; base: boolean; sold: boolean; bought: boolean; barcodes: string[] }[]
  prices: { list: string | null; unit: string | null; from: string; amount: number; starts: string | null; ends: string | null }[]
  pricing_note: string | null; below_cost: boolean
  stock_shown: boolean; stock: { where: string; on_hand: string; low: boolean }[]; stock_total: string | null
  batches: { batch: string; expires: string | null; on_hand: string; expired: boolean }[]
  movements: { at: string | null; type: string; qty: string; in: boolean; where: string | null; reason: string | null; by: string | null; prepared_by: string | null }[]
  archived: boolean; archive_note: string | null
  actions: { edit: string | null; labels: boolean; change_unit: boolean; archive: { blockers: string[] } | null; restore: boolean }
  change_unit_note: string | null
}
export type UnitRow = { uom_id: string; factor: string; is_sellable: boolean; is_purchasable: boolean; barcodes: string[] }
export type PriceRow = { price_list_id: string; uom_id: string; min_qty: string; amount: string; starts_at: string; ends_at: string }
export type ProductValues = {
  name: string; industry_id: string; location: string; category_id: string; brand_id: string; tax_group_id: string; base_uom_id: string; buying_uom_id: string
  track_stock: boolean; is_active: boolean; track_batches: boolean; plu: string; description: string
  drug_schedule: string; generic_name: string; strength: string; dosage_form: string; fda_reg_no: string; active_ingredients: string[]; dosage: string; nhis_price: string; daily_use: string
  track_serials: boolean; warranty_months: string; is_container: boolean; deposit_product_id: string; deposit_per_unit: string; consignor_id: string; consignment_bp: string
  reading_kind: string; service_minutes: string; commission_bp: string; licence_keys: boolean
  pack: { items: { product_ids: string[]; sessions: string; label: string }[]; valid_days: string }
  station: string; modifier_group_ids: string[]; recipe: { product_uom_id: string; qty: string; label: string | null }[]
  base_barcodes: string[]; units: UnitRow[]; prices: PriceRow[]; reason: string
}
export type ProductFormData = {
  id: string | null; sku: string | null; name: string | null; currency: string; values: ProductValues
  sections: { industry: boolean; medicine: boolean; serials: boolean; containers: boolean; consignment: boolean; health: boolean; services: boolean; restaurant: boolean; prices: boolean }
  base_unit_locked: boolean; pricing_note: string | null; below_cost: boolean; can: { quick_add: boolean; describe: boolean }; ai_unavailable: string | null
  choices: Record<'industries' | 'categories' | 'brands' | 'tax_groups' | 'uoms' | 'price_lists' | 'schedules' | 'containers' | 'suppliers' | 'readings' | 'services' | 'stations' | 'modifier_groups', Option[]>
}
export type StockRow = { id: string; product_id: string; sku: string | null; name: string | null; warehouse: string | null; on_hand: string; unit: string | null; updated_at: string | null }
export type StockList = { total: number; stocked: number; empty: number; negative: number; page: number; per: number; sort: string; dir: 'asc' | 'desc'; rows: StockRow[] }
export type StockOptions = {
  warehouses: Option[]; categories: Option[]; per: number[]; can_adjust: boolean; adjust_warehouses: Option[]; reasons: Option[]; links: { import?: string }
}
export type StockFind = { id: string; label: string; batches: boolean; units: Option[] }
export type MovementRow = {
  id: string; at: string | null; warehouse: string | null; product_id: string; product: string | null; sku: string | null; type: string
  entered: string; qty: string; unit: string | null; in: boolean; reason: string | null
  /** by: who posted it; prepared_by: who made the entry (the same person when nobody else did, 2026-12-03). */
  by: string | null; prepared_by: string | null
  /** With one product chosen: on hand after this movement, in the warehouses the balance covers (a stock card). */
  balance?: string | null
}
/** One product's stock card for the dates chosen. */
export type StockCard = { opening: string; in: string; out: string; closing: string; unit: string | null; dated: boolean; scope: string }
/** A product the search found with no movement to show: what it has, and when it last moved (null: never). */
export type FoundProduct = { id: string; name: string; sku: string | null; on_hand: string; unit: string | null; last_moved: string | null }
export type MovementsList = { total: number; page: number; per: number; sort: string; dir: 'asc' | 'desc'; product: string | null; rows: MovementRow[]
  card: StockCard | null; found: FoundProduct[] }
export type MovementsOptions = { types: Option[]; warehouses: Option[]; categories: Option[]; brands: Option[]; people: Option[]; per: number[] }
/** A product unit for a document line ("SKU · Name — CTN × 24"), and what a warehouse holds of it. */
export type UnitOption = { id: string; product_id: string; label: string; batches: boolean; serialised: boolean }
export type TransferRow = {
  id: string; number: string; from: string | null; to: string | null; status: string; status_label: string; difference: boolean; lines: number
  dispatched_at: string | null; created_at: string | null; by: string | null
}
export type TransferList = { total: number; in_transit: number; to_receive: number; drafts: number; page: number; per: number; sort: string; dir: 'asc' | 'desc'; rows: TransferRow[] }
export type TransferOptions = { statuses: Option[]; warehouses: Option[]; per: number[]; can_create: boolean }
export type TransferDetail = {
  id: string; number: string; status: string; status_label: string; facts: Record<string, string>; note: string | null; difference: boolean | null
  lines: { id: string; sku: string; name: string; unit: string; sent: string; received: string | null; serials: string[] }[]
  bins: Option[]
  actions: { edit: boolean; dispatch: boolean; receive: boolean; cancel: boolean; print: string; waybill: string; waybill_label: string }
}
export type TransferLine = { product_uom_id: string; label: string | null; product_id: string; qty: string; serials: string[]; serialised: boolean }
export type TransferForm = {
  id: string | null; number: string | null
  values: { from_warehouse_id: string; to_warehouse_id: string; note: string; lines: TransferLine[] }
  choices: { from: Option[]; to: Option[] }
}
export type RequestRow = { id: string; number: string; for: string | null; asked_of: string | null; cross: boolean; status: string; status_label: string; lines: number; by: string | null; created_at: string | null }
export type RequestList = { total: number; open: number; sent: number; waiting: number; page: number; per: number; sort: string; dir: 'asc' | 'desc'; rows: RequestRow[] }
export type RequestOptions = { statuses: Option[]; warehouses: Option[]; per: number[]; can_create: boolean }
export type RequestDetail = {
  id: string; number: string; status: string; status_label: string; waiting_for: 'requester' | 'supplier' | 'supply' | null; cross: boolean
  facts: Record<string, string>; note: string | null; transfer: { id: string; number: string; status_label: string } | null
  lines: { id: string; sku: string; name: string; unit: string; qty: string; sent: string | null }[]
  actions: { approve: boolean; approve_text: string; supply: boolean; reject: boolean; cancel: boolean; print: string }
}
export type RequestLine = { product_uom_id: string; label: string | null; qty: string }
export type RequestForm = {
  values: { to_warehouse_id: string; from_warehouse_id: string; note: string; lines: RequestLine[] }
  choices: { to: Option[]; from: Option[] }
}
export type CustomerRow = {
  id: string; code: string; name: string; contact: string | null; phone: string | null; type: string; price_list: string | null
  balance: number | null; credit_limit: number | null; hold: boolean; archived: boolean
}
export type CustomerList = {
  currency: string; exponent: number; total: number; owing: number; owed: number; credit: number; hold: number
  page: number; per: number; sort: string; dir: 'asc' | 'desc'; rows: CustomerRow[]
}
export type CustomerOptions = { types: Option[]; per: number[]; can_create: boolean; import: string | null }
export type PatientValues = { date_of_birth: string; sex: string; allergies: string[]; conditions: string; nhis_no: string; nhis_expires_on: string }
export type CustomerDetail = {
  merge?: MergeBlock
  currency: string; exponent: number; id: string; code: string; name: string; archived: boolean; hold: boolean; archive_note: string | null
  facts: Record<string, string>; notes: string | null
  account: { balance: number; overdue: number; limit: number | null; available: number | null; terms: string }
  open_items: { number: string; due: string | null; overdue: boolean; amount: number; open: number; url: string | null }[]
  patient: Record<string, string> | null
  actions: {
    edit: boolean
    pay: { branches: Option[]; default_branch: string | null; methods: Option[]; providers: Option[] } | null
    statement: string | null
    credit: { limit: string; terms: string; hold: boolean } | null
    opening: boolean
    patient: PatientValues | null
    follow_up: { types: Option[]; people: Option[] } | null
    new_deal: string | null
    archive: { blockers: string[] } | null
    restore: boolean
  }
}
export type CustomerValues = {
  type: string; name: string; industry_id: string; phone: string; email: string; contact_name: string; tax_no: string; price_list_id: string
  home_branch_id: string; address: string; tags: string[]; notes: string; consents: Record<string, boolean>; consent_source: string
  credit_limit: string; payment_terms_days: string
}
export type CustomerForm = {
  id: string | null; code: string | null; name: string | null; values: CustomerValues
  choices: { types: Option[]; industries: Option[]; price_lists: Option[]; branches: Option[]; consent_sources: Option[]; consent_channels: Option[] }
  sections: { industry: boolean; credit: boolean }
}
export type InvoiceRow = {
  id: string; number: string; customer: string; ref: string | null; issued_on: string; due_on: string; currency: string
  total: number; open: number; status: string; overdue: boolean
}
export type InvoiceList = {
  currency: string; exponent: number; total: number; sum: number; open: number; overdue: number
  page: number; per: number; sort: string; dir: 'asc' | 'desc'; rows: InvoiceRow[]
}
export type InvoiceOptions = { statuses: Option[]; per: number[] }
export type InvoiceDetail = {
  currency: string; exponent: number; id: string; number: string; status: string; status_label: string
  customer: { id: string; name: string; tax_no: string | null; open: string | null }
  ref: string | null; branch: string | null; issued_on: string; due_on: string; overdue: boolean; prices_include_tax: boolean
  net: number; tax: number; total: number; open: number
  tax_breakdown: { name: string; amount: number }[]
  lines: { sku: string; name: string; qty: string; unit_price: number; total: number }[]
  settled: { kind: string; number: string | null; on: string; amount: number }[]
  credit_notes: { number: string; on: string | null; reason: string; goods_returned: boolean; kind: 'credit' | 'rebate'; by: string; total: number }[]
  actions: { print: string; credit: { warehouses: Option[] } | null }
}
export type SupplierRow = {
  id: string; code: string; name: string; contact: string | null; phone: string | null; status: string; note: string | null; score: string | null
  terms: string; products: number; owed: number | null; archived: boolean; bank_unchecked: boolean
}
export type SupplierList = {
  currency: string; exponent: number; total: number; pending: number; blocked: number; owed: number | null
  page: number; per: number; sort: string; dir: 'asc' | 'desc'; rows: SupplierRow[]
}
export type SupplierOptions = { statuses: Option[]; per: number[]; can_create: boolean; sees_owed: boolean; import: string | null }
export type SupplierDoc = {
  id: string; kind: string; required: boolean; number: string | null; expires_on: string | null; expired: boolean; soon: boolean
  by: string; checked_by: string | null; file: boolean; can_verify: boolean; can_remove: boolean
}
export type Scorecard = {
  orders: number; on_time: number | null; fill: number | null; quality_issues: number | null; price_change: number | null; lead_days: number | null
  score: number | null; grade: string | null
}
export type SupplierDetail = {
  merge?: MergeBlock
  currency: string; exponent: number; id: string; code: string; name: string; status: string; status_label: string; blocked_reason: string | null
  gaps: string[]; approval_on: boolean; archived: boolean; archive_note: string | null; facts: Record<string, string>; notes: string | null; owed: number | null
  bank: { details: Record<string, string>; checked: string | null; unchecked: boolean }
  products: { label: string; sku: string | null; cost: number | null; min: string; multiple: string; preferred: boolean }[]
  documents: { required: string[]; rows: SupplierDoc[]; kinds: Option[]; can_add: boolean }
  scorecard: Scorecard
  actions: {
    edit: boolean; approve: boolean; block: boolean; unblock: boolean; verify_bank: { confirm: string } | null
    portal: { channels: Option[]; email: string | null; phone: string | null; has_link: boolean } | null
    opening: boolean; archive: { blockers: string[] } | null; restore: boolean
  }
}
export type SupplierProductLine = {
  product_uom_id: string; label: string | null; supplier_sku: string; last_cost: string; min_order_qty: string; order_multiple: string; is_preferred: boolean
}
export type SupplierValues = {
  name: string; industry_id: string; contact_name: string; phone: string; email: string; tax_no: string; payment_terms_days: string; lead_time_days: string
  return_days_before_expiry: string; address: string; notes: string; supply_kind: string; bank_name: string; bank_branch: string; bank_account_name: string
  bank_account_no: string; momo_number: string; invoice_tax_mode: string; early_discount_pct: string; early_discount_days: string; products: SupplierProductLine[]
}
/** "Totals on the invoice": the same on a direct purchase, a supplier bill and Correct. */
export type InvoiceTotalsValues = { tax_mode: string; discount: string; charges: string; printed_tax: string; printed_total: string }
export type WorkedOut = {
  exponent: number; totals: { subtotal: number; discount: number; charges: number; net: number; tax: number; total: number } | null
  problems: string[]; missing: string | null; suggestion: { mode: string; label: string; why: string } | null; line_costs: Record<string, number>
}
export type CorrectValues = InvoiceTotalsValues & { paid: string; reason: string; lines: Record<string, { price: string; discount: string }> }
export type CorrectForm = { values: CorrectValues; lines: { id: string; what: string; qty: string; free: string | null }[]; modes: Option[]; paid: boolean }
export type CorrectionRow = {
  id: string; on: string; by: string | null; reason: string; bill: string | null; payment: string | null; changes: { label: string; from: string; to: string }[]
}
export type SupplierChoice = Option & { tax_mode: string | null }
export type SupplierForm = {
  id: string | null; code: string | null; name: string | null; currency: string; values: SupplierValues
  choices: { industries: Option[]; supply_kinds: Option[]; tax_modes: Option[] }; sections: { industry: boolean }; bank_checked: string | null
}
export type SupplierAction = 'approve' | 'block' | 'unblock' | 'verify_bank' | 'portal' | 'opening' | 'archive' | 'restore'
export type SupplierActionResult = { supplier: SupplierDetail; link?: string; open?: string | null; sent?: boolean }
export type PoRow = { id: string; number: string; supplier: string | null; to: string | null; currency: string; total: number; expected_on: string | null; status: string; created_at: string | null }
export type PoList = {
  currency: string; exponent: number; total: number; sum: number; waiting: number; open: number
  page: number; per: number; sort: string; dir: 'asc' | 'desc'; rows: PoRow[]
}
export type PoOptions = {
  statuses: Option[]; suppliers: Option[]; warehouses: Option[]; per: number[]; can_create: boolean
  import: { suppliers: Option[]; warehouses: Option[]; ai_unavailable: string | null } | null
}
export type PoReceiveLine = { id: string; item: string; batched: boolean; serialised: boolean; qty: string }
export type PoDetail = {
  currency: string; exponent: number; id: string; number: string; status: string; status_label: string
  supplier: { id: string; name: string | null; open: string | null }; warehouse: string | null
  net: number; tax: number; total: number; expected_on: string | null; created_by: string | null; created_at: string | null
  approved_by: string | null; rejected_reason: string | null; close_reason: string | null
  sent: { at: string; via: string; to: string; by: string | null } | false | null
  confirmed: { promised_on: string | null; at: string; reply: string | null } | false | null
  dispatched: { at: string; ref: string | null } | null
  department: string | null; agreement: { number: string | null; open: string } | null; budget_note: string | null; note: string | null
  lines: { sku: string | null; name: string; service: boolean; department: string | null; ordered: string; received: string; cost: number; total: number }[]
  actions: {
    print: string; edit: boolean; submit: boolean; approve: boolean; reject: boolean
    send: { again: boolean; channels: Option[]; email: string | null; phone: string | null } | null
    copy: boolean; confirm_delivered: { lines: { id: string; item: string; qty: string }[] } | null
    receive: { bins: Option[] | null; lines: PoReceiveLine[] } | null
    close_short: boolean; cancel: boolean; receipts: string | null
  }
}
export type PoLine = {
  kind: 'stock' | 'service'; product_uom_id: string; label: string | null; account_id: string; description: string; uom_code: string
  department_id: string; project_id: string; agreement_line_id: string; qty: string; unit_cost: string
}
export type PoValues = { supplier_id: string; warehouse_id: string; expected_on: string; department_id: string; note: string; lines: PoLine[] }
export type PoForm = {
  id: string | null; number: string | null; currency: string; values: PoValues
  choices: { suppliers: Option[]; warehouses: Option[]; departments: Option[]; accounts: Option[]; projects: Option[] | null }; can_add_supplier: boolean
}
export type PoAction = 'submit' | 'approve' | 'reject' | 'send' | 'copy' | 'confirm_delivered' | 'receive' | 'close_short' | 'cancel'
export type PoActionResult = { order: PoDetail; open?: string | null; copy?: { id: string; number: string }; receipt?: { number: string; held: boolean } }
export type GrnRow = { id: string; number: string; order: string | null; supplier: string | null; ref: string | null; warehouse: string | null; currency: string; value: number; received_at: string | null; received_by: string | null; status: string }
export type GrnList = { currency: string; exponent: number; total: number; value: number; held: number; page: number; per: number; sort: string; dir: 'asc' | 'desc'; rows: GrnRow[] }
export type GrnOptions = { statuses: Option[]; warehouses: Option[]; per: number[] }
export type GrnDetail = {
  currency: string; exponent: number; id: string; number: string; status: string; status_label: string
  order: { number: string | null; open: string | null } | null; supplier: { name: string | null; open: string | null }; warehouse: string | null; ref: string | null
  received_by: string | null; received_at: string | null; approved_by: string | null; value: number; reversal: { reason: string | null; by: string | null } | null; note: string | null
  lines: { sku: string; name: string; qty: string; cost: number; value: number; bin: string | null; serials: string[] }[]
  product_ids: string[]
  actions: { print: string; accept: boolean; refuse: boolean; reverse: boolean; labels: boolean; waybill: { label: string; open: string } | null }
}
export type DpRow = { id: string; number: string; invoice_date: string | null; supplier: string | null; invoice_no: string; settlement: string; currency: string; total: number; corrected: boolean; status: string; by: string | null }
export type DpList = { currency: string; exponent: number; total: number; posted: number; waiting: number; drafts: number; check: { total: number; vat: number }; page: number; per: number; sort: string; dir: 'asc' | 'desc'; rows: DpRow[] }
export type DpOptions = { statuses: Option[]; settlements: Option[]; per: number[]; can_create: boolean }
export type DpDetail = {
  currency: string; exponent: number; id: string; number: string; status: string; status_label: string
  supplier: { name: string | null; open: string | null }; invoice_no: string; invoice_date: string | null; due_on: string | null
  settlement: string; settlement_label: string; net: number; tax: number; total: number; printed_total: number | null; printed_tax: number | null; tax_mode: string
  discount: number; discount_typed: string | null; charges: number; mismatch_reason: string | null; corrections: CorrectionRow[]; correct: CorrectForm | null
  warehouse: string | null; method: string | null; reference: string | null; created_by: string | null; posted_by: string | null; reason: string | null; note: string | null
  goods_receipt: { number: string | null; open: string | null } | null; bill: string | null; payment: string | null; warnings: string[]
  lines: { product: string | null; qty: string; free: string | null; unit_price: number; discount: number; cost: number; batch: string | null; expires_on: string | null; net: number; tax: number; new_price: number | null; sell_unit: string | null; margin: number | null }[]
  pages: number; product_ids: string[]
  actions: { edit: boolean; correcting: boolean; submit: boolean; post: { what: string; needs_reason: boolean } | null; why_not: string | null; cancel: boolean; labels: boolean }
}
export type DpSellUnit = { id: string; label: string; factor: number }
export type DpLine = {
  product_uom_id: string; label: string | null; read_as: string | null; batched: boolean; factor: number; sell_units: DpSellUnit[]
  qty: string; unit_price: string; free_qty: string; discount: string; tax_group_id: string; batch_no: string; expires_on: string; supplier_sku: string; sell_uom_id: string; new_price: string
}
export type DpValues = InvoiceTotalsValues & {
  supplier_id: string; invoice_no: string; invoice_date: string; warehouse_id: string; attachments: string[]
  settlement: string; method: string; account_id: string; reference: string; due_on: string; price_list_id: string; note: string; lines: DpLine[]
}
export type DpForm = {
  id: string | null; number: string | null; currency: string; correcting: boolean; values: DpValues
  choices: { suppliers: SupplierChoice[]; tax_modes: Option[]; warehouses: Option[]; settlements: Option[]; methods: Option[]; accounts: Option[]; tax_groups: Option[]; price_lists: Option[]; uoms: Option[]; industries: Option[] | null }
  short_dated_months: number; can_add_product: boolean; ai_unavailable: string | null
}
export type SiRow = {
  id: string; received_at: string | null; supplier: string | null; invoice_no: string; invoice_date: string | null; currency: string; amount: number
  order: { number: string; open: string | null } | null; sent_by: string | null; status: string; note: string | null
  actions: { file: string | null; read: boolean; enter: string | null; mark: boolean; reject: boolean }
}
export type SiList = { currency: string; exponent: number; total: number; amount: number; waiting: number; page: number; per: number; sort: string; dir: 'asc' | 'desc'; rows: SiRow[] }
export type SiOptions = { statuses: Option[]; per: number[]; consignment: boolean }
export type ConsignmentOwed = {
  currency: string; exponent: number; bill?: string
  rows: { key: string; supplier: string; supplier_open: string | null; branch: string; qty: string; sold: number; owed: number }[]
}
export type RuleRow = { id: string; product: string | null; sku: string | null; store: string | null; on_hand: string; min: string; max: string; source: string; source_label: string; editable: boolean }
export type RuleList = { total: number; page: number; per: number; sort: string; dir: 'asc' | 'desc'; default_note: string; rows: RuleRow[] }
export type RuleOptions = { warehouses: Option[]; set_by: Option[]; per: number[]; can_set: boolean; can_order: boolean; can_suggested: boolean; stores: Option[] }
export type RuleUnits = { units: Option[]; buying: string | null }
export type RuleForm = RuleUnits & { product: string | null; store: string | null; product_id: string; warehouse_id: string; product_uom_id: string; min: string; max: string }
export type OrderRow = {
  id: string; product_id: string; name: string; sku: string; changed: boolean; on_hand: string; on_order: string; in_transit: string; min: string; max: string; source: string | null
  move: string | null; supplier_id: string | null; supplier: string | null; product_uom_id: string | null; uom_code: string | null; qty: string; order: string | null
  cost: string | null; unit_cost: number | null
}
export type OrderList = { currency: string; exponent: number; warehouse: string; can_levels: boolean; rows: OrderRow[] }
export type OrderChange = { supplier_id?: string | null; product_uom_id?: string | null; qty?: string | null; cost?: string | null }
export type SuggestedRow = { id: string; name: string; sku: string; store: string; avg_daily: string; lead_days: number; now: string; now_source: string | null; suggested: string }
export type EcRow = { id: string; number: string; spent_on: string | null; by: string | null; branch: string | null; description: string; for: string | null; amount: number; status: string; mine: boolean }
export type EcList = { currency: string; exponent: number; total: number; amount: number; waiting: number | null; to_pay: number; page: number; per: number; sort: string; dir: 'asc' | 'desc'; rows: EcRow[] }
export type EcDetail = {
  currency: string; exponent: number; id: string; number: string; status: string; status_label: string; by: string | null; branch: string | null; spent_on: string | null
  for: string | null; amount: number; payee: string | null; description: string; receipt: string | null; decided_by: string | null; rejection_reason: string | null
  paid: { by: string; on: string | null; from: string | null } | null
  actions: { approve: boolean; reject: boolean; pay: { accounts: Option[]; default: string } | null }
}
export type EcForm = { currency: string; branches: Option[]; accounts: Option[]; projects: Option[] | null }
export type SbRow = { id: string; number: string; supplier: string | null; invoice_no: string; bill_date: string | null; due_on: string | null; total: number; variance: number; status: string }
export type SbList = { currency: string; exponent: number; total: number; posted: number; waiting: number; page: number; per: number; sort: string; dir: 'asc' | 'desc'; rows: SbRow[] }
export type SbOptions = { statuses: Option[]; suppliers: Option[]; per: number[]; can_create: boolean; scan: { branches: Option[]; hq: string; ai_unavailable: string | null } | null }
export type SbDetail = {
  currency: string; exponent: number; id: string; number: string; status: string; status_label: string; supplier: { name: string | null; open: string | null }
  invoice_no: string; bill_date: string | null; due_on: string | null; net: number; tax: number; total: number; variance: number
  tax_mode: string; discount: number; discount_typed: string | null; charges: number; printed_total: number | null; printed_tax: number | null; differences: string[]
  corrects: { number: string | null; open: string } | null; corrections: CorrectionRow[]; correct: CorrectForm | null
  created_by: string | null; decided_by: string | null; variance_reason: string | null; note: string | null
  lines: { description: string; qty: string; free: string | null; discount: number; price: number; order_price: number | null; tax: number; total: number }[]
  actions: { approve: boolean; reject: boolean }
}
export type SbStockLine = { goods_receipt_line_id: string; qty: string; unit_cost: string; free_qty: string; discount: string }
export type SbOrderLine = { purchase_order_line_id: string; qty: string; unit_cost: string; discount: string }
export type SbExpenseLine = { account_id: string; description: string; amount: string; discount: string; tax_group_id: string; department_id: string; project_id: string; maintenance_order_id: string }
export type SbValues = InvoiceTotalsValues & {
  supplier_id: string; supplier_invoice_no: string; branch_id: string; bill_date: string; due_on: string; note: string
  stock_lines: SbStockLine[]; order_lines: SbOrderLine[]; expense_lines: SbExpenseLine[]
}
export type SbForm = {
  currency: string; values: SbValues; notice: string | null; checks: string[]; scan: string | null; invoice: string | null; can_add_supplier: boolean
  choices: { suppliers: SupplierChoice[]; tax_modes: Option[]; branches: Option[]; accounts: Option[]; tax_groups: Option[]; departments: Option[]; projects: Option[] | null; work_orders: Option[] | null }
}
export type SbBillable = { grns: Option[]; stock: { id: string; label: string; qty: string; cost: string; grn: string | null }[]; orders: { id: string; label: string; qty: string; cost: string }[] }
export type SpRow = {
  id: string; number: string; paid_on: string | null; supplier: string | null; supplier_open: string | null; method: string; from: string | null; reference: string | null
  amount: number; discount: number; wht: number; certificate_no: string | null; certificate: string | null; paid: number; by: string | null
}
export type SpList = { currency: string; exponent: number; total: number; settled: number; wht: number; page: number; per: number; sort: string; dir: 'asc' | 'desc'; rows: SpRow[] }
export type PayForm = { suppliers: Option[]; accounts: Option[]; account: string; methods: Option[]; branches: Option[]; branch: string; wht: boolean }
export type SpOptions = { methods: Option[]; suppliers: Option[]; per: number[]; pay: PayForm | null; aging: boolean }
export type AgingRow = { id: string; name: string; code: string; open: string | null; current: number; d1_30: number; d31_60: number; d61_90: number; d90_plus: number; total: number }
export type Aging = { currency: string; exponent: number; rows: AgingRow[]; totals: Record<string, number>; pay: PayForm | null }
export type WhtRow = { id: string; date: string | null; certificate_no: string | null; certificate: string; number: string; supplier: string | null; tin: string | null; nature: string; base: number; rate: number; wht: number }
export type FrCell = string | null | { t: string; to?: string | null; tone?: 'good' | 'bad' | null; strong?: boolean; bar?: number; plain?: boolean }
export type FrTable = { title: string; columns: { label: string; end: boolean }[]; rows: { kind?: 'head' | 'sub' | 'total' | null; cells: FrCell[]; drill?: Record<string, string> | null }[]; foot: FrCell[]; hint?: string | null; empty?: string | null }
/** What is behind a figure (list/DetailsPanel): the same shape from every report (App\Domain\Office\ReportDetail). */
export type ReportDetail = { title: string; period: string; note: string | null; cards: { label: string; value: string; hint: string | null; tone: 'good' | 'bad' | null }[]; tables: FrTable[]
  prev: { detail: string; label: string } | null; next: { detail: string; label: string } | null; links: { label: string; to: string }[] }
export type ShrinkView = { from: string; to: string; warehouse: string; warehouses: Option[]; total: string; entries: number; tables: FrTable[] }
export type SlowRow = { id: string; sku: string; name: string; on_hand: string; value: string; last_sold: string | null; idle_days: number
  move_to: { id: string; code: string; name: string; sold: string } | null; supplier: string | null }
export type SlowView = { warehouse: string; warehouses: Option[]; days: number; periods: Option[]; count: number; value: string; can_move: boolean; rows: SlowRow[] }
export type BatchRow = { batch_id: string; product: string; sku: string; batch_no: string; expires_on: string | null; expires: string | null; on_hand: string }
export type BatchesView = { kind: 'grocery' | 'pharmacy' | null; warehouse: string; warehouses: Option[]; can_mark_down: boolean; can_correct: boolean; can_add: boolean
  suggestions: { batch_id: string; product: string; sku: string; batch_no: string; expires: string; days_left: number; on_hand: string; percent: string }[]
  markdowns: { id: string; product: string | null; batch_no: string | null; percent: number; price: string; until: string | null; code: string }[]
  labels: string | null; expired: BatchRow[]; batches: BatchRow[]; expiry_returns: string | null; sheet: string }
export type ReturnRow = { id: string; receipt_no: string; occurred_at: string | null; branch: string | null; by: string | null; approved_by: string | null
  reason: string | null; details: string | null; items: string; to: string; refund: number; currency: string; paid_by: string; open: string; slip: string }
export type ReturnsList = { currency: string; exponent: number; total: number; refunded: number; page: number; per: number; sort: string; dir: 'asc' | 'desc'; rows: ReturnRow[] }
export type ReturnsOptions = { tellers: Option[]; branches: Option[]; per: number[]; summary: string; reasons: Option[]; products: Option[] }
export type JournalRow = { id: string; number: string; date: string | null; kind: string; kind_label: string; memo: string | null; amount: number; by: string | null }
export type JournalList = { currency: string; exponent: number; total: number; page: number; per: number; sort: string; dir: 'asc' | 'desc'; rows: JournalRow[] }
export type JournalOptions = { kinds: Option[]; per: number[]; can_journal: boolean; can_post_now: boolean; accounts: Option[]; branches: Option[]; hq: string }
export type JournalDetail = JournalRow & { currency: string; exponent: number; reverses: { id: string; number: string } | null; reversed_by: { id: string; number: string } | null
  can_reverse: boolean; lines: { account: string | null; account_id: string; branch: string | null; memo: string | null; debit: number; credit: number }[]; debits: number; credits: number }
export type AccountRow = { id: string; code: string; name: string; type: string; type_label: string; header: boolean; parent_id: string | null; control: string | null
  purpose: string | null; system_key: string | null; description: string | null; balance: number | null; archived: boolean; archive_note: string | null
  can_edit: boolean; can_archive: boolean; can_restore: boolean; blockers: string[]; ledger: string | null }
export type AccountForm = { types: Option[]; headers: (Option & { type: string })[]; purposes: (Option & { type: string })[]
  next_by_type: Record<string, string | null>; next_by_header: Record<string, string | null>; can_manage: boolean }
export type PeriodRow = { id: string; month: string; period: number; status: string; closed_by: string | null; closed_at: string | null; can_close: boolean; blockers: string[]; can_reopen: boolean }
export type MonthEnd = { year: number; years: Option[]; can_setup: boolean; rows: PeriodRow[] }
export type BudgetView = { year: number; branch: string; branches: Option[]; can_save: boolean; months: string[]; rows: { id: string; label: string; type: string; amounts: string[] }[] }
export type BankRow = { id: string; name: string; kind: string; kind_label: string; provider: string | null; number: string | null; account_id: string; ledger: string | null
  balance: number; to_match: number; archived: boolean; can_archive: boolean; can_restore: boolean; blockers: string[]; mapping: Record<string, string | number> | null }
export type BankList = { currency: string; exponent: number; can_manage: boolean; can_reconcile: boolean; rows: BankRow[] }
export type BankForms = { kinds: Option[]; ledger_accounts: Option[]; money_accounts: Option[]; branches: Option[]; hq: string; date_formats: Option[]; post_accounts: Option[]; can_manage: boolean }
export type RecLine = { id: string; date: string; description?: string | null; reference?: string | null; number?: string; memo?: string | null; amount: number; suggested: boolean }
export type Reconcile = { bank: { id: string; name: string; ledger: string | null }; as_at: string; currency: string; exponent: number
  summary: { ledger: number; outstanding: number; unrecorded: number; expected_statement: number; statement: number | null; difference: number | null }
  suggestions: number; statement: RecLine[]; ledger: RecLine[]; matches: { id: string; at: string; by: string | null; amount: number }[] }
export type MoneyMoveRow = { id: string; number: string; date: string | null; from: string | null; to: string | null; amount: number; reference: string | null; note: string | null; by: string | null }
export type MoneyMoveList = { currency: string; exponent: number; total: number; page: number; per: number; sort: string; dir: 'asc' | 'desc'; can_move: boolean; rows: MoneyMoveRow[] }
export type AssetRow = { id: string; number: string; name: string; serial_no: string | null; kind: string | null; branch: string | null; acquired_on: string | null; cost: number; book: number; status: string }
export type AssetList = { currency: string; exponent: number; total: number; cost: number; page: number; per: number; sort: string; dir: 'asc' | 'desc'; rows: AssetRow[] }
export type AssetOptions = { per: number[]; can_manage: boolean; can_classes: boolean; kinds: (Option & { life_months: number })[]; branches: Option[]; hq: string; money_accounts: Option[] }
export type AssetDetail = AssetRow & { currency: string; exponent: number; location: string | null; residual: number; life_months: number; opening_depreciation: number; book_now: number
  disposal: { date: string | null; reason: string; proceeds: number } | null; can_dispose: boolean; schedule: { month: string; amount: number }[] }
export type AssetKind = { id: string; code: string; name: string; life_months: number; cost_account_id: string; accumulated_account_id: string; expense_account_id: string
  cost_account: string | null; accumulated_account: string | null; expense_account: string | null }
export type AssetKinds = { can_manage: boolean; accounts: { asset: Option[]; expense: Option[] } | null; rows: AssetKind[] }
export type EvatRow = { id: string; date: string | null; number: string; type: string; type_label: string; mode: string; reference: string | null; status: string; status_label: string
  error: string | null; attempts: number; can_retry: boolean }
export type EvatList = { total: number; page: number; per: number; sort: string; dir: 'asc' | 'desc'; counts: Record<string, number>; rows: EvatRow[] }
export type EvatOptions = { per: number[]; mode: string; mode_label: string; can_batch: boolean; statuses: Record<string, string>; types: Record<string, string> }
export type EvatDetail = EvatRow & { sent: string | null; answer: string | null; batch: string | null; next_attempt: string | null }
export type AccountingExportOptions = { formats: Record<string, string>; from: string; to: string }
export type UserRow = { id: string; name: string; username: string; email: string; photo: string; support: boolean; level: number; mfa: boolean; signs_in: string; pin: boolean
  last_till: string | null; archived: boolean; active: boolean }
export type UserList = { total: number; page: number; per: number; sort: string; dir: 'asc' | 'desc'; rows: UserRow[] }
export type UserOptions = { per: number[]; can_manage: boolean; can_grant: boolean; levels: Option[]; signin_methods: Option[]; password_only_max: number; card_layouts: Option[]
  currency: string; exponent: number; roles: Option[]; scopes: Option[]; places: Record<string, Option[]> }
export type UserGrant = { id: string; role: string | null; applies_to: string; limits: string; status: string; current: boolean; expires: string | null; by: string | null; reason: string | null; can_revoke: boolean }
export type UserDetail = UserRow & { phone: string | null; signin_method: string; card: boolean; me: boolean; can_edit: boolean; can_reset_mfa: boolean; can_archive: boolean
  archive_blockers: string[]; can_restore: boolean; grants: UserGrant[]; history: { at: string; by: string; name: [string, string] | null; username: [string, string] | null }[] }
/** A user change: done (message), or sent to the owner or SyncLytics support for approval (pending). */
export type UserDone = { message: string; pending?: boolean; user?: { id: string; open: string }; print?: string }
export type RoleRow = { id: string; name: string; description: string | null; level: number; permissions: number; technical: boolean; seeded: boolean; archived: boolean }
export type RoleList = { total: number; page: number; per: number; sort: string; dir: 'asc' | 'desc'; can_manage: boolean; can_requests: boolean; waiting: number; rows: RoleRow[] }
export type RoleForm = { levels: Option[]; areas: { area: string; permissions: { key: string; label: string; min_level: number; technical: boolean }[] }[] }
export type RoleDetail = RoleRow & { key: string; keys: string[]; holders: number; can_edit: boolean; can_archive: boolean; archive_blockers: string[]; can_restore: boolean }
export type AccessRequestRow = { id: string; status: string; status_label: string; kind: string; summary: string; by: string | null; asked: string | null; lapses: string | null
  decided_by: string | null; note: string | null; can_decide: boolean; can_withdraw: boolean }
export type AccessRequestList = { total: number; page: number; per: number; statuses: Record<string, string>; rows: AccessRequestRow[] }
export type WideRow = { id: string; person: string | null; user_id: string; role: string | null; applies_to: string; allowed: boolean }
export type WideList = { total: number; page: number; per: number; needs: number; branches: Option[]; industries: Option[]; rows: WideRow[] }
export type ReviewWho = { name: string; id: string; where: string; via: string }
export type AccessReviewData = { counts: { people: number; high: number; medium: number }; can_open: boolean
  risks: { severity: 'high' | 'medium'; title: string; why: string; fix: string; who: ReviewWho[] }[]
  notes: { tone: 'warning' | 'info'; id: string; text: string }[]
  people: { id: string; name: string; username: string; active: boolean; owner: boolean; roles: { role: string; where: string; until: string | null }[]
    risks: { severity: 'high' | 'medium'; title: string }[] }[] }
export type ActivityRow = { id: string; when: string | null; who: string | null; who_kind: string | null; what: string; record: string; details: string | null; computer: string | null
  changes: { field: string; value: string }[]; reason: string | null }
export type ActivityList = { total: number; page: number; per: number; rows: ActivityRow[] }
export type CardRow = { id: string; name: string; username: string; photo: string | null; roles: string[]; pin: boolean; card: boolean; card_on: string | null }
export type CardList = { total: number; page: number; per: number; layouts: Option[]; rows: CardRow[] }
export type SettingDef = { key: string; label: string; help: string; type: 'bool' | 'string' | 'choice' | 'int'; value: unknown; options: Option[] | null
  min: number | null; max: number | null; rows: number | null; may_change: boolean; who: string | null
  /** What an empty box stands for, by the value of another setting (e.g. each AI service's usual model). */
  empty_means?: { setting: string; values: Record<string, string> } | null }
export type SettingsData = { groups: { group: string; settings: SettingDef[] }[] }
export type ModuleItem = { key: string; name: string; description: string; status_label: string; available: boolean; status: 'enabled' | 'reserved' | 'disabled' }
export type ModulesData = { branch_id: string | null; branches: Option[]; sections: { label: string; modules: ModuleItem[] }[] }
export type CredField = { key: string; label: string; secret: boolean; saved: boolean }
export type MessagingSetupData = {
  sms: { providers: Option[]; provider: string; sender_id: string | null; active: boolean; fields: Record<string, CredField[]>; tested: string | null }
  whatsapp: { active: boolean; exists: boolean; fields: CredField[]; webhook: { url: string; verify_token: string } | null; tested: string | null }
  email: { driver: string; from: string; log_only: boolean } }
export type TemplateRow = { id: string; key: string; name: string; placeholders: string | null; channel: string; channel_label: string; subject: string | null; body: string
  active: boolean; whatsapp_template: string | null; whatsapp_language: string | null; archived: boolean }
export type TemplateList = { channels: Option[]; can_edit: boolean; rows: TemplateRow[] }
export type MessageRow = { id: string; when: string | null; channel: string; to: string; reference: string | null; subject: string | null; body: string; status: string; status_label: string
  error: string | null; provider: string | null; provider_ref: string | null; attempts: number; attachment: string | null; can_retry: boolean }
export type MessageLog = { total: number; page: number; per: number; statuses: Option[]; channels: Option[]; rows: MessageRow[] }
export type DeviceRow = { id: string; name: string; kind: string; branch: string | null; till: string | null; status: string; code_expires: string | null; last_seen: string | null
  health: string | null; health_details: string | null; used_from: string | null; mac: string | null; archived: boolean; can_view: boolean; can_control: boolean
  view_url: string | null; control_url: string | null; can_fix: boolean; has_fixes: boolean; can_reissue: boolean; can_revoke: boolean; can_archive: boolean
  archive_blockers: string[]; can_restore: boolean; open_shift: { id: string; opened_by: string | null; opened_at: string } | null }
export type DeviceList = { total: number; page: number; per: number; remote_link: string | null; remote_available: boolean; rows: DeviceRow[] }
export type DeviceOptions = { branches: Option[]; commands: Option[]; tills: Option[]; kinds: Option[] }
export type DeviceFix = { when: string | null; what: string; by: string | null; status: string; result: string | null }
export type ComputerRow = { id: string; label: string; name: string | null; machine: string | null; last_user: string | null; last_seen: string | null; ip: string | null
  lookup: string | null; browser: string | null; first_seen: string | null; activity: string }
export type ComputerList = { total: number; page: number; per: number; rows: ComputerRow[] }
export type RefKind = 'categories' | 'brands' | 'units' | 'tax-rates' | 'tax-groups' | 'price-lists'
export type RefRow = { id: string; name: string; products: number; archived: boolean; can_edit: boolean; can_move: boolean; can_delete: boolean; can_archive: boolean
  archive_blockers: string[]; can_restore: boolean; values: Record<string, unknown>; [extra: string]: unknown }
export type RefList = { kind: RefKind; can_create: boolean; archivable: boolean; rows: RefRow[] }
export type RefOptions = { move_to: Option[]; industries?: Option[]; parents?: Option[]; default_industry?: string | null; decimals?: Option[]; merge_into?: Option[]; rates?: Option[]; branches?: Option[] }
export type RuleValues = { scope: string; category_id: string | null; product_id: string | null; product?: string | null; price_list_id: string; method: string; value: string
  amount: string; tax_mode: string; round_minor: string; round_mode: string; on_change: string; is_active: boolean }
export type PricingRuleRow = { id: string; applies_to: string; price_list: string | null; rule: string; gives: string; rounding: string; on_change: string; active: boolean; archived: boolean
  can_edit: boolean; can_archive: boolean; can_restore: boolean; values: RuleValues }
export type PricingRuleList = { can_create: boolean; rows: PricingRuleRow[] }
export type PricingRuleOptions = { scopes: Option[]; methods: Option[]; tax_modes: Option[]; rounding: Option[]; on_change: Option[]; currency: string; price_lists: Option[]; default_list: string | null
  categories: Option[] }
export type SuggestionRow = { id: string; product: string | null; sku: string | null; unit: string | null; price_list: string | null; cost: number; now: number | null; new: number
  change: string; why: string | null; since: string | null }
export type SuggestionList = { total: number; page: number; per: number; currency: string; exponent: number; rows: SuggestionRow[] }
export type PromotionRow = { id: string; name: string; coupon: string | null; type: string; offer: string; when: string; running: boolean; archived: boolean
  can_edit: boolean; can_archive: boolean; can_restore: boolean }
export type PromotionList = { total: number; page: number; per: number; can_create: boolean; rows: PromotionRow[] }
export type PromotionOptions = { types: Option[]; currency: string; industries: Option[]; default_industry: string | null; categories: Option[]; branches: Option[]; price_lists: Option[] }
export type PromotionValues = { name: string; industry_id: string; is_active: boolean; type: string; coupon_code: string; percent: string; amount: string; min_spend: string
  buy_qty: string; get_qty: string; bundle_qty: string; product_ids: string[]; products?: Option[]; category_ids: string[]; starts_at: string; ends_at: string; days: string[]
  time_from: string; time_to: string; branch_ids: string[]; archived_branches?: Option[]; price_list_ids: string[] }
export type ExpiryRow = { id: string; warehouse_id: string; warehouse: string; product: string; sku: string; controlled: boolean; batch_no: string; expires_on: string
  days_left: number; on_hand: string; value: number; supplier_id: string | null; supplier: string | null; returnable: boolean }
export type Denomination = { key: string; label: string; value: number; kind: 'note' | 'coin' }
export type CashCount = { denoms?: Record<string, number>; amount?: string }
export type CashDone = { message: string; status?: 'recount' | 'received' }
export type DayCheck = { key: string; label: string; status: 'ok' | 'warn' | 'fail'; detail: string }
export type CloseDayData = {
  currency: string; exponent: number; branches: Option[]; branch: string | null; date: string; today: string; checks: DayCheck[]; cash_counted: number; over_short: number
  closed: { by: string; at: string | null; problems: number; note: string | null; deposit_recorded: boolean } | null
  form: { banked: string; bank_ref: string; safe: string; bank_account: string; note: string }
  bank_accounts: Option[]; deposits_here: boolean
  /** Each till's close that day, and the notes and coins of all of them added up (a blind vault count adds none yet). */
  closes: { id: string; till: string; teller: string; closed_at: string | null; expected: number | null; counted: number | null; over_short: number | null; by_notes: boolean; blind: boolean }[]
  notes: { label: string; kind: 'note' | 'coin'; pieces: number; amount: number }[]; notes_total: number; not_by_notes: number
  recent: { date: string; by: string; cash_counted: number; over_short: number; banked: number | null; bank_ref: string | null; statement: string; safe: number | null; problems: number; note: string | null }[]
}
export type DeskRow = {
  vault_id: string; vault: string; shift: string; standard_float: number
  session: { id: string; status: string; status_label: string; teller: string | null; float: number; from_day: string | null; recount_asked: boolean; cashier: string | null } | null
}
export type CashDeskData = {
  currency: string; exponent: number; branches: Option[]; branch: string | null; rows: DeskRow[]; mine: Option[]; denominations: Denomination[]
  can: { issue: boolean; receive: boolean; hand_over: boolean }
}
export type IncomeData = {
  currency: string; exponent: number; today: string; banks: Option[]; treatments: Option[]; denominations: Denomination[]
  waiting: { id: string; number: string; branch: string | null; cashier: string; at: string | null; recount: boolean }[]
  differences: { id: string; at: string | null; branch: string | null; stage: string; person: string; amount: number }[]
  received: {
    id: string; number: string; branch: string | null; cashier: string; controller: string | null; at: string | null; declared: number; counted: number | null; deposited: boolean
    sessions: { vault: string | null; date: string; teller: string | null; expected: number | null; teller_count: number | null; cashier_count: number | null }[]
  }[]
  can: { receive: boolean; decide: boolean; deposit: boolean }
}
export type ShiftTemplateRow = { id: string; name: string; starts_at: string; ends_at: string; sort: number; active: boolean }
export type OwnVault = {
  id: string; name: string; holder_id: string | null; holder: string | null; branch_id: string; branch: string; till_id: string | null; till: string | null
  standard_float: number; active: boolean; in_use: string | null; lent: { to: string; by: string } | null
}
export type CashSetupData = {
  currency: string; exponent: number; personal: boolean; enabled: boolean; till_required: boolean; can_lend: boolean
  templates: ShiftTemplateRow[]; next_sort: number; next_vault: string
  vaults: { id: string; name: string; branch: string; standard_float: number; active: boolean }[]
  own_vaults: OwnVault[]; branches: Option[]
}
export type CoRow = { id: string; quote: string; order: string | null; customer: string | null; currency: string; total: number; status: string; created_at: string | null; by: string | null }
export type CoList = { currency: string; exponent: number; total: number; quotes: number; held: number; open: number; page: number; per: number; sort: string; dir: 'asc' | 'desc'; rows: CoRow[] }
export type CoOptions = { statuses: Option[]; people: Option[]; per: number[]; can_create: boolean }
export type CoDeliverLine = { id: string; item: string; ordered: string; delivered: string; qty: string }
export type CoDetail = {
  currency: string; exponent: number; id: string; label: string; quote: string; order: string | null; status: string; status_label: string
  tone: 'warning' | 'danger' | 'informative' | 'success' | 'subtle'
  customer: { name: string | null; open: string | null }; warehouse: string | null; net: number; tax: number; total: number
  customer_ref: string | null; valid_until: string | null; created_by: string | null; created_at: string | null; released_by: string | null
  hold_reason: string | null; close_reason: string | null; note: string | null
  lines: { sku: string; name: string; ordered: string; delivered: string; closed: string | null; price: number; list_price: number | null; terms: string | null; total: number }[]
  actions: { print: string; edit: boolean; confirm: boolean; below_terms: { why: string; can_accept: boolean } | null; release: boolean; deliver: { lines: CoDeliverLine[] } | null; waybill: string | null; invoices: string | null; close_rest: boolean; cancel: string | null }
}
export type CoLine = { product_uom_id: string; qty: string; label: string | null }
export type CoValues = { customer_id: string; customer_label: string | null; warehouse_id: string; valid_until: string; customer_ref: string; note: string; lines: CoLine[] }
export type CoForm = { id: string | null; number: string | null; values: CoValues; warehouses: Option[]; can_add_customer: boolean }
export type CustomerOption = { id: string; label: string; detail: string }
export type CpRow = { id: string; number: string; received_on: string | null; customer: string | null; customer_id: string; method: string; reference: string | null; amount: number; currency: string; by: string | null; print: string }
export type CpList = { currency: string; exponent: number; total: number; sum: number; page: number; per: number; sort: string; dir: 'asc' | 'desc'; open_customer: boolean; rows: CpRow[] }
export type CpOptions = { methods: Option[]; people: Option[]; per: number[] }
export type TillRequestRow = {
  id: string; asked: string | null; expires_at: string | null; till: string | null; branch: string | null; cashier: string; what: string; summary: string; reason: string | null
  items: string | null; amount: string | null; status: string; status_label: string; answered_by: string | null; can_decide: boolean
}
export type TillRequestList = { show: 'pending' | 'answered' | 'all'; one: string | null; total: number; page: number; per: number; rows: TillRequestRow[]; push: { key: string; has_device: boolean } }
export type OfficeReturnRow = { id: string; number: string; entered: string | null; receipt: string | null; refund: number; refund_as: string; reason: string; status: string; status_label: string; by: string | null }
export type OfficeReturnList = { currency: string; exponent: number; total: number; waiting: number; page: number; per: number; statuses: Option[]; rows: OfficeReturnRow[] }
export type OfficeReturnDoc = {
  currency: string; exponent: number; id: string; number: string; status: string; status_label: string; receipt: string | null; original: string | null
  refund: number; refund_as: string; paid_from: string | null; reason: string; details: string | null; reference: string | null; goes_to: string | null
  entered_by: string | null; approved_by: string | null; return_no: string | null; cancel_reason: string | null
  lines: { item: string; qty: string; condition: string }[]
  actions: { approve: boolean; why_not: string | null; cancel: boolean; slip: string | null }
}
export type ReturnForm = { lines: { line_id: string; name: string; can: string }[]; warehouse_id: string; warehouses: Option[]; reasons: Option[]; refunds: Option[]; accounts: Option[] }
export type ReviewRow = { id: string; at: string | null; type: string; type_label: string; mild: boolean; branch: string | null; summary: string; status: string; resolution: string | null; resolved: string | null; sale: string | null
  /** How many times it happened while open, and when last (a product below zero again and again is one item). */
  times: number; last_at: string | null
  facts: { label: string; value: string }[]; table: { columns: string[]; rows: string[][] } | null; links: { label: string; to: string }[]; occasions: string[]
  /** Settles it: count the product in that warehouse (only where the person may count). */
  count: { warehouse_id: string; product_id: string; label: string } | null }
export type ReviewList = { status: 'open' | 'resolved' | 'all'; total: number; page: number; per: number; types: Option[]; rows: ReviewRow[] }
export type GiftCardRow = { id: string; code: string; kind: string; customer: string | null; balance: number; last_used: string | null; status: string }
export type GiftCardList = { currency: string; exponent: number; total: number; page: number; per: number; kinds: Option[]; rows: GiftCardRow[]; paid_by: Option[]; can_sell: boolean }
export type SupplierReturnRow = { id: string; number: string; date: string | null; supplier: string | null; store: string | null; reason: string; settlement: string; settled: string | null; lines: number; value: number; status: string; status_label: string }
export type SupplierReturnList = { currency: string; exponent: number; total: number; waiting: number; page: number; per: number; statuses: Option[]; settlements: Option[]; suppliers: Option[]; rows: SupplierReturnRow[] }
export type SupplierReturnDoc = {
  currency: string; exponent: number; id: string; number: string; status: string; status_label: string; supplier: string | null; supplier_open: string | null; store: string | null
  reason: string; settlement: string; settlement_label: string; value: number; prepared_by: string | null; prepared_at: string | null; approved_by: string | null; approved_at: string | null
  settlement_ref: string | null; settled: string | null; refund: number | null; note: string | null
  lines: { no: number; sku: string | null; name: string | null; batch: string | null; expires_on: string | null; qty: string; value: number }[]
  actions: { post: boolean; cancel: boolean; settle: { label: string; refund: number | null; accounts: Option[] | null; replacement: boolean } | null; waybill: string | null; print: string }
}
export type WaybillRow = { id: string; number: string; date: string | null; kind: string; source: string | null; to: string | null; vehicle: string | null; driver: string | null; status: string; status_label: string }
export type WaybillList = { total: number; page: number; per: number; statuses: Option[]; kinds: Option[]; can_create: boolean; rows: WaybillRow[] }
export type WaybillDoc = {
  id: string; number: string; status: string; status_label: string; kind: string; source: string | null; reference: string | null; from: string | null; from_address: string | null
  to: string | null; to_address: string; vehicle: string | null; packages: string; prepared: string; dispatched: string | null; received: string | null; pod: string | null
  pod_note: string | null; notes: string | null; cancel_reason: string | null; lines: { sku: string; name: string; qty: string }[]
  actions: { print: string; dispatch: { transporter: string | null; driver_name: string | null; driver_phone: string | null; vehicle_no: string | null } | null; deliver: boolean; cancel: boolean }
}
export type BinRow = {
  id: string; code: string; name: string | null; warehouse_id: string; warehouse: string | null; kind: string; pick_order: number; active: boolean; archived: boolean
  holds: string; products: Option[]; can_edit: boolean; can_move: boolean; can_archive: boolean; can_restore: boolean
}
export type BinList = { total: number; page: number; per: number; warehouses: Option[]; can_create: boolean; rows: BinRow[] }
export type MyDayCard = { label: string; value: number; hint: string; url: string | null; tone: 'ok' | 'warning' | 'danger' | 'info' }
export type MyDay = {
  warehouses: Option[]; warehouse: string | null; cards: MyDayCard[]; currency?: string; exponent?: number
  cycle: { on: false } | { on: true; per_day: number; started: { number: string; status: string; open: string } | null
    due: { name: string; sku: string; class: string; last_counted: string | null; often_wrong: boolean }[]; wrong: string[]; can_start: boolean }
  checks: { usual: number | null; larger: { when: string; name: string; sku: string; reason: string; by: string; posted_by: string; value: number; open: string | null }[]
    again: { name: string; sku: string; times: number; value: number }[]; duplicates: { name: string; skus: string }[] } | null
}
export type SpendLine = { kind: 'stock' | 'service'; product_uom_id: string; label: string | null; account_id: string; description: string; uom_code: string }
export type PrRow = { id: string; number: string; asked_on: string | null; store: string | null; lines: number; needed_by: string | null; by: string | null; status: string; status_label: string; tone: string }
export type PrList = { total: number; waiting: number; page: number; per: number; statuses: Option[]; can_create: boolean; rows: PrRow[] }
export type PrDetail = {
  currency: string; exponent: number; id: string; number: string; status: string; status_label: string; tone: string; store: string | null; needed_by: string | null
  by: string | null; asked_at: string | null; closed_reason: string | null; note: string | null
  order: { number: string | null; open: string } | null; rfq: { number: string; open: string } | null
  budget: { account: string; budget: number; spent: number; committed: number; this: number; left: number }[]
  lines: { no: number; sku: string | null; name: string; qty: string; note: string | null }[]
  actions: { order: { suppliers: Option[] } | null; quotes: { suppliers: Option[]; closes_at: string } | null; reject: boolean; cancel: boolean }
}
export type PrForm = { warehouses: Option[]; warehouse_id: string; departments: Option[]; accounts: Option[]; today: string }
export type RfqRow = { id: string; number: string; title: string; deliver_to: string | null; items: number; quotes: string; closes_at: string | null; status: string; status_label: string; tone: string }
export type RfqList = { total: number; page: number; per: number; statuses: Option[]; can_create: boolean; rows: RfqRow[] }
export type RfqInvitation = {
  id: string; supplier: string | null; status: string; status_label: string; sent: string | null; seen: string | null; answer: string | null; total: number | null
  order: { number: string | null; open: string } | null; email: string | null; phone: string | null; link: string | null
}
export type RfqDetail = {
  currency: string; exponent: number; id: string; number: string; title: string; status: string; status_label: string; tone: string; deliver_to: string | null
  closes_at: string | null; needed_by: string | null; made_by: string | null; request: { number: string | null; open: string } | null; awarded: string | null
  award_note: string | null; cancelled_reason: string | null; terms: string | null; unsealed: boolean
  lines: { id: string; no: number; item: string; qty: string; plain_qty: string; note: string | null }[]
  invitations: RfqInvitation[]
  comparison: { suppliers: { id: string; name: string; best: boolean }[]; lines: { item: string; cells: string[] }[]; rows: { label: string; cells: string[] }[] } | null
  actions: {
    send: { channels: Option[] } | null; links: boolean; invite: { suppliers: Option[] } | null; enter_quote: boolean; close: { early: boolean } | null
    award: { lines: { id: string; item: string; suggested: string | null; options: Option[] }[] } | null; cancel: boolean
  }
}
export type RfqForm = { warehouses: Option[]; warehouse_id: string; suppliers: Option[]; closes_at: string; today: string }
export type AgreementRow = { id: string; number: string; supplier: string | null; title: string; kind: string; ends_on: string | null; status_label: string; tone: string }
export type AgreementList = { total: number; page: number; per: number; statuses: Option[]; suppliers: Option[]; can_create: boolean; rows: AgreementRow[] }
export type AgreementDetail = {
  currency: string; exponent: number; id: string; number: string; status: string; status_label: string; tone: string; supplier: string | null; supplier_open: string | null
  kind: string; title: string; starts_on: string | null; ends_on: string | null; used: number; cap: number | null; made_by: string | null; approved_by: string | null
  closed_reason: string | null; terms: string | null; file: { name: string; open: string } | null
  lines: { no: number; item: string; price: number; uom: string; ordered: string; left: string }[]
  orders: { id: string; number: string; status: string; total: number; open: string }[]
  actions: { edit: boolean; activate: boolean; release: { warehouses: Option[]; lines: { id: string; item: string }[] } | null; close: boolean }
}
export type AgreementLine = SpendLine & { unit_cost: string; max_qty: string; note: string }
export type AgreementValues = { supplier_id: string; kind: string; title: string; starts_on: string; ends_on: string; value_cap: string; terms: string; file_name: string | null; lines: AgreementLine[] }
export type Money = { currency: string; exponent: number }
export type LandedRow = { id: string; number: string; date: string | null; charges: string; method: string; total: number; to_stock: number; to_cogs: number; by: string | null }
export type LandedList = Money & { total: number; page: number; per: number; can_spread: boolean; rows: LandedRow[] }
export type LandedLines = Money & { number: string; note: string | null; charges: { kind: string; description: string; amount: number }[]
  lines: { product: string; allocated: number; to_stock: number; to_cogs: number; before: string | null; after: string | null }[] }
export type SpreadForm = Money & { methods: Option[]; kinds: Option[]; receipts: Option[] }
export type CostRunRow = { id: string; number: string; status: string; status_label: string; tone: string; factor: string; effective_on: string | null
  stock_value: number; catch_up: number; lines: number; skipped: number; by: string | null }
export type CostRunList = Money & { total: number; waiting: number; page: number; per: number; statuses: Option[]; can_create: boolean; rows: CostRunRow[] }
export type CostRunLine = { id: string; product: string; sku: string | null; store: string | null; kind: string; kind_label: string; tone: string; why: string | null
  on_hand: string; price: number | null; factor: string | null; old_cost: number | null; new_cost: number | null; stock_value: number | null; sold: string; catch_up: number | null }
export type CostRunDetail = Money & {
  id: string; number: string; status: string; status_label: string; tone: string; done: boolean; nothing: number | null
  stock_value: number; catch_up: number; lines_count: number; skipped: number; already_costed: number; factor: string; tax_mode: string; price_list: string | null
  effective_on: string | null; account: string | null; prepared_by: string | null; posted_by: string | null; reason: string | null; note: string | null
  reverses: { number: string | null; open: string } | null; reversed_by: { number: string; open: string } | null; kinds: Option[]
  products: { total: number; page: number; per: number; rows: CostRunLine[] }
  actions: { recalculate: boolean; replace: boolean; submit: boolean; post: boolean; cancel: boolean; undo: boolean }
}
export type CostRunValues = { method: string; value: string; price_list_id: string; tax_mode: string; effective_on: string; catch_up: boolean; overwrite: boolean
  products: { id: string; label: string; detail?: string | null }[] }
export type CostRunForm = Money & { methods: Option[]; tax_modes: Option[]; price_lists: Option[]; categories: Option[]; brands: Option[]; suppliers: Option[]
  warehouses: Option[]; accounts: Option[] | null; values: CostRunValues }
export type EstimateRow = { id: string; product: string; store: string | null; price: number | null; estimate: number | null; real: number | null; difference: string | null; real_factor: string | null }
export type EstimateList = Money & { summary: string; total: number; page: number; per: number; rows: EstimateRow[] }
export type SpendData = Money & { from: string; to: string; branch: string; branches: Option[]
  totals: { spend: number; bills: number; suppliers: number }
  compliance: { on_order: number; on_contract: number; received_no_order: number; no_order: number; on_order_pct: number; on_contract_pct: number }
  concentration: { top1: number; top5: number }
  variance: { variance: number; above: number; bills_above: number; held: number }
  rfq: { saved: number; rfqs: number; quotes_per_rfq: number | null; response_pct: number | null }
  months: { key: string; month: string; spend: number }[]; suppliers: { id: string; name: string; spend: number; share: number; bills: number }[]
  categories: { name: string; spend: number; share: number }[]; departments: { name: string; spend: number }[] }
export type Archivable = { archived: boolean; archived_note?: string | null; can_archive: boolean; archive_blockers: string[]; can_restore: boolean }
export type BranchRow = { id: string; code: string; name: string; hq: boolean; industry: string | null; tills: number; modules: string; archived: boolean }
export type BranchList = { total: number; page: number; per: number; can_create: boolean; rows: BranchRow[] }
export type OwnSetting = { key: string; label: string; help: string; type: string; options: Option[] | null; min: number | null; max: number | null
  company: string; value: string; may_change: boolean; who: string | null }
export type BranchDetail = Partial<Archivable> & {
  id: string | null; code?: string; hq?: boolean; can_edit?: boolean; legal_entities: Option[]; industries: Option[]
  values: { name: string; legal_entity_id: string; industry_id?: string; phone: string; address: string; tills?: string }
  sections?: { prefix: string; title: string; about: string; fields: OwnSetting[] }[]
  stores?: (Archivable & { id: string; code: string; name: string })[]
  tills?: (Archivable & { id: string; code: string; name: string; warehouse_id: string; store: string | null })[]
}
export type IndustryRow = Archivable & { id: string; code: string; name: string; module_key: string; module: string; branches: number; legal_entity_id: string; books: string | null; sort: number }
export type IndustryList = { can_create: boolean; modules: Option[]; legal_entities: Option[]; rows: IndustryRow[] }
export type EntityRow = Archivable & { id: string; name: string; registration_no: string; tin: string; vat_no: string; address: string; primary: boolean }
export type EntityList = { can_create: boolean; can_edit: boolean; rows: EntityRow[] }
/** The company's brand, or an industry's own (industry set): an empty field or a missing image uses the company's. */
export type BrandingData = { company: string; legal_name: string; color: string; menu_color: string; default_color: string; shown_color: string; receipt_logo: boolean | null
  company_receipt_logo: boolean; suggestion: string | null; industry: string | null; industry_name: string | null; trading_name: string; industries: { id: string; name: string }[]
  branch: string | null; branch_name: string | null; branches: { id: string; name: string; industry: string | null }[]; above: string; above_name: string | null
  logo_url: string | null; logo_dark_url: string | null; icon_url: string; assets: { kind: 'logo' | 'logo_dark' | 'icon'; label: string; hint: string; url: string | null; about: string | null }[] }
export type ReadingRow = { id: string; taken_at: string | null; person: string; customer_id: string | null; kind: string; reading: string; flag: string | null; flag_label: string
  tone: string; note: string | null; branch: string | null; by: string | null }
export type ReadingList = { total: number; page: number; per: number; patient_name: string | null; kinds: Option[]; flags: Option[]; can_service: boolean; rows: ReadingRow[] }
export type ReadingForm = { branches: Option[]; branch: string; kinds: Option[]; results: Record<string, Option[]>; currency: string; exponent: number; tax_groups: Option[] }
export type ScaleData = { prefixes: string; currency: string; exponent: number; rows: { id: string; plu: string; sku: string | null; name: string; unit: string | null; price: number | null }[] }
export type EmployeeRow = Archivable & { id: string; number: string; name: string; job_title: string | null; branch: string | null; department: string | null; type: string
  hire_date: string | null; contract_end: string | null; status: string }
type Sorted = { sort: string; dir: 'asc' | 'desc' }
type PeopleOptions = { branches: Option[]; departments: Option[]; types: Option[] }
export type EmployeeList = Sorted & { total: number; page: number; per: number; status: string; filters: PeopleOptions; checks: Option[]; can_create: boolean; can_manage: boolean; rows: EmployeeRow[] }
export type EmployeeValues = Record<string, string | boolean>
export type SalaryRow = { id: string; from: string; amount: number; reason: string | null; by: string | null; when: 'now' | 'later' | 'past'; can_remove: boolean }
export type EmployeeForm = Archivable & { clock?: boolean; id: string | null; number: string | null; status: string; can_terminate: boolean; currency: string; exponent: number; values: EmployeeValues
  pay_items: { rows: PayLine[]; choices: (Option & { kind: string; percent: boolean; value: string })[] }; can_add_items: boolean
  salaries: SalaryRow[]; salary_from: string; company_day_hours: number; genders: Option[]; users: Option[]; branches: Option[]; departments: Option[]; types: Option[]; pay_methods: Option[] }
export type TimesheetRow = { id: string; name: string; number: string; branch: string | null; department: string | null; left: boolean; days: number; hours: string; planned: string | null; late_days: number; late_minutes: number
  early_minutes: number; absent_days: number; leave_days: number; overtime: string; waiting: string; approved: string; overtime_paid: boolean; missing: number; on_duty: string | null; mine: boolean }
export type TimesheetDay = { date: string; plan: string | null; times: string; hours: string; notes: string[]; problem: boolean
  overtime: { hours: string; kind: string; status: string; status_label: string; approved: string; by: string | null; note: string | null; paid: string | null; can_decide: boolean } | null }
export type TimesheetData = Sorted & { month: string; from: string; to: string; total: number; page: number; per: number; filters: PeopleOptions; checks: Option[]; unlinked: number; rows: TimesheetRow[]
  totals: { hours: string; overtime: string; waiting: string; waiting_days: number; late_days: number; absent_days: number; missing: number }; waiting: { employee: string; date: string }[]
  person: { id: string; name: string; branch: string | null; day_hours: number; mine: boolean; days: TimesheetDay[]
    events: { id: string; kind: string; at: string; source: string; reason: string | null; by: string | null; voided: boolean; is_void: boolean }[] } | null }
export type RotaCell = { date: string; shift: string | null; name: string | null; times: string | null; colour: string | null; off: boolean; source: string | null; published: boolean; leave: string | null; warning: string | null }
export type RotaData = { branch: string; branches: Option[]; week: string; previous: string; next: string; label: string; filters: { departments: Option[]; types: Option[] }; shifts: { id: string; label: string; colour: string }[]
  days: { date: string; label: string; holiday: string | null; working: number; today: boolean }[]; rows: { id: string; name: string; job_title: string | null; department: string | null; hours: string; cells: RotaCell[] }[]
  unpublished: number; can_setup: boolean }
type ArchivedRow = { archived: boolean; archived_note: string | null; can_archive: boolean; archive_blockers: string[]; can_restore: boolean }
export type WorkShiftRow = ArchivedRow & { id: string; name: string; colour: string; starts_at: string; ends_at: string; break_minutes: number; hours: string; later: string | null }
export type WorkWeekRow = ArchivedRow & { id: string; name: string; days: Record<string, string | null>; summary: string; later: string | null; who: string[] }
export type WorkRules = { grace_minutes: string; late_mode: string; absent_mode: string; minimum_overtime_minutes: string; weekly_hours: string; count_early: boolean; rest_day_overtime: boolean; holiday_overtime: boolean; rest_rate: string; holiday_rate: string }
/** Clock-in devices (paid add-on): each device, how it is doing, and what to type into it (for HR). */
export type ClockDeviceRow = {
  id: string; name: string; brand: string; brand_label: string; branch: string | null; branch_id: string; connection: string; connection_label: string
  state: 'waiting' | 'ok' | 'quiet' | 'error' | 'off'; state_label: string; last_seen: string | null; last_scan: string | null; today: number; error: string | null; archived: boolean
  values: { name: string; brand: string; branch_id: string; connection: string; serial_no: string; host: string; port: string; username: string; allowed_ip: string; time_zone: string; kind_from: string; is_active: boolean; has_password: boolean }
  setup: { steps: string[]; fields: { label: string; value: string }[] } | null
  about: string[]
}
export type ClockDevicesData = {
  devices: ClockDeviceRow[]; waiting: { number: string; name: string; scans: number; first: string | null; last: string | null }[]; can_manage: boolean
  brands: Option[]; all_brands: Option[]; connections: Option[]; branches: Option[]; kind_from: Option[]; employees: Option[]; statuses: Option[]; zone: string
}
export type ClockScanRow = { id: string; when: string; number: string; person: string; device: string; state_label: string; status: string; status_label: string; verify: string; code: string }
export type ClockScanList = { total: number; page: number; per: number; rows: ClockScanRow[] }
export type ClockFileLook = { headings: string[]; columns: Record<string, string | null>; total: number; good: number; bad: { line: number; reason: string }[]; bad_count: number; unknown: number
  sample: { number: string; person: string; when: string; state: string }[] }


export type WorkingHoursData = { today: string; colours: Option[]; shifts: WorkShiftRow[]; weeks: WorkWeekRow[]; people: Option[]; departments: Option[]; without: number; year: number
  holidays: { date: string; name: string; is_holiday: boolean; statutory: boolean }[]; rules: WorkRules; modes: Option[] }
export type LeaveRow = { id: string; employee: string | null; branch: string | null; department: string | null; type: string | null; starts_on: string | null; ends_on: string | null; days: number; reason: string | null; note: string | null
  status: string; status_label: string; tone: string; document: boolean; can_decide: boolean; can_cancel: boolean }
export type LeaveList = Sorted & { filters: PeopleOptions; kinds: Option[]; total: number; waiting: number; page: number; per: number; statuses: Option[]; can_record: boolean; can_types: boolean; rows: LeaveRow[] }
export type PayrollRow = { id: string; number: string; month: string | null; people: number; gross: number; paye: number; net: number; status: string; status_label: string; tone: string }
export type PayrollList = Sorted & { years: Option[]; currency: string; exponent: number; total: number; page: number; per: number; statuses: Option[]; can_prepare: boolean; can_items: boolean; months: Option[]
  now: { month: string; year: string; pay_date: string }; rows: PayrollRow[] }
export type PayTotals = { people: number; gross: number; ssnit: number; paye: number; net: number }
export type PayslipRow = { id: string; employee: string; number: string; job_title: string; branch: string; department: string; type: string; left: boolean
  gross: number; ssnit: number; paye: number; net: number; paid_by: string; in_group: string; open: string }
export type PayrollDetail = { currency: string; exponent: number; id: string; number: string; month: string | null; status: string; status_label: string; tone: string; pay_date: string | null
  gross: number; paye: number; ssnit: number; net: number; prepared_by: string | null; approved_by: string | null; paid: string | null; profile: string | null; checked: string | null; rules_changed: boolean
  print: { payslips: string; sheet: string; list: string }
  people: number; shown: PayTotals; group: string; groups: (PayTotals & { name: string })[]; sort: string; dir: 'asc' | 'desc'
  filters: PeopleOptions & { pay: Option[]; statuses: Option[]; groups: Option[] }; payslips: PayslipRow[]
  changes: { since: string; total: number; joined: string[]; left: string[]; rows: { name: string; what: string; before: number | null; after: number | null }[] } | null
  bonuses: { people: number; total: number; changed: boolean; month: string; names: { name: string; people: number; total: number }[] }
  attendance: { waiting: { people: string; hours: string; month: string; can_open: boolean } | null; can_decide: boolean
    rows: { employee: string; name: string; kind: 'late' | 'absent'; what: string; amount: number; status: 'suggested' | 'deducted' | 'removed'; by: string | null }[] }
  actions: { recalculate: boolean; approve: boolean; pay: { accounts: Option[]; bank: string; cash: string; today: string } | null } }
export type LoanRow = { id: string; number: string; employee: string | null; branch: string | null; department: string | null; kind: string; issued_on: string | null; amount: number; monthly: number; owed: number }
export type LoanList = Sorted & { filters: PeopleOptions; kinds: Option[]; owed: number; currency: string; exponent: number; total: number; page: number; per: number; can_issue: boolean; rows: LoanRow[]
  form: { employees: Option[]; kinds: Option[]; accounts: Option[]; account: string; first_month: string; today: string } | null }
export type MyHrData = { shifts: { date: string; text: string; off: boolean; holiday: string | null }[]
  hours: { month: string; worked: string; days: number; overtime: string; approved: string; late: string | null; missing: string[]; overtime_paid: boolean } | null; currency: string; exponent: number; name: string; types: Option[]; balances: { name: string; left: number | null; allowance: number | null }[]
  requests: LeaveRow[]; payslips: { id: string; month: string | null; net: number; open: string }[]
  payslip_password: { set: boolean; set_on: string | null; birth: boolean } }
export type PayslipSendRow = { id: string; payslip_id: string; name: string; when: string; by: string; email: string; notice: string; password: string }
export type PayslipSends = { can_send: boolean; rows: PayslipSendRow[] }
export type HealthData = { checks: { check: string; status: 'ok' | 'warning' | 'fail'; detail: string }[]; slow_over: string
  slow: { id: string; page: string; times: number; avg: string; max: string; queries: number; last: string }[] }
export type BackupDestinationRow = { id: string; name: string; type: string; type_label: string; keep: number; active: boolean; error: string | null; last_ok: string | null; config: Record<string, string> }
export type BackupsData = { passphrase_set: boolean; types: Option[]; fields: Record<string, { key: string; label: string; secret: boolean }[]>; destinations: BackupDestinationRow[]
  runs: { id: string; when: string | null; file: string; status: string; error: string | null; size: string; copies: { name: string; ok: boolean }[]; check: string | null; download: string | null }[] }
export type LicenceData = { state: string; state_label: string; tone: string; customer: string | null; short: string | null; message: string | null; read_only: boolean
  expires_on: string | null; days_left: number | null; usage: { label: string; used: number; max: number | null; full: boolean }[]; covers: { label: string; value: string }[]
  last_checkin: string | null; can_manage: boolean; can_checkin: boolean; code: string | null; qr: string | null; vendor: string | null; phone: string | null; email: string | null
  website: string | null; product: string | null }
export type AuditRow = { id: string; seq: number; when: string | null; by: string | null; action: string; record: string; source: string; computer: string | null; ip: string | null; reason: string | null }
export type AuditList = { total: number; page: number; per: number; sources: Option[]; computers: Option[]; can_verify: boolean; rows: AuditRow[] }
export type AuditEntry = { seq: number; when: string | null; action: string; action_key: string; by: string | null; source: string; node: string | null; record: string; record_id: string | null
  ip: string | null; ip_lookup: string | null; computer: string | null; computer_name: string | null; mac: string | null; local_ip: string | null; browser: string | null; app: string | null
  reason: string | null; hash: string | null; changes: { field: string; value: string }[] }
export type ProblemReport = { id: string; number: string; when: string | null; ago: string | null; from: string | null; source: string; page: string | null; message: string; status: string
  status_label: string; resolution: string | null; send_error: string | null; screenshot: string | null; context: string }
/** Support console (licence server only): one client installation from its hourly health report. */
export type SupportConsoleRow = { license_id: string; reference: string; client: string; state: 'fail' | 'silent' | 'warning' | 'ok' | 'none'; label: string; problems: string[]
  backups: string | null; open_reports: number; access: string | null; version: string | null; last_report: string | null }
export type SupportConsoleList = { rows: SupportConsoleRow[]; total: number; counts: Record<string, number>; labels: Record<string, string> }
export type SupportConsoleDetail = SupportConsoleRow & { checks: { check: string; status: string; detail: string }[]; sent_at: string | null
  devices: { active: number; with_problems: number; problems: string[] }; reports: { number: string; summary: string; opened_at: string | null }[] }
export type ProblemReportList = { total: number; page: number; per: number; status: string; statuses: Option[]; sources: Option[]; sent_to: string; rows: ProblemReport[] }
export type IntegrationsData = { counts: Record<string, number>
  cards: { id: string; title: string; state: string; state_label: string; always: boolean; what: string; detail: string; last_ok: string | null; failed: number; url: string | null; link: string | null }[] }
export type ShownOnce = { title: string; value: string; second?: string }
export type ApiClientsData = { openapi: string; scopes: Option[]; events: Option[]; users: Option[]; branches: Option[]
  rows: { id: string; name: string; scopes: string[]; acts_as: string | null; branch: string | null; last_used: string | null; webhooks: number; active: boolean }[] }
export type MomoField = { key: string; label: string; secret: boolean; saved: boolean; value: string }
export type MomoData = { total: number; page: number; per: number; statuses: Option[]; about: string
  gateway: { provider: string; active: boolean; providers: Option[]; fields: Record<string, MomoField[]>; callback: string | null } | null
  rows: { id: string; when: string | null; status: string; status_label: string; tone: string; message: string | null; amount: string; network: string | null; phone: string | null
    sale: string | null; transaction: string | null; branch: string | null; till: string | null; cashier: string | null }[] }
export type SupportAccessData = { can_grant: boolean; levels: Option[]; branches: Option[]; durations: Option[]; reports: Option[]
  rows: { id: string; state: string; tone: string; level: string; branch: string | null; reason: string; from: string | null; until: string | null; by: string | null; withdrawn_by: string | null; can_revoke: boolean }[] }
export type SyncPeerRow = { id: string; name: string; about: string; last_sync: string | null; status: string; tone: string; waiting: string; error: string | null; active: boolean
  can_sync: boolean; can_resync: boolean; review: { items: { group: string; event: string; n: number }[]; groups: Option[] } | null
  groups: { key: string; label: string; mode: string }[] }
export type SyncData = { node: string; is_branch: boolean; modes: Option[]; empty: string; rows: SyncPeerRow[] }
export type GoLiveStep = { key: string; title: string; why: string; done: boolean; skipped: boolean; optional: boolean; by: string | null; note: string | null; link: string | null; manual: boolean }
export type GoLiveData = { currency: string; exponent: number; exists: boolean; status: string; status_label: string; live_since: string | null; rollback_reason: string | null
  summary: { sources: string; cutover: string; pilot: string; date: string; progress: string }
  plan: { sources: string[]; cutover_mode: string; pilot_mode: string; go_live_on: string; parallel_until: string; pilot_branch_ids: string[]; support_email: string; pilot_report_time: string }
  choices: { sources: Option[]; cutover: Option[]; pilot: Option[]; branches: Option[]; users: Option[] }
  steps: GoLiveStep[]
  figures: { rows: { label: string; money: boolean; ours: number; old: number | null; difference: number | null }[]; opening_left: number; problems: string[]; ok: boolean }
  old_totals: { key: string; label: string; value: string }[]
  parallel: { id: string; day: string; branch: string | null; old: number; new: number; difference: number; bad: boolean; old_cash: number | null; new_cash: number | null; note: string | null }[] | null
  practice: { name: string } | null
  practice_result: { name: string; logins: { name: string; email: string; username: string }[]; copied: Record<string, number>; problems: string[] } | null
  report: { title: string; lines: string[]; warnings: string[] } | null
  snapshot: { file: string; ago: string | null; status: string } | null; open_steps: string[]
  actions: { snapshot: boolean; start_parallel: boolean; go_live: boolean; roll_back: boolean } }
export type ImportPageData = { type: string; types: Option[]; sources: Option[]; description: string; asks_industry: boolean; industries: Option[]; industry: string; asks_as_of: boolean
  as_of: string; context: string | null; contexts: Option[]; warehouses: Option[]; reasons: Option[]; categories: Option[]; current: string | null; products: boolean; new_products: boolean
  columns: { name: string; required: string; help: string; example: string }[]
  history: { id: string; when: string | null; who: string | null; what: string; file: string; status: string; rows: number; errors: number; checked: boolean }[] }
export type ImportUpload = { token: string; file: string; headings: string[]; rows: Record<string, string>[]; total: number; mapping: Record<string, string> }
export type ImportResult = { id: string; status: string; status_label: string; file: string; running: boolean
  progress: { label: string; done: number; total: number; left: string | null } | null; total: number; ok: number; errors: number; counts: string[]; ignored: string[]
  link: { label: string; open: string } | null; results: { row: number; ref: string; outcome: string; message: string }[] }
export type CrmActivityRow = { id: string; type: string; subject: string; details: string | null; due_at: string | null; late: boolean; who: string | null; done: string | null
  outcome: string | null; by: string | null; can_do: boolean }
export type FollowUpChoices = { types: Option[]; people: Option[]; me: string; due: string }
export type CrmLeadRow = { id: string; number: string; name: string; company: string | null; phone: string | null; email: string | null; interest: string | null; source: string
  status: string; status_label: string; tone: string; worth: number | null; owner: string | null; open: boolean }
export type CrmLeadList = { currency: string; exponent: number; total: number; page: number; per: number; open: string; statuses: Option[]; sources: Option[]; people: Option[]
  can_create: boolean; can_convert: boolean; rows: CrmLeadRow[] }
export type CrmLeadDetail = FollowUpChoices & { currency: string; exponent: number; id: string | null; number: string | null; open: boolean; status_label: string | null
  customer: { name: string | null; open: string } | null
  values: { name: string; company_name: string; source: string; phone: string; email: string; status: string; interest: string; value: string; branch_id: string; owner_id: string
    notes: string; consents: Record<string, boolean> }
  sources: Option[]; statuses: Option[]; branches: Option[]; people: Option[]; can_edit: boolean; can_convert: boolean; activities: CrmActivityRow[] }
export type CrmDealRow = { id: string; number: string; title: string; contact: string; stage: string | null; status: string; tone: string; value: number; weighted: number | null
  closes: string | null; late: boolean; quote: string | null; owner: string | null; lost_reason: string | null }
export type CrmDealList = { currency: string; exponent: number; total: number; page: number; per: number; status: string; statuses: Option[]; stages: Option[]; people: Option[]
  can_create: boolean; rows: CrmDealRow[] }
export type CrmDealDetail = FollowUpChoices & { currency: string; exponent: number; id: string | null; number: string | null; status: string; status_label: string; tone: string
  stage: string | null; lost_reason: string | null
  values: { title: string; stage_id: string; customer_id: string; customer_name: string | null; lead_id: string; lead_name: string | null; value: string; expected_close_on: string
    branch_id: string; owner_id: string; notes: string }
  stages: Option[]; branches: Option[]; people: Option[]; quote: { number: string | null; open: string } | null
  actions: { edit: boolean; quote: boolean; win: boolean; lose: boolean; reopen: boolean }; activities: CrmActivityRow[] }
export type CrmPipelineData = { currency: string; exponent: number; mine: boolean; can_move: boolean; can_create: boolean; open: number; weighted: number; won: number; won_value: number; lost: number
  columns: { id: string; name: string; probability: number; total: number; weighted: number
    deals: { id: string; number: string; title: string; who: string; value: number; closes: string | null; late: boolean; quote: string | null; owner: string | null }[] }[] }
export type CrmFollowUpList = { total: number; page: number; per: number; mine: boolean; open: string; types: Option[]; people: Option[]
  rows: { id: string; due_at: string | null; late: boolean; type: string; subject: string; details: string | null; with: string; open: string | null; who: string | null; done: string | null
    outcome: string | null; can_do: boolean }[] }
export type CrmCampaignList = { can_create: boolean
  rows: { id: string; number: string; name: string; body: string; channel: string; status: string; status_label: string; tone: string; send_at: string | null; sent: number; skipped: number
    delivered: number | null; failed: number | null; sent_at: string | null; can_edit: boolean; can_send: boolean; later: boolean; reach: number | null; can_cancel: boolean }[] }
export type CrmCampaignForm = { currency: string; exponent: number; id: string | null; number: string | null; channels: Option[]; branches: Option[]; tags: string[]; industries: Option[] | null
  values: { name: string; industry_id: string; channel: string; subject: string; whatsapp_template: string; body: string; send_at: string
    audience: { tags: string[]; branch_id: string; min_spent: string; bought_within_days: string; not_bought_days: string; include_leads: boolean } } }
export type CrmStageList = { kinds: Option[]; rows: (Archivable & { id: string; sort: number; name: string; kind: string; kind_label: string; probability: number; deals: number })[] }
export type LogJob = { id: string; number: string; source: string | null; contact: string; address: string; zone: string | null; rider: string | null; collect: number; collected: number
  promised: string | null; done: string | null; late: boolean; attempts: number; status: string; status_label: string; tone: string }
export type LogRun = { id: string; number: string; rider_id: string | null; rider: string; courier_id: string | null; charge: number; vehicle_id: string | null; vehicle: string | null; note: string | null; status: string; status_label: string; tone: string; started: string | null
  finished: string | null; stops: number; delivered: number; cash_expected: number | null; cash_counted: number | null; settled_by: string | null; can_settle: boolean; jobs: LogJob[] }
export type LogBoard = { currency: string; exponent: number; branch: string; branches: Option[]; riders: Option[]; couriers: Option[]; vehicles: (Option & { expired: string[] })[]; can: { dispatch: boolean; cash: boolean }; late: number; out: number; cash: number
  orders: { id: string; number: string; customer: string; phone: string | null; address: string; total: number; paid: boolean; placed: string | null }[]; waiting: LogJob[]; runs: LogRun[] }
export type LogJobList = { currency: string; exponent: number; total: number; page: number; per: number; statuses: Option[]; riders: Option[]; rows: LogJob[] }
export type LogRunList = { currency: string; exponent: number; total: number; page: number; per: number; statuses: Option[]; riders: Option[]; rows: LogRun[] }
export type LogJobDetail = LogJob & { currency: string; exponent: number; phone: string | null; landmark: string | null; note: string | null; packages: number; run: string | null; source_label: string
  source_link: string | null; items: { name: string; qty: string; unit: string }[]; received_by: string | null; code_ok: boolean; paid_label: string | null; paid_reference: string | null; reason: string | null
  map: string | null; photo: string | null; signature: string | null; track: string | null; methods: Option[]; actions: { deliver: boolean; fail: boolean; retry: boolean; cancel: boolean; code: boolean } }
/** Logistics → Vehicles and Couriers. Amounts in rows are minor units; in `values` they are what a form shows. */
export type LogArchive = { archived: boolean; archived_note: string | null; can_archive: boolean; can_restore: boolean }
type LogPeriod = { currency: string; exponent: number; can_change: boolean; branches: Option[]; from: string; to: string }
export type LogCost = { km: number; litres: number; fuel: number; papers: number; service: number; total: number; per_km: number | null; per_100: number | null; deliveries: number }
export type LogVehicleValues = { branch_id: string; reg_no: string; name: string; kind: string; fuel: string; asset_id: string; odometer_km: string }
export type LogVehicle = LogArchive & { id: string; reg_no: string; name: string | null; branch: string; kind_label: string; fuel_label: string; km: number | null; cost: LogCost; values: LogVehicleValues
  next_paper: { label: string; on: string; state: string } | null }
type LogVehicleChoices = { kinds: Option[]; fuels: Option[]; assets: Option[] }
export type LogVehicleList = LogPeriod & LogVehicleChoices & { rows: LogVehicle[] }
export type LogPaper = { id: string; kind: string; kind_label: string; number: string | null; starts: string; expires: string; cost: number; cost_text: string; state: string }
export type LogVehicleDetail = LogPeriod & LogVehicleChoices & LogVehicle & { paper_kinds: Option[]; asset: { name: string; number: string } | null; papers: LogPaper[]
  logs: { id: string; day: string; litres: number; amount: number; km: number; by: string; own: boolean; note: string | null }[] }
export type LogCourierValues = { branch_id: string; name: string; phone: string; charge: string; supplier_id: string }
export type LogCourier = LogArchive & { id: string; name: string; branch: string; supplier: string | null; runs: number; sent: number; delivered: number; charges: number; values: LogCourierValues }
export type LogCourierList = LogPeriod & { rows: LogCourier[] }
/** Wholesale → Trade accounts, Tiers & deals. Amounts in rows are minor units; in `values` they are what a form shows. */
export type TradeAccountValues = { customer_id: string; tier_id: string; rep_id: string; minimum: string; order_note: string; backorders: boolean }
export type TradeAccountRow = LogArchive & { archive_blockers: string[]; id: string; customer_id: string; name: string; code: string; phone: string | null; tier: string | null; rep: string | null; price_list: string | null
  discount: string | null; minimum: number; ordered: number; last: string | null; balance: number; overdue: number; limit: number | null; hold: boolean; statement_sent: string | null; portal_people: number; values: TradeAccountValues }
export type TradeAccountList = { currency: string; exponent: number; total: number; page: number; per: number; sort: string; dir: 'asc' | 'desc'; can_change: boolean; tiers: Option[]; reps: Option[]
  can_send: boolean; periods: Option[]; monthly: boolean; portal: boolean; rows: TradeAccountRow[] }
export type TradePortalPerson = { id: string; name: string; phone: string | null; email: string | null; last: string | null; added_by: string | null }
export type TradePortalInfo = { link: string; can_change: boolean; payments: boolean; warehouse_id: string; supplied_from: string | null; warehouses: Option[]; people: TradePortalPerson[] }
export type TradeTierValues = { name: string; price_list_id: string; discount: string; minimum: string }
export type TradeTierRow = LogArchive & { archive_blockers: string[]; id: string; name: string; price_list: string | null; accounts: number; values: TradeTierValues }
export type TradeDealValues = { name: string; count_in: string; steps: { from: string; percent: string }[]; products: Option[]; category_ids: string[]; tier_ids: string[]; starts_on: string; ends_on: string }
export type TradeDealRow = LogArchive & { archive_blockers: string[]; id: string; name: string; for: string; covers: string; state: 'running' | 'later' | 'ended'; values: TradeDealValues }
/** Wholesale → Pick lists and Back-orders (part 2). Quantities are display strings in the line's unit. */
export type PickWaiting = { id: string; order: string; customer: string | null; since: string | null; lines: number; backorder: boolean; value: number; currency: string; exponent: number; stock: 'all' | 'some' | 'none' }
export type PickListRow = { id: string; number: string; status: string; status_label: string; tone: string; orders: number; lines: number; packages: number; created_by: string; created_at: string | null; done_at: string | null }
export type PickingPageData = { stores: Option[]; store: string | null; show: string; total: number; page: number; per: number; waiting: PickWaiting[]; lists: PickListRow[] }
export type PickPackage = { no?: number; kind: string; order_id: string; weight: string; lines: Record<string, string> }
export type PickListDetail = { id: string; number: string; status: string; status_label: string; tone: string; store: string; uses_bins: boolean; note: string | null
  created_by: string; created_at: string | null; picked_by: string | null; picked_at: string | null; done_by: string | null; done_at: string | null; cancel_reason: string | null
  kinds: Option[]; deliveries: { number: string; open: string | null }[]
  lines: { id: string; bin: string | null; sku: string; name: string; unit: string; qty: string; picked: string | null; order: string | null; customer: string | null }[]
  orders: { id: string; order: string | null; customer: string | null; open: string; lines: { id: string; item: string; unit: string; picked: string }[] }[]
  packages: PickPackage[]; actions: { pick: boolean; pack: boolean; dispatch: boolean; cancel: boolean; print: string; labels: string | null } }
export type BackorderRow = { id: string; order_id: string; order: string; customer: string | null; customer_open: string | null; item: string; unit: string; ordered: string
  delivered: string; waiting: string; since: string | null; in_stock: string; can_go: 'all' | 'some' | 'none' }
export type BackorderList = { stores: Option[]; store: string | null; total: number; page: number; per: number; rows: BackorderRow[] }
/** Wholesale → Rebates (part 3a). Amounts are minor units. */
export type RebateRow = { id: string; number: string | null; customer: string; customer_id: string; scheme: string; period: string; base: number; rate: string; amount: number
  total: number; vat: 'lower' | 'outside'; status: 'proposed' | 'issued' | 'cancelled'; status_label: string; payout: string | null; goods_left: number | null; invoices: number
  issued: { by: string; on: string } | null; cancel_reason: string | null; credit_notes: { number: string; invoice: string | null; total: number; open: string | null }[]
  refund: { number: string; method: string; reference: string | null } | null; worked_out: string | null }
export type RebateList = { currency: string; exponent: number; total: number; page: number; per: number; status: string; counts: Record<string, number>; can_change: boolean; can_pay: boolean
  payouts: Option[]; methods: Option[]; networks: Option[]; scheme_choices: Option[]; rows: RebateRow[] }
export type RebateSchemeValues = { name: string; period: string; vat: string; steps: { from: string; percent: string }[]; products: Option[]; category_ids: string[]; tier_ids: string[]; starts_on: string; ends_on: string }
export type RebateSchemeRow = LogArchive & { archive_blockers: string[]; id: string; name: string; period: string; vat: 'lower' | 'outside'; steps: string; for: string; covers: string
  ended: Option[]; state: 'running' | 'later' | 'ended'; values: RebateSchemeValues }
export type RebateSchemeList = { currency: string; exponent: number; can_change: boolean; periods: Option[]; vat: Option[]; tier_choices: Option[]; categories: Option[]; schemes: RebateSchemeRow[] }
export type TradeTermsList = { currency: string; exponent: number; can_change: boolean; count_in: Option[]; categories: Option[]; price_lists: Option[]; tier_choices: Option[]; tiers: TradeTierRow[]; deals: TradeDealRow[] }
export type LogSlotValues = { branch_id: string; days: string[]; starts_at: string; ends_at: string; cutoff_minutes: string; capacity: string; is_active: boolean }
export type LogZoneList = { can_create: boolean; branches: Option[]; currency: string; exponent: number; days: Option[]; fee_ready: boolean
  slots: { id: string; branch: string; days: string; values: LogSlotValues }[]
  rows: (Archivable & { id: string; name: string; branch: string; values: { branch_id: string; name: string; areas: string[]; minutes: string; fee: string; free_over: string } })[] }
export type VanValues = { branch_id: string; name: string; vehicle_reg: string; rep_user_id: string; home_warehouse_id: string }
export type VanList = { can_create: boolean; can_move: boolean; form: { branches: Option[]; reps: Option[]; warehouses: (Option & { branch_id: string })[] } | null
  rows: (Archivable & { id: string; code: string; name: string; reg: string | null; rep: string | null; home: string | null; stock: string; can_edit: boolean; values: VanValues })[] }
export type SettlementList = { currency: string; exponent: number; total: number; page: number; per: number; statuses: Option[]
  rows: { id: string; number: string; day: string | null; van: string | null; sales: number; cash: number | null; stock: number | null; status: string; status_label: string; tone: string }[] }
export type SettlementDetail = { currency: string; exponent: number; id: string; number: string; status: string; status_label: string; tone: string; van: string | null; reg: string | null
  day: string | null; rep: string | null; sales: number; cash_expected: number | null; cash_counted: number | null; stock_variance: number | null; started_by: string | null
  submitted_by: string | null; posted_by: string | null; note: string | null
  lines: { product_id: string; sku: string; name: string; expected: string; counted: string; difference: string | null; unload: string; stays: string | null
    values: { counted: string; unload: string } }[]
  actions: { count: boolean; submit: boolean; post: boolean; cancel: boolean } }
export type RouteValues = { name: string; branch_id: string; van_warehouse_id: string; rep_user_id: string; days: string[]; stops: Option[] }
export type RouteList = { can_create: boolean; days: Option[]; branches: Option[]; reps: Option[]; vans: (Option & { branch_id: string })[]
  rows: (Archivable & { id: string; code: string; name: string; days: string; van: string | null; rep: string | null; customers: number; can_edit: boolean; values: RouteValues })[] }
export type VisitList = { total: number; page: number; per: number; outcomes: Option[]
  rows: { id: string; when: string | null; rep: string | null; customer: string | null; route: string | null; outcome: string; tone: string; note: string | null; location: string | null
    map: string | null }[] }
export type TargetValues = { user_id: string; year: string; month: string; target: string; visit_target: string }
export type TargetList = { currency: string; exponent: number; reps: Option[]; months: Option[]; year: number; month: number
  rows: { id: string; rep: string; period: string; target: number; visits: number | null; values: TargetValues }[] }
export type StyleRow = Archivable & { id: string; code: string; name: string; season: string | null; collection: string | null; products: number; price: number | null; for_sale: boolean }
export type StyleList = { currency: string; exponent: number; total: number; page: number; per: number; can_create: boolean; seasons: Option[]; rows: StyleRow[] }
export type StyleCell = { id: string; sku: string; on_hand: string; sold: string }
export type StyleDetail = Archivable & { currency: string; exponent: number; id: string; code: string; name: string; season: string | null; collection: string | null
  price: number | null; for_sale: boolean; description: string | null; category: string | null; brand: string | null; tax: string | null; sizes: string[]; colours: string[]
  cells: Record<string, Record<string, StyleCell>>; missing: number; actions: { edit: boolean; generate: boolean; price: boolean } }
export type StyleValues = { name: string; industry_id: string; category_id: string; brand_id: string; tax_group_id: string; season: string; collection: string; price: string
  sizes: string[]; colours: string[]; description: string; is_active: boolean }
export type StyleForm = { id: string | null; code: string | null; categories: Option[]; brands: Option[]; taxes: Option[]; industries: Option[]; values: StyleValues }
export type AlterationRow = { id: string; number: string; customer: string; phone: string | null; garment: string; work: string; charge: number; due: string | null
  tailor: string | null; status: string; status_label: string; tone: string; next: Option[]; can_hand_over: boolean }
export type AlterationList = { currency: string; exponent: number; total: number; page: number; per: number; statuses: Option[]; can_create: boolean; branches: Option[]
  rows: AlterationRow[] }
export type SellThrough = { currency: string; exponent: number; from: string; to: string; season: string; seasons: Option[]
  styles: { id: string; code: string; name: string; season: string | null; collection: string | null; sold: string; on_hand: string; sell_through: string; revenue: number }[]
  consignment: boolean; can_settle: boolean; owed: { consignor_id: string; name: string; branch_id: string; branch: string; qty: string; sold: number; owed: number }[] }
export type RepairRow = { id: string; number: string; received: string | null; customer: string; phone: string | null; device: string; serial: string | null; status: string
  status_label: string; tone: string; warranty: boolean; promised: string | null }
export type RepairList = { total: number; page: number; per: number; statuses: Option[]; can_create: boolean; branches: Option[]; rows: RepairRow[] }
export type RepairDetail = { currency: string; exponent: number; id: string; number: string; status: string; status_label: string; tone: string; received: string | null
  customer: string; phone: string | null; device: string; serial: string | null; serial_open: string | null; fault: string; accessories: string | null; promised: string | null
  warranty: boolean; supplier: string | null; rma: string | null; lines: { id: string; name: string; qty: string; price: number; amount: number }[]; charge: number
  line_values: { product_uom_id: string; unit: string; qty: string }[]; log: { when: string; status: string; by: string; note: string | null }[]; next: Option[]; warehouses: Option[]
  actions: { progress: boolean; lines: boolean; hand_over: boolean } }
export type SerialRow = { id: string; serial: string; product: string | null; status: string; status_label: string; tone: string; where: string | null; warranty: string | null }
export type SerialList = { total: number; page: number; per: number; statuses: Option[]; can_register: boolean; gaps: number; warehouses: Option[]; rows: SerialRow[] }
export type SerialDetail = { id: string; serial: string; product: string | null; sku: string | null; status: string; status_label: string; tone: string; where: string | null
  sold: string | null; receipt: string | null; sale_open: string | null; customer: string | null; warranty: string | null; in_warranty: boolean | null
  history: { id: string; when: string; what: string; where: string; reason: string | null; by: string | null; posted_by: string | null }[] }
export type MfgTable = { headings: string[]; rows: (string | number)[][]; numeric: number[] }
export type MfgOrderRow = { id: string; number: string; product: string | null; warehouse: string | null; planned: string; done: string; due: string | null
  status: string; status_label: string; tone: string }
export type MfgOrderList = { total: number; page: number; per: number; open: boolean; statuses: Option[]; can_create: boolean; rows: MfgOrderRow[] }
export type MfgOrderValues = { warehouse_id: string; product_id: string; qty: string; due_on: string; customer_order_id: string; customer_order: string | null; note: string }
export type MfgOrderForm = { warehouses: Option[]; products: Option[]; values: MfgOrderValues }
export type MfgOrderDetail = { currency: string; exponent: number; id: string; number: string; status: string; status_label: string; tone: string; product: string | null
  sku: string | null; warehouse: string | null; planned: string; done: string; scrapped: string; qc_required: boolean; awaiting_qc: string; due: string | null
  bom: { label: string; open: string } | null; customer_order: string | null; parent: { number: string; open: string } | null; raised_by: string | null
  released_by: string | null; released_at: string | null; closed_by: string | null; close_reason: string | null; note: string | null
  cost: { material: number; labour: number; by_product: number; output: number; wip: number; variance: number; per_unit: number | null }
  materials: MfgTable; operations: MfgTable
  costs: { id: string; when: string; what: string | null; minutes: string; amount: number; by: string | null }[]
  checks: { id: string; number: string; when: string; passed: string; failed: string; checks: string; note: string | null; by: string | null }[]
  batches: boolean; issue_lines: { id: string; item: string; planned: string; issued: string; issued_milli: number }[]; steps: Option[]
  actions: { release: boolean; output: boolean; inspect: boolean; issue: boolean; time: boolean; return: boolean; finish: boolean; cancel: boolean } }
export type BomRow = { id: string; code: string; product: string | null; batch: string; lines: number; qc: boolean; status: string; status_label: string; tone: string }
export type BomList = { total: number; page: number; per: number; statuses: Option[]; can_create: boolean; rows: BomRow[] }
export type BomDetail = { currency: string; exponent: number; id: string; code: string; status: string; status_label: string; tone: string; product: string | null
  sku: string | null; batch: string; qc_required: boolean; note: string | null; estimate: { per_unit: number; material: number; labour: number; by_product: number }
  lines: MfgTable; operations: MfgTable; warehouses: Option[]
  actions: { edit: boolean; activate: boolean; revise: boolean; make: boolean; archive: boolean } }
export type BomLineValues = { kind: string; product_uom_id: string; unit: string | null; qty: string; scrap_pct: string; backflush: boolean }
export type BomOperationValues = { name: string; work_centre_id: string; setup_minutes: string; run_minutes: string; backflush: boolean }
export type BomValues = { product_id: string; product: string | null; output_qty: string; qc_required: boolean; note: string; lines: BomLineValues[]; operations: BomOperationValues[] }
export type BomForm = { id: string | null; code: string | null; kinds: Option[]; work_centres: Option[]; values: BomValues }
export type MfgPlan = { warehouses: Option[]; warehouse: string; can_make: boolean
  make: { product_id: string; sku: string; name: string; level: number; needed: string; on_hand: string; coming: string; suggested: string; bom: string }[]
  buy: { sku: string; name: string; needed: string; on_hand: string; on_order: string; suggested: string }[]
  load: { work_centre: string; hours: number; per_day: number; days: number | null }[] }
export type WorkCentreValues = { name: string; branch_id: string; hourly_rate: string; hours_per_day: string }
export type WorkCentreRow = Archivable & { id: string; code: string; name: string; branch: string | null; rate: number; hours: string; can_edit: boolean; values: WorkCentreValues }
export type WorkCentreList = { currency: string; exponent: number; can_create: boolean; branches: Option[]; rows: WorkCentreRow[] }
export type NotificationItem = { id: string; title: string; body: string | null; status: string; at: string | null; read: boolean; url: string | null }
export type AuthChallenge = { provider: string; providers: { id: string; label: string }[]; recoverable: boolean; name: string }
export type AuthState = { company: string; color: string; logo: string | null; logo_dark: string | null; tagline: string | null; signed_in: boolean
  challenge: AuthChallenge | null; passkey_message: string | null; powered_by: Frame['powered_by']
  demo: { password: string; people: { who: string; username: string; pin: string | null; where: string }[]; tills?: { code: string; name: string }[] } | null
  change_password: { name: string } | null }
export type ResetStep = { step: 'code' | 'asked' | 'second' | 'new' | 'done'; message?: string; login?: string }
export type ReconfirmState = { confirmed: boolean; minutes: number; app: boolean; passkey: boolean; password: boolean; sent_to: string | null }
export type ProfilePrefs = { home: string; rows: number; theme: string; date: string; density: string; office_look: string }
export type ProfileData = { name: string; email: string; photo: string | null; has_photo: boolean; look: string; looks: (Option & { detail: string })[]
  prefs: ProfilePrefs; homes: Option[]; rows: Option[]; dates: Option[]; themes: Option[]; densities: Option[]; office_looks: Option[]; channels: Option[]
  topics: { id: string; label: string; detail: string; channels: string[]; on: string[] }[]
  two_factor: { enabled: boolean; recoverable: boolean; can_regenerate: boolean; codes_left: number; required: boolean; by_code: boolean }
  passkeys: { id: string; name: string; last_used: string }[]; help: { vendor: string | null; phone: string | null; email: string | null } }
export type ProfileSave = { name: string; email: string; look: string; prefs: ProfilePrefs; notify: Record<string, string[]>; password?: string; password_confirmation?: string
  current_password?: string }
export type DepartmentRow = Archivable & { id: string; code: string; name: string; can_edit: boolean }
export type DepartmentList = { can_create: boolean; rows: DepartmentRow[] }
export type PayItemRow = Archivable & { id: string; code: string; name: string; kind: string; basis: string; taxable: boolean; follows_leave: boolean; value: string
  account_id: string; account: string | null; people: number; can_edit: boolean }
export type OwnListRow = { code: string; name: string; own: boolean; shown: boolean; can_hide: boolean; flags: string[]; days?: string; paid?: boolean; needs_document?: boolean; used?: boolean }
export type OwnList = { key: string; label: string; for: string; flags: { id: string; label: string; hint: string }[]; rows: OwnListRow[] }
export type OwnListSave = { code: string; name: string; flags: string[]; days: string; paid: boolean; needs_document: boolean }
export type PayItemList = { can_manage: boolean; kinds: Option[]; bases: Option[]; accounts: Option[]; rows: PayItemRow[] }
export type PayItemSave = { name: string; kind: string; basis: string; value: string; taxable: boolean; follows_leave: boolean; account_id: string }
/** One allowance or deduction on the employee form; months as 2026-09, empty = always had it / no end. */
export type PayLine = { id: string | null; item: string; value: string; from: string; to: string }
export type BonusRow = { id: string; name: string; employee: string; number: string; branch: string | null; department: string | null; amount: number; how: string | null; by: string | null }
export type BonusData = { currency: string; exponent: number; month: string; label: string; open: boolean; can_manage: boolean; run: { id: string; number: string; status: string } | null
  total: number; bases: Option[]; filters: PeopleOptions; people: Option[]; rows: BonusRow[] }
export type BonusGive = { name: string; month: string; basis: string; value: string; share: boolean; who: string; branch: string[]; department: string[]; type: string[]; people: string[] }
export type PayrollRuleValues = { bands: { width: string; rate: string }[]; employee: string; employer: string; tier1: string; tier3_relief: string; ot_threshold: string
  ot_low: string; ot_high: string; hours: string; max_basic: string; bonus_rate: string; bonus_limit: string }
export type PayrollRules = { can_verify: boolean; can_payroll: boolean; sets: { id: string; from: string; current: boolean; checked: boolean }[]
  profile: { id: string; name: string; from: string; current: boolean; used: string | null; own: boolean; verified: string | null; bands: { band: string; rate: string }[]; note: string; values: PayrollRuleValues } | null }
export type SetupBranch = { name: string; is_hq: boolean; tills: string; modules: string[] }
export type SetupValues = { deployment_mode: string; company: { name: string; country_code: string; currency_code: string; timezone: string }
  legal_entity: { name: string; tin: string; vat_no: string }; brand: { color: string; receipt_logo: boolean }; branches: SetupBranch[] }
export type SetupWizardData = { done: boolean; modes?: Option[]; countries?: Option[]; currencies?: Option[]; timezones?: string[]
  modules?: (Option & { detail: string })[]; values?: SetupValues }
export type TodayData = { yesterday: boolean; date: string; sales: string; sales_minor: number; count: number; vs_last_week: number | null; last_week: string
  payments: { label: string; value: string }[]; closes: number; over_short: number; over_short_text: string
  attention: { tone: 'danger' | 'warning'; text: string; link: string | null; open: string | null }[]
  branches: { name: string; sales: string; count: number; open: string[]; closed: string | null; deposit: string | null }[] }
export type RepPerformance = { currency: string; exponent: number; from: string; to: string; date: string
  reps: { user_id: string; name: string; sales_minor: number; target_minor: number | null; achieved_bp: number | null; receipts: number; visits: number; visit_target: number | null
    strike_bp: number | null; orders: number; collections_minor: number }[]
  missed: { route: string; sequence: number; name: string; code: string | null; phone: string | null; open: string | null }[]
  empties: { customer: string; code: string | null; container: string; held: string; deposit: number; open: string | null }[] }
export type OnlineOrderList = { total: number; page: number; per: number; status: string; statuses: Option[]; channels: Option[]
  rows: { id: string; number: string; channel: string | null; placed: string | null; customer: string | null; phone: string | null; branch: string | null; total: string
    payment: string; paid: boolean; status: string; status_label: string; tone: string; short: boolean }[] }
export type OnlineOrderDetail = { id: string; number: string; status: string; status_label: string; tone: string; channel: string | null; placed: string | null; customer: string | null
  phone: string | null; email: string | null; fulfilment: string; payment: string; paid: boolean; payment_reference: string | null; total: string; short: boolean; note: string | null
  cancel_reason: string | null; methods: Option[]; lines: { id: string; item: string; qty: string; price: string; total: string }[]
  actions: { ready: boolean; fulfil: boolean; cancel: boolean }; checks: OnlineOrderCheck[] }
/** Something a module checks before the order is accepted (Pharmacy's prescription): what to show, and what to fill in. */
export type OnlineOrderCheck = { title: string; waiting: boolean; can: boolean; note: string | null; files: { url: string; name: string; image: boolean }[]; warnings: string[]
  facts: { label: string; value: string }[]; fields: { id: string; label: string; type: 'text' | 'date'; required: boolean; value: string }[] }
export type ChannelList = { can_create: boolean
  rows: (Archivable & { id: string; name: string; type: string; branch: string | null; status: string; tone: string; updates: string; failed: boolean; address: string | null })[] }
export type ChannelValues = { type: string; name: string; branch_id: string; warehouse_id: string; price_list_id: string; safety_stock: string; base_url: string; slug: string
  headline: string; intro: string; pickup_note: string }
export type ChannelDetail = { id: string | null; types: Option[]; type_label: string | null; status: string | null
  secrets: Record<string, { id: string; label: string; saved: boolean; hint?: string }[]>; shop_base: string; defaults: Record<string, string>
  branches: Option[]; price_lists: Option[]; warehouses: (Option & { branch_id: string })[]; address: string | null; values: ChannelValues
  actions: { activate: boolean; pause: boolean; reconcile: boolean; retry: boolean; last_error: string | null } | null; archive: (Archivable & { archived_note: string | null }) | null }
export type WhatsappList = { total: number; page: number; per: number; status: string; statuses: Option[]
  rows: { id: string; number: string; received: string | null; from: string; body: string | null; photos: number | null; status: string; status_label: string; tone: string }[] }
export type WhatsappDetail = { id: string; number: string; status: string; status_label: string; tone: string; from: string; received: string | null; customer: string | null
  order: DocLink | null; handled: string | null; decline_reason: string | null; body: string | null; media: { url: string | null; image: boolean; name: string }[]
  branches: Option[]; kinds: Option[]; priorities: Option[]; actions: { make_order: boolean; reply: boolean; decline: boolean; ticket: boolean } }
export type SensorList = { total: number; page: number; per: number; statuses: Option[]; kinds: Option[]; branches: Option[]; can_create: boolean
  rows: (Archivable & { id: string; name: string; where: string; reading: string; range: string; status: string; status_label: string; tone: string; last: string | null
    battery: number | null; via: string })[] }
export type SensorKind = { id: string; label: string; min_temp: string; max_temp: string; min_humidity: string; max_humidity: string }
export type SensorValues = { name: string; kind: string; branch_id: string; asset_id: string; min_temp: string; max_temp: string; min_humidity: string; max_humidity: string
  delay_minutes: string; silent_minutes: string; connection: string; connection_id: string; external_id: string }
export type SensorAlarm = { id: string; number: string; sensor: string | null; sensor_id: string; kind: string; worst: string | null; from: string | null; for: string; status: string
  status_label: string; tone: string; action: string | null; by: string | null; order: { number: string | null; open: string | null } | null; can_acknowledge: boolean }
export type SensorDetail = { id: string | null; number: string | null; kinds: SensorKind[]; connections: Option[]; branches: Option[]; assets: Option[]
  accounts: (Option & { provider: string })[]; values: SensorValues
  actions: { edit: boolean; check?: boolean; address?: boolean; new_address?: boolean; acknowledge?: boolean }
  status_label?: string; tone?: string; reading?: string; range?: string; last?: string | null; last_ago?: string | null; battery?: number | null; temperature?: boolean
  min?: number | null; max?: number | null; chart?: { at: string; value: number }[]; archive?: Archivable & { archived_note: string | null }; alarms?: SensorAlarm[]
  checks?: { id: string; when: string | null; by: string; seen: string | null; ok: boolean; note: string | null }[] }
export type AlarmList = { total: number; page: number; per: number; open: string; actions: Option[]; rows: SensorAlarm[] }
export type TemperatureLogData = { sensors: Option[]; sensor: string | null; month: string; this_month: string; company: string | null
  log: { name: string; number: string; branch: string | null; period: string; range: string; lowest: string; highest: string; out: string; alarm_count: number
    days: { date: string; min: string; max: string; avg: string; out: string; bad: boolean; checks: string[] }[]
    alarms: { id: string; number: string; kind: string; from: string; until: string; worst: string; done: string; by: string }[] } | null }
export type CloudValues = { provider: string; name: string; region: string; is_active: boolean; email: string; client_id: string; password: string; secret: string }
export type CloudList = { providers: Option[]; regions: Option[]
  rows: { id: string; name: string; provider: string; sensors: number; last: string | null; problem: string | null; active: boolean; values: CloudValues }[] }
export type EquipmentValues = { name: string; status: string; owner: string; category: string; branch_id: string; location: string; customer_id: string; customer_name: string | null
  make: string; model: string; serial_no: string; supplier_id: string; acquired_on: string; warranty_until: string; contract_until: string; fixed_asset_id: string; meter_unit: string; notes: string }
export type PlanValuesM = { name: string; every_days: string; every_meter: string; last_done_on: string; lead_days: string; assigned_to: string; is_active: boolean; checklist: string[] }
export type EquipmentList = { total: number; page: number; per: number; statuses: Option[]; categories: Option[]; can_create: boolean
  rows: (Archivable & { id: string; number: string; name: string; where: string; category: string; status: string; status_label: string; tone: string; warranty: string | null
    warranty_over: boolean; meter: string | null; next: string | null })[] }
export type EquipmentDetail = { currency: string; exponent: number; id: string | null; number: string | null; status_label: string | null; tone: string | null; statuses: Option[]
  categories: Option[]; branches: Option[]; suppliers: Option[]; fixed_assets: Option[]; values: EquipmentValues
  actions: { edit: boolean; breakdown?: boolean; meter?: boolean; plans?: boolean }; archive?: Archivable & { archived_note: string | null }; meter?: string | null; meter_unit?: string | null; people?: Option[]
  plans?: { id: string; name: string; every: string; last: string | null; next: string | null; late: boolean; who: string | null; active: boolean; values: PlanValuesM }[]
  orders?: { id: string; number: string; title: string; kind: string; status_label: string; tone: string; cost: number; down: string | null; done: string | null }[] }
export type WorkOrderList = { currency: string; exponent: number; total: number; page: number; per: number; open: string; kinds: Option[]; can_create: boolean; work: boolean
  rows: { id: string; number: string; title: string; asset: string | null; kind: string; priority: string; priority_tone: string; status_label: string; tone: string
    due: string | null; late: boolean; who: string | null; cost: number }[] }
export type WorkOrderValues = { asset_id: string; kind: string; priority: string; title: string; due_on: string; assigned_to: string; down: boolean; details: string }
export type WorkOrderForm = { assets: Option[]; kinds: Option[]; priorities: Option[]; people: Option[]; values: WorkOrderValues }
export type WorkOrderDetail = { currency: string; exponent: number; id: string; number: string; title: string; status: string; status_label: string; tone: string
  asset: { id: string; name: string; where: string | null; open: string } | null; kind: string; who: string | null; due: string | null; down: string; paid_by: string
  invoice: DocLink | null; details: string | null; outcome: string | null; labour: string; labour_minor: number; parts_minor: number; outside_minor: number; total: number
  checklist: { item: string; done: boolean }[]; parts: { id: string; name: string | null; qty: string; cost: number }[]; meter_unit: string | null; warehouses: Option[]
  actions: { start: boolean; labour: boolean; parts: boolean; parts_back: boolean; wait: boolean; complete: boolean; cancel: boolean; invoice: boolean } }
export type BookingValues = { branch_id: string; guest_name: string; phone: string; party_size: string; starts_at: string; duration_minutes: string; dining_table_id: string; note: string }
export type BookingList = { currency: string; exponent: number; total: number; page: number; per: number; upcoming: boolean; statuses: Option[]; can_create: boolean
  rows: { id: string; number: string; when: string | null; name: string; phone: string | null; guests: number; table: string | null; branch: string | null; status: string
    status_label: string; tone: string; deposit: number | null; deposit_status: string | null; note: string | null; can_change: boolean; can_no_show: boolean; can_cancel: boolean
    can_forfeit: boolean; left: number; values: BookingValues }[] }
export type TableBookingForm = { branches: Option[]; branch: string; tables: Option[]; starts_at: string }
export type BillList = { total: number; page: number; per: number; statuses: Option[]; kinds: Option[]
  rows: { id: string; number: string; opened: string | null; where: string; waiter: string; status: string; status_label: string; tone: string; voids: number }[] }
export type BillDetail = { id: string; number: string; where: string; waiter: string; status_label: string; opened: string | null; closed: string | null; guests: number; note: string | null
  items: { id: string; qty: string; name: string; extras: string; status: string; status_label: string; void: string | null; paid: boolean }[] }
export type TableValues = { branch_id: string; code: string; area: string; seats: string; pos_x: string; pos_y: string }
export type TableList = { branches: Option[]; can_create: boolean; next: Record<string, string>
  rows: (Archivable & { id: string; branch: string | null; code: string; name: string; area: string | null; seats: number; position: string; can_edit: boolean; values: TableValues })[] }
export type StationValues = { branch_id: string; name: string; auto_print: boolean }
export type StationList = { branches: Option[]; can_create: boolean
  rows: (Archivable & { id: string; branch: string | null; code: string; name: string; auto_print: boolean; can_edit: boolean; values: StationValues })[] }
export type ModifierOptionValue = { id?: string; name: string; product_id: string; product: string | null }
export type ModifierValues = { name: string; industry_id: string; min_choices: string; max_choices: string; is_active: boolean; options: ModifierOptionValue[] }
export type ModifierList = { can_create: boolean; industries: Option[] | null; default_industry: string
  rows: (Archivable & { id: string; name: string; rule: string; choices: string; active: boolean; values: ModifierValues })[] }
export type TipsVoids = { currency: string; exponent: number; from: string; to: string; tips: { id: string; name: string; bills: number; tips: number }[]
  voids: { id: string; bill: string; added: string | null; item: string; fired: boolean; reason: string | null; by: string | null; added_by: string | null }[] }
export type AnswerTable = { title: string; columns: string[]; rows: (string | number | null)[][]; note?: string | null }
export type AskAnswer = { content: string; tables: AnswerTable[]; notice: string | null; suggestions?: string[] }
export type AskData = { status: string | null; name?: string; quick: Option[] }
export type EntryCheckList = { total: number; page: number; per: number; status: string; statuses: Option[]; areas: Option[]; checks: Option[]; severities: Option[]
  summary: { id: string; label: string; open: number; high: number }[]; can_run: boolean; can_choose_people: boolean; ai: string | null; name: string
  rows: { id: string; severity: string; tone: string; area: string; check: string; title: string; detail: string | null; when: string; who: string | null; amount: string | null
    status: string; status_label: string; open: boolean; reviewed: string | null; mine: boolean }[] }
export type AlertList = { total: number; page: number; per: number; status: string; statuses: Option[]; kinds: Option[]; severities: Option[]; can_refresh: boolean
  rows: { id: string; severity: string; tone: string; kind: string; title: string; detail: string | null; seen: string | null; status: string; status_label: string
    handled: string | null; open: boolean }[] }
export type AiUsageList = { total: number; page: number; per: number; features: Option[]; spent: string; cap: string
  rows: { id: string; when: string | null; who: string; feature: string; model: string; question: string; cost: string; status: string }[] }
export type AiRequestDetail = { id: string; when: string | null; who: string; feature: string; model: string; tokens: string; cost: string; status: string; error: string | null
  took: string; prompt: string; response: string | null; tools: string[] }
export type TicketList = { total: number; page: number; per: number; open: string; kinds: Option[]; priorities: Option[]; title: string; all: boolean; work: boolean
  can_create: boolean; create_label: string; channels: { web_form: string | null; email: string | null } | null
  rows: { id: string; number: string; subject: string; from: string; kind: string; priority: string; priority_tone: string; status_label: string; tone: string
    due: string | null; due_what: string | null; late: boolean; with: string | null; opened: string | null }[] }
export type TicketValues = { kind: string; priority: string; source: string; subject: string; description: string; customer_id: string; customer_name: string | null
  contact_name: string; contact_phone: string; contact_email: string; receipt_no: string; asset_id: string; branch_id: string; assigned_to: string }
export type TicketForm = { staff_only: boolean; kinds: Option[]; priorities: Option[]; sources: Option[]; branches: Option[]; assets: Option[]; people: Option[]; values: TicketValues }
export type TicketClock = { done: boolean; at: string | null; late?: boolean; waiting?: boolean }
export type TicketDetail = { id: string; number: string; subject: string; status: string; status_label: string; tone: string; priority: string; priority_label: string; kind: string
  source: string; description: string | null; who: string | null; contact: string; with: string | null; assigned_to: string | null; answer: TicketClock; fix: TicketClock
  receipt: string | null; warranty: string | null; asset: string | null; asset_id: string | null; resolution: string | null; rating: number | null
  messages: { id: string; direction: 'in' | 'out' | 'note'; who: string | null; channel: string | null; at: string | null; delivery: string | null; body: string }[]
  channels: Option[]; priorities: Option[]; people: Option[]; assets: Option[]; me: string
  actions: { reply: boolean; note: boolean; assign: boolean; work_order: boolean; resolve: boolean; reopen: boolean; tell: boolean } }
export type ServiceLevelData = { rows: { id: string; priority: string; respond: string; resolve: string; values: { respond: string; resolve: string } }[] }
export type ProjectList = { currency: string; exponent: number; total: number; page: number; per: number; status: string; statuses: Option[]; billings: Option[]; can_create: boolean
  rows: { id: string; number: string; name: string; customer: string | null; billing: string; status: string; status_label: string; tone: string; cost: number; budget: number | null
    due: string | null; late: boolean; manager: string | null }[] }
export type ProjectValues = { name: string; status: string; billing: string; customer_id: string; customer_name: string | null; branch_id: string; manager_id: string; starts_on: string
  ends_on: string; budget_cost: string; contract: string; hourly_rate: string; markup: string; service_product_id: string; service_name: string | null; description: string }
export type ProjectFigures = { cost: number; by_kind: Record<string, number>; hours: number; invoiced: number; unbilled: number; budget: number | null; profit: number; margin: number | null
  progress: number | null }
export type TaskValues = { name: string; assigned_to: string; status: string; due_on: string; estimate_hours: string; billable: boolean; sort: string }
export type MilestoneValues = { name: string; amount: string; due_on: string; status: string; sort: string }
export type DocLink = { number: string | null; open: string }
export type ProjectDetail = { currency: string; exponent: number; id: string | null; number: string | null; open: boolean; status: string | null; status_label: string | null; tone: string | null
  billings: Option[]; statuses: Option[]; branches: Option[]; managers: Option[]; values: ProjectValues
  actions: { edit: boolean; issue?: boolean; return?: boolean; invoice_time?: boolean; finish?: boolean; cancel?: boolean; reopen?: boolean; tasks?: boolean; milestones?: boolean; invoice_milestone?: boolean }
  billed?: boolean; figures?: ProjectFigures; contract_minor?: number | null; warehouses?: Option[]; workers?: Option[]; task_statuses?: Option[]; cost_kinds?: Option[]
  tasks?: { id: string; name: string; who: string | null; status: string; status_label: string; tone: string; due: string | null; late: boolean; hours: string; values: TaskValues }[]
  milestones?: { id: string; name: string; amount: number; due: string | null; status: string; status_label: string; tone: string; invoice: DocLink | null; can_edit: boolean; can_invoice: boolean
    values: MilestoneValues }[]
  costs?: { id: string; date: string | null; kind: string; kind_label: string; description: string | null; qty: string; cost: number; bill: number | null; invoice: DocLink | null; unbilled: boolean }[] }
export type TimeValues = { project_id: string; task_id: string; work_date: string; hours: string; note: string }
export type MyTimeData = { week: string; from: string; to: string; today: string; total: string; previous: string; next: string | null; can_submit: boolean; projects: Option[]
  running: { project: string | null; task: string | null; note: string | null; since: string; for: string } | null
  rows: { id: string; day: string | null; project: string | null; task: string | null; note: string | null; hours: string; status: string; status_label: string; tone: string
    reason: string | null; can_change: boolean; values: TimeValues }[] }
export type TimeApprovalData = { people: { id: string; name: string; total: string
  rows: { id: string; day: string | null; project: string | null; task: string | null; note: string | null; hours: string; billable: boolean }[] }[] }
export type ProjectRateData = { currency: string; exponent: number; rows: { id: string; name: string; cost: number | null; bill: number | null; values: { cost: string; bill: string } }[] }
export type ApptRow = { id: string; number: string; starts_at: string | null; starts_iso: string | null; ends: string | null; time: string | null; customer: string | null
  phone: string | null; service: string | null; with: string | null; employee_id: string; branch_id: string; note: string | null; status: string; status_label: string; tone: string
  can_arrive: boolean; can_no_show: boolean; can_change: boolean; can_cancel: boolean }
export type ApptList = { total: number; page: number; per: number; upcoming: boolean; statuses: Option[]; staff: Option[]; can_book: boolean; rows: ApptRow[] }
export type BookingForm = { branches: Option[]; branch: string; services: Option[]; staff: Option[] }
export type CalendarData = { branch: string; date: string; branches: Option[]; staff: { id: string; name: string; job: string | null }[]; slots: string[]
  cells: Record<string, Record<string, ApptRow[]>>; book_at?: string }
export type PassList = { total: number; page: number; per: number; status: string; statuses: Option[]
  rows: { id: string; number: string; customer: string | null; phone: string | null; name: string; left: string; expires: string | null; status: string; tone: string
    void_reason: string | null; can_void: boolean }[] }
export type MembershipList = { currency: string; exponent: number; total: number; page: number; per: number; status: string; statuses: Option[]; can_create: boolean; plans: Option[]
  branches: Option[]; today: string
  rows: { id: string; number: string; customer: string | null; phone: string | null; plan: string | null; price: number; since: string | null; next: string | null; ends: string | null
    status: string; status_label: string; tone: string; can_bill: boolean; can_pause: boolean; can_resume: boolean; can_cancel: boolean }[] }
export type PlanItem = { product_ids: string[]; sessions: string; label: string }
export type PlanValues = { name: string; price: string; interval_months: string; product_id: string; description: string; is_active: boolean; items: PlanItem[] }
export type PlanList = { currency: string; exponent: number; can_create: boolean; intervals: Option[]; products: Option[]; services: Option[]
  rows: (Archivable & { id: string; code: string; name: string; price: number; interval: string; includes: string; active: boolean; values: PlanValues })[] }
export type CommissionData = { currency: string; exponent: number; from: string; to: string; employee: string
  rows: { id: string; name: string; number: string; lines: number; value: number; amount: number }[]
  lines: { id: string; when: string | null; receipt: string | null; open: string | null; item: string; value: number; rate: string; amount: number }[] }
export type KeyList = { total: number; page: number; per: number; statuses: Option[]; products: Option[]; branches: Option[]
  rows: { id: string; product: string; branch: string; hint: string; status: string; status_label: string; tone: string; sold_at: string | null; receipt: string | null; can_void: boolean }[] }
export type AgreementForm = { id: string | null; number: string | null; values: AgreementValues; currency: string; suppliers: Option[]; kinds: Option[]; accounts: Option[] }
export type ExpiryList = { total: number; page: number; per: number; currency: string; exponent: number; value: number; rows: ExpiryRow[] }
export type ExpiryOptions = { statuses: Option[]; warehouses: Option[]; suppliers: Option[]; settlements: Option[]; reasons: Option[]; methods: Option[]
  evidence: 'reason' | 'method_witness' | 'method_witness_certificate'; today: string; month_start: string; can_mark_down: boolean }
export type NhisClaimRow = { id: string; number: string; branch: string | null; period_to: string | null; claimed: number; paid: number | null; rejected: number | null; status: string; status_label: string }
export type NhisClaimList = { total: number; page: number; per: number; dir: 'asc' | 'desc'; currency: string; exponent: number; statuses: Option[]; branches: Option[]
  default_branch: string | null; default_up_to: string; today: string; rows: NhisClaimRow[] }
export type NhisClaimLine = { id: string; at: string | null; receipt: string | null; sale_id: string | null; patient: string | null; nhis_no: string | null; amount: number }
export type NhisClaimDetail = { id: string; number: string; status: string; status_label: string; branch: string | null; period_from: string | null; period_to: string | null
  claimed: number; paid: number | null; rejected: number | null; reference: string | null; prepared_by: string | null; submitted_by: string | null; submitted_at: string | null
  settled_by: string | null; paid_on: string | null; paid_method: string | null; note: string | null; methods: Option[]; today: string; download: string | null
  currency: string; exponent: number; lines: { total: number; page: number; per: number; rows: NhisClaimLine[] } }
export type SignoffRow = { id: string; at: string; receipt: string; branch: string | null; sold_by: string | null; medicines: string; controlled: boolean
  signed_by: string | null; signed_at: string | null; note: string | null }
export type SignoffList = { total: number; page: number; per: number; from: string; to: string; branches: Option[]; can_sign: boolean; capped: boolean; rows: SignoffRow[] }
export type PrescriptionRow = { id: string; number: string; dispensed_at: string | null; patient: string | null; prescriber: string; pharmacist: string | null; warnings: number; offline: boolean }
export type PrescriptionList = { total: number; page: number; per: number; dir: 'asc' | 'desc'; rows: PrescriptionRow[] }
export type PrescriptionDetail = { id: string; number: string; dispensed_at: string | null; patient: string | null; receipt: string | null; sale_id: string | null
  prescriber: string; prescriber_reg_no: string | null; facility: string | null; reference: string | null; issued_on: string | null; pharmacist: string | null; offline: boolean
  medicines: string[]; warnings: { severity: string; message: string }[] }
export type RefillReminderRow = { id: string; status: string; status_label: string; customer: string | null; phone: string | null; medicine: string; sold: string
  runs_out_on: string | null; remind_on: string | null; branch: string | null; sent_at: string | null; channel: string | null; cancelled_by: string | null; can_act: boolean }
export type RefillReminderList = { total: number; page: number; per: number; dir: 'asc' | 'desc'; statuses: Option[]; rows: RefillReminderRow[] }
export type DrugInteractionRow = { id: string; ingredient_a: string; ingredient_b: string; severity: string; severity_label: string; note: string }
export type DrugInteractionList = { total: number; page: number; per: number; can_manage: boolean; severities: Option[]; starter: number; unchecked: number; rows: DrugInteractionRow[] }
export type DrugInteractionValues = { ingredient_a: string; ingredient_b: string; severity: string; note: string }
export type RegisterRow = { at: string; entry: string; ref: string | null; batch: string | null; patient: string | null; prescriber: string | null; by: string | null; qty: string; balance: string }
export type ControlledRegister = { warehouses: Option[]; warehouse: string; from: string; to: string; bad_period: boolean; can_claims: boolean; print: string | null; claims: string
  products: { id: string; name: string; opening: string; closing: string; rows: RegisterRow[] }[] }
export type PriceListRow = { id: string; sku: string; product: string; category: string | null; brand: string | null; unit: string; net: number | null; tax: number | null
  gross: number | null; on_hand: string | null; cost: number | null; margin: string | null }
export type PriceListPage = { total: number; page: number; per: number; currency: string; exponent: number; list: string | null; list_id: string | null; ticked: number | null
  may_cost: boolean; rows: PriceListRow[] }
export type PriceListOptions = { lists: Option[]; default_list: string | null; categories: Option[]; brands: Option[]; suppliers: Option[]; may_cost: boolean }
export type SharedProductRow = { id: string; sku: string; name: string; category: string | null; used: string; suggested: string | null }
export type SharedProductList = { total: number; page: number; per: number; all: number; industries: Option[]; rows: SharedProductRow[] }
export type RbDataset = { id: string; label: string; dated: boolean; dims: Option[]; measures: Option[] }
export type RbOptions = { datasets: RbDataset[]; periods: Option[]; branches: Option[]; schedules: Option[]; people: Option[]; max_rows: number }
export type RbChoices = { dataset: string; dimensions: string[]; measures: string[]; period: string; from: string | null; to: string | null; branch_id: string | null
  filter_dim: string | null; filter_value: string | null; sort: string | null; direction: 'asc' | 'desc' }
export type RbResult = { title: string; period: string; truncated: boolean; table: FrTable; hint: string | null }
export type RbRecipient = { type: 'email' | 'whatsapp' | 'user'; to: string }
export type SavedReportRow = { id: string; name: string; dataset: string; by: string | null; mine: boolean; shared: boolean; schedule: string; schedule_label: string
  next: string | null; last: string | null; schedule_day: number | null; schedule_time: string | null; format: string; recipients: RbRecipient[]; open: string }
export type InsightsView = { tab: string; tabs: Option[]; title: string; warehouse: string; warehouses: Option[]; by_warehouse: boolean; tables: FrTable[] }
export type FrReport = { report: string; title: string; account: string | null; from: string; to: string; branch: string | null; industry: string | null; books: string | null
  tables: FrTable[]; notes: string[]; empty?: string; prompt?: string; warning?: string | null; cards?: { label: string; value: string; tone?: 'good' | 'bad' }[]
  share: { month: string; text: string; can: boolean } | null }
export type FrOptions = { reports: Option[]; accounts: Option[]; branches: Option[]; books: Option[]; industries: Option[] }
export type WhtMonth = { currency: string; exponent: number; month: string; months: Option[]; due: string; total: number; enabled: boolean; rows: WhtRow[] }
export type CustomerAction = 'pay' | 'credit' | 'opening' | 'patient' | 'follow_up' | 'archive' | 'restore'
export type Held = { qty: number; unit: string } | null
export type CountRow = {
  id: string; number: string; warehouse: string | null; bin: string | null; status: string; status_label: string; blind: boolean
  started_at: string | null; started_by: string | null; lines: number; difference: number | null
}
export type CountList = { currency: string; exponent: number; total: number; counting: number; waiting: number; page: number; per: number; sort: string; dir: 'asc' | 'desc'; rows: CountRow[] }
export type CountOptions = {
  statuses: Option[]; warehouses: Option[]; per: number[]; can_start: boolean; start_warehouses: Option[]; bins: Record<string, Option[]>
}
export type CountLine = {
  id: string; sku: string | null; product: string | null; unit: string | null; bin: string | null; counted: string | null; by: string | null; expected: string | null
  difference: string | null; reason: string | null; reason_label: string | null; note: string | null; reason_by: string | null; needs_reason: boolean
}
export type CountDetail = {
  currency: string; exponent: number; id: string; number: string; status: string; status_label: string; blind: boolean
  facts: Record<string, string>; note: string | null; shows_expected: boolean; counted: number; bins: Option[]
  lines: CountLine[]
  /** Why short or over (2026-12-03): the list, lines still needing one, and whether they are needed before submitting (not blind). */
  reasons: Option[]; unexplained: number; reasons_at_submit: boolean
  actions: { count: boolean; submit: boolean; post: boolean; cancel: boolean; explain: boolean; import: string | null }
  posted_lines?: number | null
}
export type UnitStock = { qty: number; unit: string; factor: number; cost: number | null; batch: number | null }
export type AdjRow = {
  id: string; number: string; created_at: string | null; warehouse: string | null; reason: string; disposal: boolean; reference: string | null
  lines: number; value: number | null; status: string; status_label: string; by: string | null
}
export type AdjList = { currency: string; exponent: number; total: number; waiting: number; drafts: number; page: number; per: number; sort: string; dir: 'asc' | 'desc'; rows: AdjRow[] }
export type AdjOptions = {
  statuses: Option[]; kinds: Option[]; reasons: Option[]; warehouses: Option[]; per: number[]; can_create: boolean; links: { import?: string; invoice?: string }
}
export type AdjDetail = {
  currency: string; exponent: number; id: string; number: string; status: string; status_label: string; kind: string
  facts: Record<string, string>; note: string | null
  disposal: { method: string | null; disposed_on: string | null; witness: string | null; certificate: string | null } | null
  lines: { headings: string[]; rows: string[][]; numeric: number[] }; value: number; value_note: string; over_limit: string | null
  photos: { line: number; url: string }[]
  actions: { edit: boolean; submit: boolean; post: string | null; reopen: boolean; cancel: boolean; import: string | null; disposal_record: string | null }
}
export type AdjLine = {
  product_uom_id: string; label: string | null; mode: string; qty: string; unit_cost: string; batch_no: string; expires_on: string; reason_code: string; note: string
  serials: string[]; photo_path: string; photo_url: string | null; batches: boolean; serialised: boolean
}
export type AdjForm = {
  id: string | null; number: string | null; currency: string; exponent: number
  values: { warehouse_id: string; reason_code: string; reference: string; note: string; lines: AdjLine[] }
  choices: { warehouses: Option[]; reasons: Option[]; modes: Option[] }; photos: boolean; photos_required: boolean; approval_limit: number
}
/** Which products an action is for: the ticked ones, or every product the list's search and filters pick. */
export type Pick = { ids: string[] } | { match: Record<string, string | string[]> }
export type BulkResult = { done: number; untouched?: number; skipped: string[] }
export type Period = 'today' | 'week' | 'month' | 'quarter' | 'year'
export type Kpi = { key: string; label: string; format: 'money' | 'count'; current: number; previous: number | null; change: number | null; spark: number[]; url: string }
export type HomeData = {
  currency: string; exponent: number
  period: { key: Period; label: string; previous: string; options: Record<Period, string> }
  reminders: { label: string; count: number; url: string; urgent: boolean }[]
  kpis: Kpi[]
  top_items: { id: string; open: string | null; name: string; qty: number; total: number }[]
  trend: { months: string[]; keys: string[]; series: { key: string; label: string; values: number[] }[] }
  layout: import('./home/layout').HomeLayout | null
}

export class ApiError extends Error {
  status: number
  code: string
  /** Where to go to fix it, when the server says (e.g. "Confirm it's you"). */
  url: string | null

  constructor(message: string, status: number, code = 'error', url: string | null = null) {
    super(message)
    this.status = status
    this.code = code
    this.url = url
  }
}

export function xsrf(): string {
  const m = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/)
  return m ? decodeURIComponent(m[1]) : ''
}

/** Sent when the page, or a part of it, is refused (403 on reading): the no-access notice listens (NoAccessBar). */
export const NO_ACCESS = 'zx-no-access'

/** Every request: a change the server accepted (or refused) tells the save bar's unsaved-work guard (unsaved.ts). */
async function send(path: string, init: RequestInit = {}): Promise<Response> {
  // How long ago the person last clicked or typed: the server signs IT and support out after a while without use (idle.ts).
  const age = inputAge()
  if (age !== null) {
    const headers = new Headers(init.headers)
    headers.set('X-Zx-Input-Age', String(age))
    init = { ...init, headers }
  }
  const res = await fetch(path, init)
  requestDone(init.method ?? 'GET', res.ok)
  return res
}

async function call<T>(path: string, init: RequestInit = {}): Promise<T> {
  // Not reached, or no answer: said in plain words, as the classic back office (connection.ts).
  const res = await reach((signal) => send(path, {
    ...init,
    signal,
    credentials: 'same-origin',
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrf(), ...(init.headers ?? {}) },
  }), init.signal).catch((e: unknown) => { throw e instanceof ConnectionError ? new ApiError(e.message, 0, e.code) : e })
  if (res.status === 401 || res.status === 419) {
    location.assign(`/office-signin?to=${encodeURIComponent(location.pathname + location.search)}`) // signs in, then back here
    throw new ApiError('Signed out', res.status, 'signed_out')
  }
  const body = await res.json().catch(() => ({}))
  if (res.status === 403 && body.error === 'mfa_setup' && typeof body.url === 'string') {
    // This account needs two-factor sign-in: set it up first (the sign-in pages stay the current ones). Only the path
    // is used, and only one of the back office's own, so it never leads to another site.
    const to = new URL(body.url, location.origin)
    if (to.pathname === '/office/two-factor-setup' && location.pathname !== to.pathname) location.assign(to.pathname)
    throw new ApiError(body.detail, 403, 'mfa_setup')
  }
  if (res.status === 403 && (init.method ?? 'GET').toUpperCase() === 'GET') {
    window.dispatchEvent(new CustomEvent(NO_ACCESS, { detail: body.detail ?? body.message ?? '' })) // the page offers Ask for access
  }
  if (res.status === 429) throw new ApiError('Too many changes in a minute. Wait a moment, then try again.', 429, 'too_many')
  if (!res.ok) throw new ApiError(failureText(res.status, body), res.status, body.error ?? 'error', typeof body.url === 'string' ? body.url : null)
  return body as T
}

export const api = {
  me: () => call<Me>('/office-api/me'),
  displayPictures: (branch: string | null) => call<DisplayPictures>(`/office-api/customer-screen${branch ? `?branch=${branch}` : ''}`),
  changeDisplayPicture: (id: string, body: { caption?: string; is_active?: boolean; move?: 'up' | 'down' }) =>
    call<DisplayAnswer>(`/office-api/customer-screen/${id}`, { method: 'POST', body: JSON.stringify(body) }),
  removeDisplayPicture: (id: string) => call<DisplayAnswer>(`/office-api/customer-screen/${id}/remove`, { method: 'POST', body: '{}' }),
  /** Upload a slide or the QR code (a form, for the file). */
  uploadDisplayPicture: async (kind: 'slide' | 'momo_qr', file: File, branch: string | null, caption: string) => {
    const body = new FormData()
    body.append('file', file)
    body.append('kind', kind)
    if (branch) body.append('branch', branch)
    if (caption) body.append('caption', caption)
    const res = await send('/office-api/customer-screen/upload', { method: 'POST', body, credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrf() } })
    const j = await res.json().catch(() => ({}))
    if (!res.ok) throw new ApiError(j.detail ?? j.message ?? `Error ${res.status}`, res.status, j.error ?? 'error')
    return j as DisplayAnswer
  },
  mergeSimilar: (kind: MergeKind, q: Record<string, string | null | undefined>, signal?: AbortSignal) =>
    call<{ matches: MergeMatch[] }>(`/office-api/merge/${kind}/similar?${new URLSearchParams(Object.entries(q).filter(([, v]) => v) as [string, string][])}`, { signal }),
  mergeGroups: (kind: MergeKind) => call<{ groups: MergeGroup[] }>(`/office-api/merge/${kind}/groups`),
  mergePreview: (kind: MergeKind, copy: string, keep: string) => call<{ moves: string[]; blockers: string[] }>(`/office-api/merge/${kind}/preview?copy=${copy}&keep=${keep}`),
  mergeCandidates: (kind: MergeKind, except: string) => (q: string, signal?: AbortSignal) =>
    call<{ options: { value: string; label: string; detail: string | null }[] }>(`/office-api/merge/${kind}/candidates?except=${except}&q=${encodeURIComponent(q)}`, { signal })
      .then((r) => ({ results: r.options.map((o) => ({ id: o.value, label: o.label, detail: o.detail ?? undefined })) })),
  merge: (kind: MergeKind, copy: string, keep: string, reason: string) =>
    call<{ keep: { id: string; name: string }; message: string }>(`/office-api/merge/${kind}`, { method: 'POST', body: JSON.stringify({ copy, keep, reason }) }),
  tillFavourites: (branch: string) => call<TillFavourites>(`/office-api/till-favourites${branch ? `?branch=${encodeURIComponent(branch)}` : ''}`),
  tillFavouriteProducts: (branch: string) => (q: string, signal?: AbortSignal) => call<{ results: { id: string; label: string; detail?: string }[] }>(`/office-api/till-favourites/products?branch=${encodeURIComponent(branch)}&q=${encodeURIComponent(q)}`, { signal }),
  saveTillFavourites: (branch: string, products: string[]) => call<{ message: string; favourites: TillFavourite[] }>(`/office-api/till-favourites/${branch}`, { method: 'POST', body: JSON.stringify({ products }) }),
  /** Around every page (classic removal part 4): the notices across the top, Powered by, whether support may be let in. */
  frame: () => call<Frame>('/office-api/frame'),
  /** Report a problem: a form, for the picture of the screen. */
  reportProblem: async (form: FormData) => {
    const res = await reach((signal) => send('/office-api/problems', { method: 'POST', body: form, signal, credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrf() } }))
      .catch((e: unknown) => { throw e instanceof ConnectionError ? new ApiError(e.message, 0, e.code) : e })
    const j = await res.json().catch(() => ({}))
    if (!res.ok) throw new ApiError(failureText(res.status, j), res.status, j.error ?? 'error')
    return j as { number: string; sent: boolean; message: string }
  },
  requestAccess: (path: string, note: string) => call<{ told: number }>('/access-request', { method: 'POST', body: JSON.stringify({ path, note }) }),
  chooseScope: (industry: string, branch: string) => call<{ scope: Scope | null }>('/office-api/scope', { method: 'POST', body: JSON.stringify({ industry, branch }) }),
  notifications: () => call<{ unread: number; items: NotificationItem[] }>('/office-api/notifications'),
  notificationCount: () => call<{ unread: number }>('/office-api/notifications/count'),
  notificationRead: (id: string) => call<{ unread: number }>(`/office-api/notifications/${id}/read`, { method: 'POST', body: '{}' }),
  notificationsReadAll: () => call<{ unread: number }>('/office-api/notifications/read-all', { method: 'POST', body: '{}' }),
  notificationsClear: () => call<{ unread: number }>('/office-api/notifications/clear', { method: 'POST', body: '{}' }),
  menu: () => call<Menu>('/office-api/menu'),
  search: (q: string, signal?: AbortSignal) => call<{ results: SearchResult[] }>(`/office-api/search?q=${encodeURIComponent(q)}`, { signal }),
  home: (period: Period, top: Period) => call<HomeData>(`/office-api/home?period=${period}&top=${top}`),
  saveHome: (layout: import('./home/layout').HomeLayout | null) =>
    call<{ layout: import('./home/layout').HomeLayout | null }>('/office-api/home-layout', { method: 'POST', body: JSON.stringify({ layout }) }),
  sales: (query: string, signal?: AbortSignal) => call<SalesList>(`/office-api/sales?${query}`, { signal }),
  salesOptions: () => call<SalesOptions>('/office-api/sales/options'),
  sale: (id: string) => call<SaleDetail>(`/office-api/sales/${id}`),
  saveSaleCustomer: (id: string, name: string, phone: string) =>
    call<{ customer: { id: string; name: string } }>(`/office-api/sales/${id}/save-customer`, { method: 'POST', body: JSON.stringify({ name, phone }) }),
  shifts: (query: string, signal?: AbortSignal) => call<ShiftsList>(`/office-api/shifts?${query}`, { signal }),
  shiftsOptions: () => call<ShiftsOptions>('/office-api/shifts/options'),
  shift: (id: string) => call<ShiftDetail>(`/office-api/shifts/${id}`),
  shiftReportUrl: (id: string) => `/office-api/shifts/${id}/report`,
  closeShift: (id: string, counted: string, reason: string) => call<ShiftDetail>(`/office-api/shifts/${id}/close`, { method: 'POST', body: JSON.stringify({ counted, reason }) }),
  correctShift: (id: string, counted: string, reason: string) => call<ShiftDetail>(`/office-api/shifts/${id}/correct`, { method: 'POST', body: JSON.stringify({ counted, reason }) }),
  /** The manager's blind vault count: "recount" = differs from the teller's the first time, count again; "checked" = booked. */
  countVault: (id: string, body: { denoms?: Record<string, number>; amount?: string }) =>
    call<{ status: 'recount' | 'checked'; shift: ShiftDetail }>(`/office-api/shifts/${id}/count-vault`, { method: 'POST', body: JSON.stringify(body) }),
  drawer: (query: string, signal?: AbortSignal) => call<DrawerList>(`/office-api/drawer?${query}`, { signal }),
  products: (query: string, signal?: AbortSignal) => call<ProductsList>(`/office-api/products?${query}`, { signal }),
  productsOptions: () => call<ProductsOptions>('/office-api/products/options'),
  product: (id: string) => call<ProductDetail>(`/office-api/products/${id}`),
  /** Labels for the products, ready to print: the address opens them in a new tab. */
  productLabels: (pick: Pick, form: { kind: string; layout: string; price_list_id: string | null; copies: number; skip: number; give: boolean }) =>
    call<{ url: string; count: number; given: number }>('/office-api/products/labels', { method: 'POST', body: JSON.stringify({ ...pick, ...form }) }),
  /** move (field, to) · schedule · batches · industry · unit (mode, uom_id, per, reason) */
  productsBulk: (pick: Pick, action: string, form: Record<string, string | null> = {}) =>
    call<BulkResult>('/office-api/products/bulk', { method: 'POST', body: JSON.stringify({ ...pick, action, ...form }) }),
  /** Export prices / Work out cost from selling price: their own pages, given the products; returns where to go. */
  productsHandOff: (pick: Pick, to: 'prices' | 'cost_run') =>
    call<{ url: string }>('/office-api/products/hand-off', { method: 'POST', body: JSON.stringify({ ...pick, to }) }),
  /** The product form: a new product (no id) or an existing one. */
  productForm: (id?: string) => call<ProductFormData>(id ? `/office-api/products/${id}/form` : '/office-api/products/form'),
  saveProduct: (id: string | null, values: ProductValues) =>
    call<{ id: string }>(id ? `/office-api/products/${id}` : '/office-api/products', { method: 'POST', body: JSON.stringify({ values }) }),
  /** Add a missing category, brand or unit from the form; one already there under that name (or code) comes back instead. */
  quickAdd: (kind: 'category' | 'brand' | 'uom', form: { name: string; code?: string; decimals?: number }) =>
    call<{ id: string; label: string; existed: boolean }>('/office-api/products/quick-add', { method: 'POST', body: JSON.stringify({ kind, ...form }) }),
  ingredients: (q: string, signal?: AbortSignal) => call<{ results: Option[] }>(`/office-api/products/ingredients?q=${encodeURIComponent(q)}`, { signal }),
  describeProduct: (id: string, tone: string) => call<{ description: string }>(`/office-api/products/${id}/describe`, { method: 'POST', body: JSON.stringify({ tone }) }),
  productArchive: (id: string, action: 'archive' | 'restore', reason = '') =>
    call<ProductDetail>(`/office-api/products/${id}/archive`, { method: 'POST', body: JSON.stringify({ action, reason }) }),
  stock: (query: string, signal?: AbortSignal) => call<StockList>(`/office-api/stock?${query}`, { signal }),
  stockOptions: () => call<StockOptions>('/office-api/stock/options'),
  stockFind: (q: string, signal?: AbortSignal) => call<{ results: StockFind[] }>(`/office-api/stock/find?q=${encodeURIComponent(q)}`, { signal }),
  // Items for the lists' "with this item" filters (2026-12-03); archived ones too, since old documents carry them.
  findProducts: (q: string, signal?: AbortSignal) => call<{ results: { id: string; label: string; detail?: string }[] }>(`/office-api/find/products?q=${encodeURIComponent(q)}`, { signal }),
  /** The stock sheet opens as a download (PDF or CSV). */
  stockSheetUrl: (p: { warehouse: string; category: string; show_qty: boolean; format: 'pdf' | 'csv'; zero: boolean }) =>
    `/office-api/stock/sheet?${new URLSearchParams({ warehouse: p.warehouse, category: p.category, show_qty: p.show_qty ? '1' : '0', format: p.format, zero: p.zero ? '1' : '0' })}`,
  adjustStock: (body: Record<string, string | null>) => call<{ id: string; qty: string }>('/office-api/stock/adjust', { method: 'POST', body: JSON.stringify(body) }),
  movements: (query: string, signal?: AbortSignal) => call<MovementsList>(`/office-api/stock/movements?${query}`, { signal }),
  movementsOptions: () => call<MovementsOptions>('/office-api/stock/movements/options'),
  stockUnits: (q: string, signal?: AbortSignal) => call<{ results: UnitOption[] }>(`/office-api/stock/units?q=${encodeURIComponent(q)}`, { signal }),
  unitStock: (unit: string, warehouse: string, batch: string, signal?: AbortSignal) =>
    call<{ stock: UnitStock | null }>(`/office-api/stock/unit-stock?${new URLSearchParams({ unit, warehouse, batch })}`, { signal }),
  /** A photo for a stock line: kept privately; the returned path is saved with the line. */
  stockPhoto: async (file: File) => {
    const body = new FormData()
    body.append('photo', file)
    const res = await send('/office-api/stock/photos', { method: 'POST', body, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrf() } })
    const json = await res.json().catch(() => ({}))
    if (!res.ok) throw new ApiError(json.message ?? json.detail ?? 'The photo could not be added.', res.status)
    return json as { path: string }
  },
  adjustments: (query: string, signal?: AbortSignal) => call<AdjList>(`/office-api/adjustments?${query}`, { signal }),
  adjustmentsOptions: () => call<AdjOptions>('/office-api/adjustments/options'),
  adjustment: (id: string) => call<AdjDetail>(`/office-api/adjustments/${id}`),
  adjustmentForm: (id?: string) => call<AdjForm>(id ? `/office-api/adjustments/${id}/form` : '/office-api/adjustments/form'),
  saveAdjustment: (id: string | null, values: AdjForm['values']) =>
    call<{ id: string }>(id ? `/office-api/adjustments/${id}` : '/office-api/adjustments', { method: 'POST', body: JSON.stringify({ values }) }),
  /** submit · post · reopen · cancel (the last two with a reason). */
  adjustmentAction: (id: string, action: string, reason?: string) =>
    call<AdjDetail>(`/office-api/adjustments/${id}/action`, { method: 'POST', body: JSON.stringify({ action, reason: reason ?? null }) }),
  adjustmentVoucherUrl: (id: string, format: 'pdf' | 'csv') => `/office-api/adjustments/${id}/voucher?format=${format}`,
  transfers: (query: string, signal?: AbortSignal) => call<TransferList>(`/office-api/transfers?${query}`, { signal }),
  transfersOptions: () => call<TransferOptions>('/office-api/transfers/options'),
  transfer: (id: string) => call<TransferDetail>(`/office-api/transfers/${id}`),
  transferForm: (id?: string) => call<TransferForm>(id ? `/office-api/transfers/${id}/form` : '/office-api/transfers/form'),
  saveTransfer: (id: string | null, values: TransferForm['values']) =>
    call<{ id: string }>(id ? `/office-api/transfers/${id}` : '/office-api/transfers', { method: 'POST', body: JSON.stringify({ values }) }),
  /** dispatch · receive (what arrived per line, the bin, a note) · cancel (with a reason). */
  transferAction: (id: string, action: string, extra: { reason?: string; received?: Record<string, string>; to_bin_id?: string | null; note?: string | null } = {}) =>
    call<TransferDetail>(`/office-api/transfers/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...extra }) }),
  requests: (query: string, signal?: AbortSignal) => call<RequestList>(`/office-api/requests?${query}`, { signal }),
  requestsOptions: () => call<RequestOptions>('/office-api/requests/options'),
  request: (id: string) => call<RequestDetail>(`/office-api/requests/${id}`),
  requestForm: () => call<RequestForm>('/office-api/requests/form'),
  saveRequest: (values: RequestForm['values']) => call<{ id: string }>('/office-api/requests', { method: 'POST', body: JSON.stringify({ values }) }),
  /** What the asking warehouse and the asked one hold of a unit. */
  requestStock: (unit: string, forWh: string, fromWh: string, signal?: AbortSignal) =>
    call<{ mine: Held; theirs: Held }>(`/office-api/requests/stock?unit=${unit}&for=${forWh}&from=${fromWh}`, { signal }),
  /** Between industries: the supplier's own products, to send for a line. */
  requestProducts: (id: string, q: string, signal?: AbortSignal) => call<Option[]>(`/office-api/requests/${id}/products?q=${encodeURIComponent(q)}`, { signal }),
  /** approve · supply (per line: what is sent, and the supplier's own product) · reject · cancel (with a reason). */
  customers: (query: string, signal?: AbortSignal) => call<CustomerList>(`/office-api/customers?${query}`, { signal }),
  customersOptions: () => call<CustomerOptions>('/office-api/customers/options'),
  customer: (id: string) => call<CustomerDetail>(`/office-api/customers/${id}`),
  customerForm: (id?: string) => call<CustomerForm>(id ? `/office-api/customers/${id}/form` : '/office-api/customers/form'),
  saveCustomer: (id: string | null, values: CustomerValues) =>
    call<{ id: string }>(id ? `/office-api/customers/${id}` : '/office-api/customers', { method: 'POST', body: JSON.stringify({ values }) }),
  customerAction: (id: string, action: CustomerAction, body: Record<string, unknown> = {}) =>
    call<CustomerDetail>(`/office-api/customers/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  suppliers: (query: string, signal?: AbortSignal) => call<SupplierList>(`/office-api/suppliers?${query}`, { signal }),
  suppliersOptions: () => call<SupplierOptions>('/office-api/suppliers/options'),
  supplier: (id: string) => call<SupplierDetail>(`/office-api/suppliers/${id}`),
  supplierForm: (id?: string) => call<SupplierForm>(id ? `/office-api/suppliers/${id}/form` : '/office-api/suppliers/form'),
  supplierUnits: (q: string, signal?: AbortSignal) => call<{ results: UnitOption[] }>(`/office-api/suppliers/units?q=${encodeURIComponent(q)}`, { signal }),
  /** Save; ApiError code "reconfirm" (with its url) = new bank details: confirm it is you first, then save again. */
  saveSupplier: (id: string | null, values: SupplierValues) =>
    call<{ id: string }>(id ? `/office-api/suppliers/${id}` : '/office-api/suppliers', { method: 'POST', body: JSON.stringify({ values }) }),
  supplierAction: (id: string, action: SupplierAction, body: Record<string, unknown> = {}) =>
    call<SupplierActionResult>(`/office-api/suppliers/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  /** Add a document (with its scan or photo): sent as a form, not JSON. */
  addSupplierDocument: async (id: string, body: FormData) => {
    const res = await send(`/office-api/suppliers/${id}/documents`, { method: 'POST', body, credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrf() } })
    const json = await res.json().catch(() => ({}))
    if (!res.ok) throw new ApiError(json.detail ?? json.message ?? 'The document could not be added.', res.status, json.error ?? 'error')
    return json as { supplier: SupplierDetail }
  },
  supplierDocument: (id: string, doc: string, action: 'verify' | 'remove', reason?: string) =>
    call<{ supplier: SupplierDetail }>(`/office-api/suppliers/${id}/documents/${doc}`, { method: 'POST', body: JSON.stringify({ action, reason }) }),
  supplierDocumentUrl: (id: string, doc: string) => `/office-api/suppliers/${id}/documents/${doc}/file`,
  purchaseOrders: (query: string, signal?: AbortSignal) => call<PoList>(`/office-api/purchase-orders?${query}`, { signal }),
  purchaseOrdersOptions: () => call<PoOptions>('/office-api/purchase-orders/options'),
  purchaseOrder: (id: string) => call<PoDetail>(`/office-api/purchase-orders/${id}`),
  purchaseOrderForm: (id?: string) => call<PoForm>(id ? `/office-api/purchase-orders/${id}/form` : '/office-api/purchase-orders/form'),
  poUnits: (q: string, signal?: AbortSignal) => call<{ results: UnitOption[] }>(`/office-api/purchase-orders/units?q=${encodeURIComponent(q)}`, { signal }),
  poLineInfo: (supplier: string, unit: string, warehouse: string) =>
    call<{ rule: string | null; available: string | null }>(`/office-api/purchase-orders/line-info?${new URLSearchParams({ supplier, unit, warehouse })}`),
  poPackCode: (code: string) => call<{ batch: string | null; expires_on: string | null }>(`/office-api/purchase-orders/pack-code?code=${encodeURIComponent(code)}`),
  poAddSupplier: (body: { name: string; phone?: string; email?: string; code?: string }) =>
    call<{ id: string; label: string; existed: boolean }>('/office-api/purchase-orders/add-supplier', { method: 'POST', body: JSON.stringify(body) }),
  savePurchaseOrder: (id: string | null, values: PoValues) =>
    call<{ id: string }>(id ? `/office-api/purchase-orders/${id}` : '/office-api/purchase-orders', { method: 'POST', body: JSON.stringify({ values }) }),
  purchaseOrderAction: (id: string, action: PoAction, body: Record<string, unknown> = {}) =>
    call<PoActionResult>(`/office-api/purchase-orders/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  /** "Order from a file": sent as a form (the file), not JSON. */
  importPurchaseOrder: async (body: FormData) => {
    const res = await send('/office-api/purchase-orders/import', { method: 'POST', body, credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrf() } })
    const json = await res.json().catch(() => ({}))
    if (!res.ok) throw new ApiError(json.detail ?? json.message ?? 'The file could not be read.', res.status, json.error ?? 'error')
    return json as { id: string; number: string; lines: number; skipped: string[] }
  },
  goodsReceipts: (query: string, signal?: AbortSignal) => call<GrnList>(`/office-api/goods-receipts?${query}`, { signal }),
  goodsReceiptsOptions: () => call<GrnOptions>('/office-api/goods-receipts/options'),
  goodsReceipt: (id: string) => call<GrnDetail>(`/office-api/goods-receipts/${id}`),
  goodsReceiptAction: (id: string, action: 'accept' | 'refuse' | 'reverse', reason?: string) =>
    call<GrnDetail>(`/office-api/goods-receipts/${id}/action`, { method: 'POST', body: JSON.stringify({ action, reason }) }),
  directPurchases: (query: string, signal?: AbortSignal) => call<DpList>(`/office-api/direct-purchases?${query}`, { signal }),
  directPurchasesOptions: () => call<DpOptions>('/office-api/direct-purchases/options'),
  directPurchase: (id: string) => call<DpDetail>(`/office-api/direct-purchases/${id}`),
  directPurchaseForm: (id?: string) => call<DpForm>(id ? `/office-api/direct-purchases/${id}/form` : '/office-api/direct-purchases/form'),
  dpUnits: (q: string, signal?: AbortSignal) => call<{ results: UnitOption[] }>(`/office-api/direct-purchases/units?q=${encodeURIComponent(q)}`, { signal }),
  dpUnit: (id: string) => call<DpLine>(`/office-api/direct-purchases/unit?id=${encodeURIComponent(id)}`),
  dpAddProduct: (body: Record<string, unknown>) => call<DpLine>('/office-api/direct-purchases/add-product', { method: 'POST', body: JSON.stringify(body) }),
  saveDirectPurchase: (id: string | null, values: DpValues) =>
    call<{ id: string }>(id ? `/office-api/direct-purchases/${id}` : '/office-api/direct-purchases', { method: 'POST', body: JSON.stringify({ values }) }),
  directPurchaseAction: (id: string, action: 'submit' | 'post' | 'cancel', reason?: string) =>
    call<DpDetail>(`/office-api/direct-purchases/${id}/action`, { method: 'POST', body: JSON.stringify({ action, reason }) }),
  dpWorkOut: (values: DpValues) => call<WorkedOut>('/office-api/direct-purchases/work-out', { method: 'POST', body: JSON.stringify({ values }) }),
  correctWorkOut: (what: 'direct-purchases' | 'supplier-bills', id: string, values: CorrectValues) =>
    call<WorkedOut>(`/office-api/${what}/${id}/correct/work-out`, { method: 'POST', body: JSON.stringify({ values }) }),
  correctDirectPurchase: (id: string, values: CorrectValues) => call<DpDetail>(`/office-api/direct-purchases/${id}/correct`, { method: 'POST', body: JSON.stringify({ values }) }),
  correctSupplierBill: (id: string, values: CorrectValues) => call<SbDetail>(`/office-api/supplier-bills/${id}/correct`, { method: 'POST', body: JSON.stringify({ values }) }),
  dpPageUrl: (id: string, n: number) => `/office-api/direct-purchases/${id}/page/${n}`,
  /** Invoice pages: kept privately; "scan" also reads them with the AI and returns the filled form. Sent as a form, not JSON. */
  dpFiles: async <T,>(what: 'upload' | 'scan', files: File[]) => {
    const body = new FormData()
    files.forEach((f) => body.append('files[]', f))
    const res = await send(`/office-api/direct-purchases/${what}`, { method: 'POST', body, credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrf() } })
    const json = await res.json().catch(() => ({}))
    if (!res.ok) throw new ApiError(json.detail ?? json.message ?? 'The pages could not be added.', res.status, json.error ?? 'error')
    return json as T
  },
  supplierInvoices: (query: string, signal?: AbortSignal) => call<SiList>(`/office-api/supplier-invoices?${query}`, { signal }),
  supplierInvoicesOptions: () => call<SiOptions>('/office-api/supplier-invoices/options'),
  supplierInvoiceBills: (id: string) => call<{ bills: Option[] }>(`/office-api/supplier-invoices/${id}/bills`),
  /** read: the AI fills a draft bill (open: where to check it) · mark (bill) · reject (reason) */
  supplierInvoiceAction: (id: string, action: 'read' | 'mark' | 'reject', body: Record<string, unknown> = {}) =>
    call<{ open?: string; row?: SiRow }>(`/office-api/supplier-invoices/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  consignment: () => call<ConsignmentOwed>('/office-api/consignment'),
  settleConsignment: (who: string, statement: string) =>
    call<ConsignmentOwed>('/office-api/consignment/settle', { method: 'POST', body: JSON.stringify({ who, statement }) }),
  reorderRules: (query: string, signal?: AbortSignal) => call<RuleList>(`/office-api/reorder-rules?${query}`, { signal }),
  reorderRulesOptions: () => call<RuleOptions>('/office-api/reorder-rules/options'),
  reorderProducts: (q: string) => call<{ results: Option[] }>(`/office-api/reorder-rules/products?q=${encodeURIComponent(q)}`),
  reorderUnits: (product: string) => call<RuleUnits>(`/office-api/reorder-rules/units?product=${encodeURIComponent(product)}`),
  reorderRuleForm: (id: string) => call<RuleForm>(`/office-api/reorder-rules/${id}/form`),
  saveReorderRule: (body: { warehouse_id: string; product_id: string; product_uom_id: string; min: string; max: string }) =>
    call<{ saved: number }>('/office-api/reorder-rules', { method: 'POST', body: JSON.stringify(body) }),
  reorderUseDefault: (id: string) => call<{ done: boolean }>(`/office-api/reorder-rules/${id}/default`, { method: 'POST' }),
  whatToOrderOptions: () => call<{ warehouses: Option[]; suppliers: Option[] }>('/office-api/what-to-order/options'),
  whatToOrder: (warehouse: string, supplier: string, changes: Record<string, OrderChange>) =>
    call<OrderList>('/office-api/what-to-order', { method: 'POST', body: JSON.stringify({ warehouse: warehouse || null, supplier: supplier || null, changes }) }),
  whatToOrderLine: (product: string) => call<{ suppliers: Option[]; units: Option[]; supplier_units: Record<string, string> }>(`/office-api/what-to-order/line?product=${encodeURIComponent(product)}`),
  whatToOrderLevels: (body: { warehouse: string; product: string; min: string; max: string }) =>
    call<{ id: string }>('/office-api/what-to-order/levels', { method: 'POST', body: JSON.stringify(body) }),
  whatToOrderMoves: (warehouse: string, products: string[]) =>
    call<{ requests: string[] }>('/office-api/what-to-order/moves', { method: 'POST', body: JSON.stringify({ warehouse, products }) }),
  whatToOrderDrafts: (warehouse: string, products: string[], changes: Record<string, OrderChange>) =>
    call<{ orders: { id: string; number: string }[] }>('/office-api/what-to-order/drafts', { method: 'POST', body: JSON.stringify({ warehouse, products, changes }) }),
  suggestedLevels: (warehouse: string) => call<{ warehouses: Option[]; rows: SuggestedRow[] }>(`/office-api/suggested-levels?warehouse=${encodeURIComponent(warehouse)}`),
  recalculateLevels: () => call<{ suggested: number }>('/office-api/suggested-levels/recalculate', { method: 'POST' }),
  acceptLevels: (ids: string[]) => call<{ accepted: number }>('/office-api/suggested-levels/accept', { method: 'POST', body: JSON.stringify({ ids }) }),
  expenseClaims: (query: string, signal?: AbortSignal) => call<EcList>(`/office-api/expense-claims?${query}`, { signal }),
  expenseClaimsOptions: () => call<{ statuses: Option[]; per: number[]; can_create: boolean }>('/office-api/expense-claims/options'),
  expenseClaim: (id: string) => call<EcDetail>(`/office-api/expense-claims/${id}`),
  expenseClaimForm: () => call<EcForm>('/office-api/expense-claims/form'),
  /** New claim, sent as a form (the receipt photo goes with it). */
  saveExpenseClaim: async (body: FormData) => {
    const res = await send('/office-api/expense-claims', { method: 'POST', body, credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrf() } })
    const json = await res.json().catch(() => ({}))
    if (!res.ok) throw new ApiError(json.detail ?? json.message ?? 'The claim could not be saved.', res.status, json.error ?? 'error')
    return json as { id: string }
  },
  /** approve · reject (reason) · pay (account_id, paid_on); ApiError code "reconfirm" (with its url) = confirm it is you first. */
  expenseClaimAction: (id: string, action: 'approve' | 'reject' | 'pay', body: Record<string, unknown> = {}) =>
    call<EcDetail>(`/office-api/expense-claims/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  supplierBills: (query: string, signal?: AbortSignal) => call<SbList>(`/office-api/supplier-bills?${query}`, { signal }),
  supplierBillsOptions: () => call<SbOptions>('/office-api/supplier-bills/options'),
  supplierBill: (id: string) => call<SbDetail>(`/office-api/supplier-bills/${id}`),
  supplierBillForm: (scan: string | null, invoice: string | null) =>
    call<SbForm>(`/office-api/supplier-bills/form?${new URLSearchParams({ ...(scan ? { scan } : {}), ...(invoice ? { invoice } : {}) })}`),
  supplierBillable: (supplier: string) => call<SbBillable>(`/office-api/supplier-bills/billable?supplier=${encodeURIComponent(supplier)}`),
  sbAddSupplier: (body: { name: string; phone?: string; email?: string; code?: string }) =>
    call<{ id: string; label: string; existed: boolean }>('/office-api/supplier-bills/add-supplier', { method: 'POST', body: JSON.stringify(body) }),
  saveSupplierBill: (values: SbValues, scan: string | null, invoice: string | null) =>
    call<{ id: string }>('/office-api/supplier-bills', { method: 'POST', body: JSON.stringify({ values, scan, invoice }) }),
  sbWorkOut: (values: SbValues) => call<WorkedOut>('/office-api/supplier-bills/work-out', { method: 'POST', body: JSON.stringify({ values }) }),
  supplierBillAction: (id: string, action: 'approve' | 'reject', reason?: string) =>
    call<SbDetail>(`/office-api/supplier-bills/${id}/action`, { method: 'POST', body: JSON.stringify({ action, reason }) }),
  /** Scan an invoice: the AI reads it into a draft bill (sent as a form, the file). */
  scanSupplierBill: async (branch: string, file: File) => {
    const body = new FormData()
    body.append('branch_id', branch)
    body.append('file', file)
    const res = await send('/office-api/supplier-bills/scan', { method: 'POST', body, credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrf() } })
    const json = await res.json().catch(() => ({}))
    if (!res.ok) throw new ApiError(json.detail ?? json.message ?? 'The invoice could not be read.', res.status, json.error ?? 'error')
    return json as { scan: string }
  },
  supplierPayments: (query: string, signal?: AbortSignal) => call<SpList>(`/office-api/supplier-payments?${query}`, { signal }),
  supplierPaymentsOptions: () => call<SpOptions>('/office-api/supplier-payments/options'),
  agedPayables: () => call<Aging>('/office-api/aged-payables'),
  payPreview: (supplier: string, amount: string, withhold: boolean, wht: string, discount: string, paidOn: string) =>
    call<{ text: string; early: { amount: string; why: string } | null }>(`/office-api/supplier-payments/preview?${new URLSearchParams({ supplier, amount, withhold: withhold ? '1' : '0', wht, discount, paid_on: paidOn })}`),
  /** Pay a supplier; ApiError code "reconfirm" (with its url) = confirm it is you first, then pay again. */
  paySupplier: (body: Record<string, unknown>) => call<{ payment: SpRow }>('/office-api/supplier-payments', { method: 'POST', body: JSON.stringify(body) }),
  withholdingTax: (month: string) => call<WhtMonth>(`/office-api/withholding-tax?month=${encodeURIComponent(month)}`),
  financialReport: (query: string, signal?: AbortSignal) => call<FrReport>(`/office-api/financial-reports?${query}`, { signal }),
  insights: (query: string, signal?: AbortSignal) => call<InsightsView>(`/office-api/insights?${query}`, { signal }),
  builderOptions: () => call<RbOptions>('/office-api/report-builder/options'),
  runReport: (choices: RbChoices, drill: Record<string, string> | null) => call<RbResult>('/office-api/report-builder/run', { method: 'POST', body: JSON.stringify({ ...choices, drill }) }),
  savedReports: (q: string) => call<{ rows: SavedReportRow[] }>(`/office-api/saved-reports?q=${encodeURIComponent(q)}`),
  savedReport: (id: string) => call<{ report: SavedReportRow; choices: RbChoices }>(`/office-api/saved-reports/${id}`),
  saveReport: (body: Record<string, unknown>) => call<{ report: SavedReportRow }>('/office-api/saved-reports', { method: 'POST', body: JSON.stringify(body) }),
  deleteReport: (id: string) => call<{ deleted: boolean }>(`/office-api/saved-reports/${id}`, { method: 'DELETE' }),
  sendReport: (id: string) => call<{ message: string }>(`/office-api/saved-reports/${id}/send`, { method: 'POST' }),
  reportDetail: (url: string, query: string, signal?: AbortSignal) => call<ReportDetail>(`${url}?${query}`, { signal }),
  shrink: (query: string, signal?: AbortSignal) => call<ShrinkView>(`/office-api/shrink?${query}`, { signal }),
  slowStock: (query: string, signal?: AbortSignal) => call<SlowView>(`/office-api/slow-stock?${query}`, { signal }),
  moveSlowStock: (warehouse: string, product: string, to: string) =>
    call<{ transfer: { id: string; number: string; open: string } }>('/office-api/slow-stock/move', { method: 'POST', body: JSON.stringify({ warehouse, product, to }) }),
  // industry: grocery | pharmacy for that industry's Near-expiry markdowns page (same work, its stores, its people)
  batches: (warehouse: string, industry = '') => call<BatchesView>(`/office-api/batches?${new URLSearchParams({ warehouse, industry })}`),
  batchProducts: (q: string, industry = '') => call<{ products: Option[] }>(`/office-api/batches/products?${new URLSearchParams({ q, industry })}`),
  productBatches: (warehouse: string, product: string, industry = '') => call<{ batches: Option[] }>(`/office-api/batches/product-batches?${new URLSearchParams({ warehouse, product, industry })}`),
  applyMarkdown: (warehouse: string, batch: string, percent: string, industry = '') => call<{ message: string }>(`/office-api/batches/markdowns?industry=${industry}`, { method: 'POST', body: JSON.stringify({ warehouse, batch, percent }) }),
  withdrawMarkdown: (id: string, industry = '') => call<{ message: string }>(`/office-api/batches/markdowns/${id}/withdraw?industry=${industry}`, { method: 'POST' }),
  correctExpiry: (batch: string, expires_on: string, reason: string, industry = '') => call<{ message: string }>(`/office-api/batches/correct?industry=${industry}`, { method: 'POST', body: JSON.stringify({ batch, expires_on, reason }) }),
  addBatch: (body: Record<string, unknown>, industry = '') => call<{ adjustment: { id: string; number: string; open: string } }>(`/office-api/batches/add?industry=${industry}`, { method: 'POST', body: JSON.stringify(body) }),
  returns: (query: string, signal?: AbortSignal) => call<ReturnsList>(`/office-api/returns?${query}`, { signal }),
  returnsOptions: () => call<ReturnsOptions>('/office-api/returns/options'),
  journals: (query: string, signal?: AbortSignal) => call<JournalList>(`/office-api/journals?${query}`, { signal }),
  journalOptions: () => call<JournalOptions>('/office-api/journals/options'),
  journal: (id: string) => call<{ journal: JournalDetail }>(`/office-api/journals/${id}`),
  /** New journal or opening balances; ApiError code "reconfirm" (with its url) = confirm it is you first. */
  postJournal: (body: Record<string, unknown>) => call<{ journal: { id: string; number: string; open: string } }>('/office-api/journals', { method: 'POST', body: JSON.stringify(body) }),
  reverseJournal: (id: string, date: string, reason: string) => call<{ journal: { id: string; number: string; open: string } }>(`/office-api/journals/${id}/reverse`, { method: 'POST', body: JSON.stringify({ date, reason }) }),
  postNow: () => call<{ posted: number; errors: string[]; message: string }>('/office-api/journals/post-now', { method: 'POST' }),
  accounts: (query: string, signal?: AbortSignal) => call<{ currency: string; exponent: number; rows: AccountRow[] }>(`/office-api/accounts?${query}`, { signal }),
  accountForm: () => call<AccountForm>('/office-api/accounts/form'),
  saveAccount: (id: string | null, body: Record<string, unknown>) => call<{ account: { id: string } }>(id ? `/office-api/accounts/${id}` : '/office-api/accounts', { method: 'POST', body: JSON.stringify(body) }),
  archiveAccount: (id: string, reason: string | null) => call<{ done: boolean }>(`/office-api/accounts/${id}/archive`, { method: 'POST', body: JSON.stringify(reason === null ? { restore: true } : { reason }) }),
  monthEnd: (year: string) => call<MonthEnd>(`/office-api/month-end?year=${encodeURIComponent(year)}`),
  setupYear: (year: number) => call<{ year: number }>('/office-api/month-end/year', { method: 'POST', body: JSON.stringify({ year }) }),
  closeMonth: (id: string) => call<{ message: string }>(`/office-api/month-end/${id}/close`, { method: 'POST' }),
  reopenMonth: (id: string, reason: string) => call<{ message: string }>(`/office-api/month-end/${id}/reopen`, { method: 'POST', body: JSON.stringify({ reason }) }),
  budget: (year: string, branch: string) => call<BudgetView>(`/office-api/budgets?${new URLSearchParams({ year, branch })}`),
  spread: (annual: string) => call<{ amounts: string[] }>(`/office-api/budgets/spread?annual=${encodeURIComponent(annual)}`),
  saveBudget: (year: number, branch: string, amounts: Record<string, string[]>) => call<{ saved: number; message: string }>('/office-api/budgets', { method: 'POST', body: JSON.stringify({ year, branch, amounts }) }),
  bankAccounts: (query: string, signal?: AbortSignal) => call<BankList>(`/office-api/bank-accounts?${query}`, { signal }),
  bankForms: () => call<BankForms>('/office-api/bank-accounts/forms'),
  saveBank: (id: string | null, body: Record<string, unknown>) => call<{ bank: { id: string } }>(id ? `/office-api/bank-accounts/${id}` : '/office-api/bank-accounts', { method: 'POST', body: JSON.stringify(body) }),
  archiveBank: (id: string, reason: string | null) => call<{ done: boolean }>(`/office-api/bank-accounts/${id}/archive`, { method: 'POST', body: JSON.stringify(reason === null ? { restore: true } : { reason }) }),
  importStatement: async (id: string, body: FormData) => {
    const res = await send(`/office-api/bank-accounts/${id}/import`, { method: 'POST', body, credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrf() } })
    const json = await res.json().catch(() => ({}))
    if (!res.ok) throw new ApiError(json.detail ?? json.message ?? 'The statement could not be read.', res.status, json.error ?? 'error')
    return json as { added: number; skipped: number; message: string }
  },
  moveMoney: (body: Record<string, unknown>) => call<{ transfer: { id: string }; message: string }>('/office-api/money-moved', { method: 'POST', body: JSON.stringify(body) }),
  moneyMoved: (query: string, signal?: AbortSignal) => call<MoneyMoveList>(`/office-api/money-moved?${query}`, { signal }),
  reconcile: (id: string, asAt: string) => call<Reconcile>(`/office-api/bank-accounts/${id}/reconcile?as_at=${encodeURIComponent(asAt)}`),
  reconcileStep: (id: string, step: 'match' | 'auto' | 'earlier' | 'post' | 'ignore' | 'unmatch', body: Record<string, unknown> = {}) =>
    call<{ message: string }>(`/office-api/bank-accounts/${id}/reconcile/${step}`, { method: 'POST', body: JSON.stringify(body) }),
  fixedAssets: (query: string, signal?: AbortSignal) => call<AssetList>(`/office-api/fixed-assets?${query}`, { signal }),
  fixedAssetOptions: () => call<AssetOptions>('/office-api/fixed-assets/options'),
  fixedAsset: (id: string) => call<{ asset: AssetDetail }>(`/office-api/fixed-assets/${id}`),
  registerAsset: (body: Record<string, unknown>) => call<{ asset: { id: string; number: string; open: string } }>('/office-api/fixed-assets', { method: 'POST', body: JSON.stringify(body) }),
  disposeAsset: (id: string, body: Record<string, unknown>) => call<{ message: string }>(`/office-api/fixed-assets/${id}/dispose`, { method: 'POST', body: JSON.stringify(body) }),
  assetKinds: () => call<AssetKinds>('/office-api/asset-kinds'),
  saveAssetKind: (id: string | null, body: Record<string, unknown>) => call<{ class: { id: string } }>(id ? `/office-api/asset-kinds/${id}` : '/office-api/asset-kinds', { method: 'POST', body: JSON.stringify(body) }),
  graEvat: (query: string, signal?: AbortSignal) => call<EvatList>(`/office-api/gra-evat?${query}`, { signal }),
  graEvatOptions: () => call<EvatOptions>('/office-api/gra-evat/options'),
  graEvatReport: (id: string) => call<{ report: EvatDetail }>(`/office-api/gra-evat/${id}`),
  graEvatSend: (id: string) => call<{ report: EvatDetail; message: string }>(`/office-api/gra-evat/${id}/send`, { method: 'POST' }),
  graEvatSendWaiting: () => call<{ sent: number; message: string }>('/office-api/gra-evat/send-waiting', { method: 'POST' }),
  accountingExport: () => call<AccountingExportOptions>('/office-api/accounting-export'),
  accountingExportUrl: (format: string, from: string, to: string) => `/office-api/accounting-export/file?format=${encodeURIComponent(format)}&from=${encodeURIComponent(from)}&to=${encodeURIComponent(to)}`,
  users: (query: string, signal?: AbortSignal) => call<UserList>(`/office-api/users?${query}`, { signal }),
  userOptions: () => call<UserOptions>('/office-api/users/options'),
  user: (id: string) => call<{ user: UserDetail }>(`/office-api/users/${id}`),
  saveUser: (id: string | null, body: Record<string, unknown>) => call<UserDone>(id ? `/office-api/users/${id}` : '/office-api/users', { method: 'POST', body: JSON.stringify(body) }),
  userAction: (id: string, action: 'pin' | 'card' | 'card-lost' | 'reset-two-step' | 'archive' | 'restore' | 'access', body: Record<string, unknown> = {}) =>
    call<UserDone>(`/office-api/users/${id}/${action}`, { method: 'POST', body: JSON.stringify(body) }),
  revokeAccess: (id: string, grant: string, reason: string) => call<UserDone>(`/office-api/users/${id}/access/${grant}/revoke`, { method: 'POST', body: JSON.stringify({ reason }) }),
  roles: (query: string, signal?: AbortSignal) => call<RoleList>(`/office-api/roles?${query}`, { signal }),
  roleForm: () => call<RoleForm>('/office-api/roles/form'),
  role: (id: string) => call<{ role: RoleDetail }>(`/office-api/roles/${id}`),
  saveRole: (id: string | null, body: Record<string, unknown>) => call<UserDone & { role?: { id: string; open: string } }>(id ? `/office-api/roles/${id}` : '/office-api/roles', { method: 'POST', body: JSON.stringify(body) }),
  roleAction: (id: string, action: 'archive' | 'restore', body: Record<string, unknown> = {}) => call<UserDone>(`/office-api/roles/${id}/${action}`, { method: 'POST', body: JSON.stringify(body) }),
  accessRequests: (query: string, signal?: AbortSignal) => call<AccessRequestList>(`/office-api/access-requests?${query}`, { signal }),
  decideRequest: (id: string, step: 'approve' | 'reject' | 'withdraw', note: string | null = null) =>
    call<UserDone & { failed?: boolean }>(`/office-api/access-requests/${id}/${step}`, { method: 'POST', body: JSON.stringify({ note }) }),
  companyWide: (query: string, signal?: AbortSignal) => call<WideList>(`/office-api/company-wide-access?${query}`, { signal }),
  narrowAccess: (id: string, scope_type: string, scope_id: string) => call<UserDone>(`/office-api/company-wide-access/${id}/narrow`, { method: 'POST', body: JSON.stringify({ scope_type, scope_id }) }),
  accessReview: () => call<AccessReviewData>('/office-api/who-can-do-what'),
  itActivity: (query: string, signal?: AbortSignal) => call<ActivityList>(`/office-api/it-activity?${query}`, { signal }),
  staffCards: (query: string, signal?: AbortSignal) => call<CardList>(`/office-api/staff-cards?${query}`, { signal }),
  cardsAction: (action: 'print' | 'stop', body: Record<string, unknown>) => call<UserDone>(`/office-api/staff-cards/${action}`, { method: 'POST', body: JSON.stringify(body) }),
  settings: () => call<SettingsData>('/office-api/settings'),
  saveSettings: (values: Record<string, unknown>, reason: string | null) => call<UserDone & { saved: number }>('/office-api/settings', { method: 'POST', body: JSON.stringify({ values, reason }) }),
  modules: (branch: string | null) => call<ModulesData>(`/office-api/modules${branch ? `?branch=${encodeURIComponent(branch)}` : ''}`),
  saveModules: (branch_id: string, modules: Record<string, string>, reason: string | null) => call<UserDone>('/office-api/modules', { method: 'POST', body: JSON.stringify({ branch_id, modules, reason }) }),
  messagingSetup: () => call<MessagingSetupData>('/office-api/messaging'),
  saveProvider: (channel: 'sms' | 'whatsapp', body: Record<string, unknown>) => call<UserDone>(`/office-api/messaging/${channel}`, { method: 'POST', body: JSON.stringify(body) }),
  testMessage: (channel: 'sms' | 'whatsapp' | 'email', to: string) => call<UserDone & { sent: boolean }>(`/office-api/messaging/${channel}/test`, { method: 'POST', body: JSON.stringify({ to }) }),
  messageTemplates: (query: string, signal?: AbortSignal) => call<TemplateList>(`/office-api/message-templates?${query}`, { signal }),
  saveTemplate: (id: string, body: Record<string, unknown>) => call<UserDone>(`/office-api/message-templates/${id}`, { method: 'POST', body: JSON.stringify(body) }),
  templateArchive: (id: string, step: 'archive' | 'restore', reason: string | null = null) => call<UserDone>(`/office-api/message-templates/${id}/${step}`, { method: 'POST', body: JSON.stringify({ reason }) }),
  messageLog: (query: string, signal?: AbortSignal) => call<MessageLog>(`/office-api/message-log?${query}`, { signal }),
  retryMessage: (id: string) => call<UserDone & { row: MessageRow }>(`/office-api/message-log/${id}/retry`, { method: 'POST' }),
  devices: (query: string, signal?: AbortSignal) => call<DeviceList>(`/office-api/devices?${query}`, { signal }),
  deviceOptions: (branch: string | null) => call<DeviceOptions>(`/office-api/devices/options${branch ? `?branch=${encodeURIComponent(branch)}` : ''}`),
  registerDevice: (body: Record<string, unknown>) => call<UserDone & { code: string; expires: string | null }>('/office-api/devices', { method: 'POST', body: JSON.stringify(body) }),
  deviceAction: (id: string, action: 'new-code' | 'revoke' | 'fix' | 'archive' | 'restore', body: Record<string, unknown> = {}) =>
    call<UserDone & { code?: string; expires?: string | null }>(`/office-api/devices/${id}/${action}`, { method: 'POST', body: JSON.stringify(body) }),
  deviceFixes: (id: string) => call<{ rows: DeviceFix[] }>(`/office-api/devices/${id}/fixes`),
  computers: (query: string, signal?: AbortSignal) => call<ComputerList>(`/office-api/computers?${query}`, { signal }),
  nameComputer: (id: string, name: string) => call<UserDone>(`/office-api/computers/${id}/name`, { method: 'POST', body: JSON.stringify({ name }) }),
  refList: (kind: RefKind, query: string, signal?: AbortSignal) => call<RefList>(`/office-api/lists/${kind}?${query}`, { signal }),
  refOptions: (kind: RefKind) => call<RefOptions>(`/office-api/lists/${kind}/options`),
  refSave: (kind: RefKind, id: string | null, body: Record<string, unknown>) => call<UserDone & { id: string }>(`/office-api/lists/${kind}${id ? `/${id}` : ''}`, { method: 'POST', body: JSON.stringify(body) }),
  refAction: (kind: RefKind, id: string, action: 'delete' | 'move' | 'merge' | 'verify' | 'archive' | 'restore', body: Record<string, unknown> = {}) =>
    call<UserDone>(`/office-api/lists/${kind}/${id}/${action}`, { method: 'POST', body: JSON.stringify(body) }),
  pricingRules: (query: string, signal?: AbortSignal) => call<PricingRuleList>(`/office-api/pricing-rules?${query}`, { signal }),
  pricingOptions: () => call<PricingRuleOptions>('/office-api/pricing-rules/options'),
  pricingProducts: (q: string) => call<{ rows: Option[] }>(`/office-api/pricing-rules/products?q=${encodeURIComponent(q)}`),
  saveRule: (id: string | null, body: Record<string, unknown>) => call<UserDone & { id: string }>(id ? `/office-api/pricing-rules/${id}` : '/office-api/pricing-rules', { method: 'POST', body: JSON.stringify(body) }),
  applyRules: () => call<UserDone>('/office-api/pricing-rules/apply-all', { method: 'POST' }),
  ruleArchive: (id: string, step: 'archive' | 'restore', reason: string | null = null) => call<UserDone>(`/office-api/pricing-rules/${id}/${step}`, { method: 'POST', body: JSON.stringify({ reason }) }),
  pricesToReview: (query: string, signal?: AbortSignal) => call<SuggestionList>(`/office-api/prices-to-review?${query}`, { signal }),
  decidePrices: (step: 'approve' | 'keep', ids: string[]) => call<UserDone>(`/office-api/prices-to-review/${step}`, { method: 'POST', body: JSON.stringify({ ids }) }),
  expiry: (query: string, signal?: AbortSignal) => call<ExpiryList>(`/office-api/expiry?${query}`, { signal }),
  expiryOptions: () => call<ExpiryOptions>('/office-api/expiry/options'),
  disposalRegister: (warehouse: string, from: string, to: string) => call<{ url: string }>(`/office-api/expiry/register?${new URLSearchParams({ warehouse, from, to })}`),
  /** Dispose: sent as a form, because the certificate may be a file. */
  disposeBatches: async (body: FormData) => {
    const res = await send('/office-api/expiry/dispose', { method: 'POST', body, credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrf() } })
    const json = await res.json().catch(() => ({}))
    if (!res.ok) throw new ApiError(json.detail ?? json.message ?? 'The disposal could not be prepared.', res.status, json.error ?? 'error')
    return json as UserDone & { open: string }
  },
  returnBatches: (body: Record<string, unknown>) => call<UserDone & { open: string }>('/office-api/expiry/return', { method: 'POST', body: JSON.stringify(body) }),
  closeDay: (query: string, signal?: AbortSignal) => call<CloseDayData>(`/office-api/cash/close-day?${query}`, { signal }),
  closeTheDay: (body: Record<string, string>) => call<CashDone>('/office-api/cash/close-day', { method: 'POST', body: JSON.stringify(body) }),
  cashDesk: (query: string, signal?: AbortSignal) => call<CashDeskData>(`/office-api/cash/desk?${query}`, { signal }),
  cashTellers: (vault: string) => call<{ tellers: Option[] }>(`/office-api/cash/desk/tellers?vault=${vault}`),
  issueFloat: (body: { vault: string; teller: string; float: string; note: string }) => call<CashDone>('/office-api/cash/desk/issue', { method: 'POST', body: JSON.stringify(body) }),
  takeBackFloat: (session: string, reason: string) => call<CashDone>(`/office-api/cash/desk/${session}/cancel`, { method: 'POST', body: JSON.stringify({ reason }) }),
  receiveVault: (session: string, body: CashCount) => call<CashDone>(`/office-api/cash/desk/${session}/receive`, { method: 'POST', body: JSON.stringify(body) }),
  handOver: (body: { branch: string; sessions: string[]; note: string }) => call<CashDone>('/office-api/cash/desk/hand-over', { method: 'POST', body: JSON.stringify(body) }),
  income: (_query: string, signal?: AbortSignal) => call<IncomeData>('/office-api/cash/income', { signal }),
  receiveHandover: (id: string, body: CashCount) => call<CashDone>(`/office-api/cash/income/${id}/receive`, { method: 'POST', body: JSON.stringify(body) }),
  decideDifference: (id: string, body: { treatment: string; months: string; reason: string }) => call<CashDone>(`/office-api/cash/income/differences/${id}`, { method: 'POST', body: JSON.stringify(body) }),
  recordDeposit: (id: string, body: { bank: string; amount: string; date: string; slip: string }) => call<CashDone>(`/office-api/cash/income/${id}/deposit`, { method: 'POST', body: JSON.stringify(body) }),
  cashSetup: (_query: string, signal?: AbortSignal) => call<CashSetupData>('/office-api/cash/setup', { signal }),
  cashSellers: (branch: string) => call<{ people: Option[]; tills: Option[] }>(`/office-api/cash/setup/sellers?branch=${branch}`),
  saveShiftTemplate: (body: { id?: string; name: string; starts_at: string; ends_at: string; sort: number; is_active: boolean }) => call<CashDone>('/office-api/cash/setup/shifts', { method: 'POST', body: JSON.stringify(body) }),
  saveVault: (id: string, body: { float: string; is_active: boolean }) => call<CashDone>(`/office-api/cash/setup/vaults/${id}`, { method: 'POST', body: JSON.stringify(body) }),
  saveOwnVault: (body: { id?: string; name: string; branch: string; holder: string; till: string; float: string; is_active: boolean }) => call<CashDone>('/office-api/cash/setup/own-vaults', { method: 'POST', body: JSON.stringify(body) }),
  lendVault: (id: string, body: { user: string; reason: string }) => call<CashDone>(`/office-api/cash/setup/vaults/${id}/lend`, { method: 'POST', body: JSON.stringify(body) }),
  customerOrders: (query: string, signal?: AbortSignal) => call<CoList>(`/office-api/customer-orders?${query}`, { signal }),
  customerOrdersOptions: () => call<CoOptions>('/office-api/customer-orders/options'),
  customerOrder: (id: string) => call<CoDetail>(`/office-api/customer-orders/${id}`),
  customerOrderForm: (id?: string) => call<CoForm>(id ? `/office-api/customer-orders/${id}/form` : '/office-api/customer-orders/form'),
  coCustomers: (q: string, signal?: AbortSignal) => call<{ results: CustomerOption[] }>(`/office-api/customer-orders/customers?q=${encodeURIComponent(q)}`, { signal }),
  coUnits: (q: string, signal?: AbortSignal) => call<{ results: UnitOption[] }>(`/office-api/customer-orders/units?q=${encodeURIComponent(q)}`, { signal }),
  coAvailable: (unit: string, warehouse: string) => call<{ available: string | null }>(`/office-api/customer-orders/available?unit=${unit}&warehouse=${warehouse}`),
  coAddCustomer: (body: { name: string; phone?: string; email?: string }) => call<{ id: string; label: string; existed: boolean }>('/office-api/customer-orders/add-customer', { method: 'POST', body: JSON.stringify(body) }),
  saveCustomerOrder: (id: string | null, body: Omit<CoValues, 'customer_label' | 'lines'> & { lines: { product_uom_id: string; qty: string }[] }) =>
    call<{ id: string }>(id ? `/office-api/customer-orders/${id}` : '/office-api/customer-orders', { method: 'POST', body: JSON.stringify(body) }),
  customerOrderAction: (id: string, action: 'confirm' | 'release' | 'deliver' | 'close_rest' | 'cancel', body: Record<string, unknown> = {}) =>
    call<{ message: string; held: boolean; order: CoDetail }>(`/office-api/customer-orders/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  customerPayments: (query: string, signal?: AbortSignal) => call<CpList>(`/office-api/customer-payments?${query}`, { signal }),
  customerPaymentsOptions: () => call<CpOptions>('/office-api/customer-payments/options'),
  agedReceivables: () => call<Aging>('/office-api/aged-receivables'),
  tillRequests: (query: string, signal?: AbortSignal) => call<TillRequestList>(`/office-api/till-requests?${query}`, { signal }),
  tillPush: (body: { endpoint: string; public_key: string; auth_token: string; device: string }) => call<{ message: string }>('/office-api/till-requests/push', { method: 'POST', body: JSON.stringify(body) }),
  officeReturns: (query: string, signal?: AbortSignal) => call<OfficeReturnList>(`/office-api/office-returns?${query}`, { signal }),
  officeReturn: (id: string) => call<OfficeReturnDoc>(`/office-api/office-returns/${id}`),
  officeReturnStep: (id: string, step: 'approve' | 'cancel', reason?: string) =>
    call<{ message: string; doc: OfficeReturnDoc }>(`/office-api/office-returns/${id}/${step}`, { method: 'POST', body: JSON.stringify({ reason: reason ?? null }) }),
  returnForm: (sale: string) => call<ReturnForm>(`/office-api/sales/${sale}/return`),
  submitReturn: (sale: string, body: Record<string, unknown>) => call<{ id: string; message: string }>(`/office-api/sales/${sale}/return`, { method: 'POST', body: JSON.stringify(body) }),
  reviewQueue: (query: string, signal?: AbortSignal) => call<ReviewList>(`/office-api/review-queue?${query}`, { signal }),
  resolveReview: (id: string, resolution: string) => call<{ message: string }>(`/office-api/review-queue/${id}/resolve`, { method: 'POST', body: JSON.stringify({ resolution }) }),
  giftCards: (query: string, signal?: AbortSignal) => call<GiftCardList>(`/office-api/gift-cards?${query}`, { signal }),
  giftCardHistory: (id: string) => call<{ rows: { at: string; type: string; doc: string | null; amount: number }[] }>(`/office-api/gift-cards/${id}/history`),
  giftCardCustomers: (q: string, signal?: AbortSignal) => call<{ results: CustomerOption[] }>(`/office-api/gift-cards/customers?q=${encodeURIComponent(q)}`, { signal }),
  sellGiftCard: (body: { amount: string; paid_by: string; reference: string; code: string; customer_id: string }) =>
    call<{ message: string; code: string }>('/office-api/gift-cards', { method: 'POST', body: JSON.stringify(body) }),
  supplierReturns: (query: string, signal?: AbortSignal) => call<SupplierReturnList>(`/office-api/supplier-returns?${query}`, { signal }),
  supplierReturn: (id: string) => call<SupplierReturnDoc>(`/office-api/supplier-returns/${id}`),
  supplierReturnStep: (id: string, step: 'post' | 'settle' | 'cancel', body: Record<string, unknown> = {}) =>
    call<{ message: string; doc: SupplierReturnDoc }>(`/office-api/supplier-returns/${id}/${step}`, { method: 'POST', body: JSON.stringify(body) }),
  waybills: (query: string, signal?: AbortSignal) => call<WaybillList>(`/office-api/waybills?${query}`, { signal }),
  waybill: (id: string) => call<WaybillDoc>(`/office-api/waybills/${id}`),
  waybillForm: (kind: string) => call<{ kinds: Option[]; sources: Option[] }>(`/office-api/waybills/form?kind=${encodeURIComponent(kind)}`),
  prepareWaybill: (body: Record<string, unknown>) => call<{ id: string }>('/office-api/waybills', { method: 'POST', body: JSON.stringify(body) }),
  waybillStep: (id: string, step: 'dispatch' | 'cancel', body: Record<string, unknown>) =>
    call<{ message: string; waybill: WaybillDoc }>(`/office-api/waybills/${id}/${step}`, { method: 'POST', body: JSON.stringify(body) }),
  /** Mark delivered, with the signed copy or a photo (a form, for the file). */
  deliverWaybill: async (id: string, body: FormData) => {
    const res = await send(`/office-api/waybills/${id}/deliver`, { method: 'POST', body, credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrf() } })
    const j = await res.json().catch(() => ({}))
    if (!res.ok) throw new ApiError(j.detail ?? j.message ?? `Error ${res.status}`, res.status, j.error ?? 'error')
    return j as { message: string; waybill: WaybillDoc }
  },
  bins: (query: string, signal?: AbortSignal) => call<BinList>(`/office-api/bins?${query}`, { signal }),
  binHelp: (warehouse: string, except = '', product = '') =>
    call<{ next_code: string; bins: Option[]; units: Option[] }>(`/office-api/bins/help?warehouse=${warehouse}&except=${except}&product=${product}`),
  saveBin: (body: { id?: string; warehouse_id?: string; code: string; name: string; pick_order: string }) => call<{ message: string }>('/office-api/bins', { method: 'POST', body: JSON.stringify(body) }),
  moveBinStock: (id: string, body: { product_id: string; product_uom_id: string; qty: string; to_bin_id: string }) =>
    call<{ message: string }>(`/office-api/bins/${id}/move`, { method: 'POST', body: JSON.stringify(body) }),
  archiveBin: (id: string, step: 'archive' | 'restore', reason = '') => call<{ message: string }>(`/office-api/bins/${id}/${step}`, { method: 'POST', body: JSON.stringify({ reason }) }),
  myDay: (query: string, signal?: AbortSignal) => call<MyDay>(`/office-api/my-day?${query}`, { signal }),
  startCycle: (warehouse: string) => call<{ open: string; message: string }>('/office-api/my-day/start-cycle', { method: 'POST', body: JSON.stringify({ warehouse }) }),
  procurementUnits: (q: string, signal?: AbortSignal) => call<{ results: UnitOption[] }>(`/office-api/procurement/units?q=${encodeURIComponent(q)}`, { signal }),
  procurementAvailable: (unit: string, warehouse: string) => call<{ available: string | null }>(`/office-api/procurement/available?unit=${unit}&warehouse=${warehouse}`),
  purchaseRequests: (query: string, signal?: AbortSignal) => call<PrList>(`/office-api/purchase-requests?${query}`, { signal }),
  purchaseRequest: (id: string) => call<PrDetail>(`/office-api/purchase-requests/${id}`),
  purchaseRequestForm: () => call<PrForm>('/office-api/purchase-requests/form'),
  savePurchaseRequest: (body: Record<string, unknown>) => call<{ id: string }>('/office-api/purchase-requests', { method: 'POST', body: JSON.stringify(body) }),
  purchaseRequestAction: (id: string, action: 'order' | 'quotes' | 'reject' | 'cancel', body: Record<string, unknown> = {}) =>
    call<{ message: string; open?: string; request?: PrDetail }>(`/office-api/purchase-requests/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  rfqs: (query: string, signal?: AbortSignal) => call<RfqList>(`/office-api/rfqs?${query}`, { signal }),
  rfq: (id: string) => call<RfqDetail>(`/office-api/rfqs/${id}`),
  rfqForm: () => call<RfqForm>('/office-api/rfqs/form'),
  saveRfq: (body: Record<string, unknown>) => call<{ id: string }>('/office-api/rfqs', { method: 'POST', body: JSON.stringify(body) }),
  rfqAction: (id: string, action: 'send' | 'invite' | 'quote' | 'close' | 'award' | 'cancel', body: Record<string, unknown> = {}) =>
    call<{ message: string; open?: string | null; rfq: RfqDetail }>(`/office-api/rfqs/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  agreements: (query: string, signal?: AbortSignal) => call<AgreementList>(`/office-api/agreements?${query}`, { signal }),
  agreement: (id: string) => call<AgreementDetail>(`/office-api/agreements/${id}`),
  agreementForm: (id?: string) => call<AgreementForm>(id ? `/office-api/agreements/${id}/form` : '/office-api/agreements/form'),
  /** Save a draft agreement: a form, for the signed copy; the lines go as JSON. */
  saveAgreement: async (id: string | null, body: FormData) => {
    const res = await send(id ? `/office-api/agreements/${id}` : '/office-api/agreements', { method: 'POST', body, credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrf() } })
    const j = await res.json().catch(() => ({}))
    if (!res.ok) throw new ApiError(j.detail ?? j.message ?? `Error ${res.status}`, res.status, j.error ?? 'error')
    return j as { id: string }
  },
  agreementAction: (id: string, action: 'activate' | 'release' | 'close', body: Record<string, unknown> = {}) =>
    call<{ message: string; open?: string; agreement?: AgreementDetail }>(`/office-api/agreements/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  landedCosts: (query: string, signal?: AbortSignal) => call<LandedList>(`/office-api/landed-costs?${query}`, { signal }),
  landedCost: (id: string) => call<LandedLines>(`/office-api/landed-costs/${id}`),
  spreadForm: () => call<SpreadForm>('/office-api/landed-costs/form'),
  spreadLanded: (body: Record<string, unknown>) => call<{ id: string; message: string }>('/office-api/landed-costs', { method: 'POST', body: JSON.stringify(body) }),
  costRuns: (query: string, signal?: AbortSignal) => call<CostRunList>(`/office-api/cost-runs?${query}`, { signal }),
  costRun: (id: string, query = '') => call<CostRunDetail>(`/office-api/cost-runs/${id}${query ? `?${query}` : ''}`),
  costRunForm: () => call<CostRunForm>('/office-api/cost-runs/form'),
  costRunProducts: (q: string, signal?: AbortSignal) => call<{ results: { id: string; label: string; detail?: string }[] }>(`/office-api/cost-runs/products?q=${encodeURIComponent(q)}`, { signal }),
  saveCostRun: (body: Record<string, unknown>) => call<{ id: string }>('/office-api/cost-runs', { method: 'POST', body: JSON.stringify(body) }),
  costRunAction: (id: string, action: 'recalculate' | 'replace' | 'submit' | 'post' | 'cancel' | 'undo', body: Record<string, unknown> = {}) =>
    call<{ message: string; run: CostRunDetail }>(`/office-api/cost-runs/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  estimatedCosts: (query: string, signal?: AbortSignal) => call<EstimateList>(`/office-api/estimated-costs?${query}`, { signal }),
  spendAnalytics: (query: string, signal?: AbortSignal) => call<SpendData>(`/office-api/spend-analytics?${query}`, { signal }),
  branches: (query: string, signal?: AbortSignal) => call<BranchList>(`/office-api/branches?${query}`, { signal }),
  branch: (id: string | null) => call<BranchDetail>(id ? `/office-api/branches/${id}` : '/office-api/branches/form'),
  createBranch: (body: Record<string, unknown>) => call<{ id: string }>('/office-api/branches', { method: 'POST', body: JSON.stringify(body) }),
  saveBranch: (id: string, body: Record<string, unknown>) => call<{ message: string; branch: BranchDetail }>(`/office-api/branches/${id}`, { method: 'POST', body: JSON.stringify(body) }),
  saveStore: (id: string, body: Record<string, unknown>) => call<{ message: string; branch: BranchDetail }>(`/office-api/branches/${id}/stores`, { method: 'POST', body: JSON.stringify(body) }),
  saveTill: (id: string, body: Record<string, unknown>) => call<{ message: string; branch: BranchDetail }>(`/office-api/branches/${id}/tills`, { method: 'POST', body: JSON.stringify(body) }),
  companyArchive: (kind: 'branch' | 'store' | 'till' | 'industry' | 'legal_entity', id: string, restore: boolean, reason: string) =>
    call<{ message: string }>('/office-api/company/archive', { method: 'POST', body: JSON.stringify({ kind, id, restore, reason: restore ? null : reason }) }),
  industries: (query: string, signal?: AbortSignal) => call<IndustryList>(`/office-api/industries?${query}`, { signal }),
  saveIndustry: (id: string | null, body: Record<string, unknown>) => call<{ id: string; message: string }>(id ? `/office-api/industries/${id}` : '/office-api/industries', { method: 'POST', body: JSON.stringify(body) }),
  legalEntities: (query: string, signal?: AbortSignal) => call<EntityList>(`/office-api/legal-entities?${query}`, { signal }),
  saveLegalEntity: (id: string | null, body: Record<string, unknown>) => call<{ id: string; message: string }>(id ? `/office-api/legal-entities/${id}` : '/office-api/legal-entities', { method: 'POST', body: JSON.stringify(body) }),
  /** Whose brand: `level` is '' (the company), 'industry=<id>' or 'branch=<id>'. */
  branding: (level = '') => call<BrandingData>(`/office-api/branding${level ? `?${level}` : ''}`),
  saveBranding: (body: Record<string, unknown>) => call<{ message: string; branding: BrandingData }>('/office-api/branding', { method: 'POST', body: JSON.stringify(body) }),
  brandRemove: (kind: string, level = '') =>
    call<{ message: string; branding: BrandingData }>(`/office-api/branding/${kind}/remove${level ? `?${level}` : ''}`, { method: 'POST' }),
  /** Upload a brand image (a form, for the file), the company's, an industry's or a branch's. */
  brandUpload: async (kind: string, file: File, level = '') => {
    const body = new FormData()
    body.append('file', file)
    for (const [k, v] of new URLSearchParams(level)) body.append(k, v)
    const res = await send(`/office-api/branding/${kind}`, { method: 'POST', body, credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrf() } })
    const j = await res.json().catch(() => ({}))
    if (!res.ok) throw new ApiError(j.detail ?? j.message ?? `Error ${res.status}`, res.status, j.error ?? 'error')
    return j as { message: string; branding: BrandingData }
  },
  healthChecks: (query: string, signal?: AbortSignal) => call<ReadingList>(`/office-api/health-checks?${query}`, { signal }),
  readingForm: () => call<ReadingForm>('/office-api/health-checks/form'),
  patients: (q: string, signal?: AbortSignal) => call<{ results: { id: string; label: string; detail?: string }[] }>(`/office-api/health-checks/patients?q=${encodeURIComponent(q)}`, { signal }),
  recordReading: (body: Record<string, unknown>) => call<{ id: string; message: string }>('/office-api/health-checks', { method: 'POST', body: JSON.stringify(body) }),
  addFeeService: (body: Record<string, unknown>) => call<{ id: string; message: string }>('/office-api/health-checks/service', { method: 'POST', body: JSON.stringify(body) }),
  scaleItems: () => call<ScaleData>('/office-api/scale-items'),
  employees: (query: string, signal?: AbortSignal) => call<EmployeeList>(`/office-api/employees?${query}`, { signal }),
  employeeForm: (id: string | null) => call<EmployeeForm>(id ? `/office-api/employees/${id}/form` : '/office-api/employees/form'),
  saveEmployee: (id: string | null, body: Record<string, unknown>) => call<{ id: string; message: string }>(id ? `/office-api/employees/${id}` : '/office-api/employees', { method: 'POST', body: JSON.stringify(body) }),
  setSalary: (id: string, body: { amount: string; from: string; reason: string }) =>
    call<{ message: string; form: EmployeeForm }>(`/office-api/employees/${id}/salary`, { method: 'POST', body: JSON.stringify(body) }),
  removeSalary: (id: string, salary: string) => call<{ message: string; form: EmployeeForm }>(`/office-api/employees/${id}/salary/${salary}/remove`, { method: 'POST', body: '{}' }),
  employeeAction: (id: string, action: 'terminate' | 'archive' | 'restore', body: Record<string, unknown> = {}) =>
    call<{ message: string }>(`/office-api/employees/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  timesheets: (query: string, signal?: AbortSignal) => call<TimesheetData>(`/office-api/timesheets?${query}`, { signal }),
  clock: (body: Record<string, unknown>) => call<{ message: string }>('/office-api/timesheets/clock', { method: 'POST', body: JSON.stringify(body) }),
  overtime: (body: Record<string, unknown>) => call<{ message: string }>('/office-api/timesheets/overtime', { method: 'POST', body: JSON.stringify(body) }),
  rota: (query: string, signal?: AbortSignal) => call<RotaData>(`/office-api/rota?${query}`, { signal }),
  rotaSave: (body: Record<string, unknown>) => call<{ message: string }>('/office-api/rota', { method: 'POST', body: JSON.stringify(body) }),
  workingHours: (query: string, signal?: AbortSignal) => call<WorkingHoursData>(`/office-api/working-hours?${query}`, { signal }),
  saveWorkShift: (id: string | null, body: Record<string, unknown>) => call<{ message: string }>(`/office-api/working-hours/shifts${id ? `/${id}` : ''}`, { method: 'POST', body: JSON.stringify(body) }),
  saveWorkWeek: (id: string | null, body: Record<string, unknown>) => call<{ message: string }>(`/office-api/working-hours/weeks${id ? `/${id}` : ''}`, { method: 'POST', body: JSON.stringify(body) }),
  assignWorkWeek: (body: Record<string, unknown>) => call<{ message: string }>('/office-api/working-hours/assign', { method: 'POST', body: JSON.stringify(body) }),
  archiveWorkTime: (kind: 'shift' | 'week', id: string, restore: boolean, reason: string) => call<{ message: string }>(`/office-api/working-hours/${kind}/${id}/archive`, { method: 'POST', body: JSON.stringify({ restore, reason }) }),
  clockDevices: (query: string, signal?: AbortSignal) => call<ClockDevicesData>(`/office-api/clock-devices${query ? `?${query}` : ''}`, { signal }),
  clockScans: (query: string, signal?: AbortSignal) => call<ClockScanList>(`/office-api/clock-devices/scans?${query}`, { signal }),
  saveClockDevice: (id: string | null, body: Record<string, unknown>) => call<{ id: string; message: string }>(`/office-api/clock-devices${id ? `/${id}` : ''}`, { method: 'POST', body: JSON.stringify(body) }),
  /** new_address · test · fetch · archive (with a reason) · restore */
  clockDeviceAction: (id: string, action: string, reason?: string) => call<{ message: string }>(`/office-api/clock-devices/${id}/action`, { method: 'POST', body: JSON.stringify({ action, reason: reason ?? null }) }),
  linkClockNumber: (employee: string, number: string) => call<{ message: string }>('/office-api/clock-devices/link', { method: 'POST', body: JSON.stringify({ employee, number }) }),
  /** A file of scans: preview first (what would come in), then bring it in. Columns chosen by hand when the file uses its own names. */
  clockFile: async (file: File, branch: string, preview: boolean, columns: Record<string, string>) => {
    const body = new FormData()
    body.append('file', file)
    body.append('branch_id', branch)
    body.append('preview', preview ? '1' : '0')
    for (const [k, v] of Object.entries(columns)) if (v) body.append(k, v)
    const res = await send('/office-api/clock-devices/import', { method: 'POST', body, credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrf() } })
    const j = await res.json().catch(() => ({}))
    if (!res.ok) throw Object.assign(new ApiError(j.detail ?? j.message ?? `Error ${res.status}`, res.status, j.error ?? 'error'), { headings: (j.headings ?? []) as string[] })
    return j as ClockFileLook & { message?: string }
  },
  saveHoliday: (body: Record<string, unknown>) => call<{ message: string }>('/office-api/working-hours/holidays', { method: 'POST', body: JSON.stringify(body) }),
  saveWorkRules: (body: Record<string, unknown>) => call<{ message: string }>('/office-api/working-hours/rules', { method: 'POST', body: JSON.stringify(body) }),
  payrollDeductions: (id: string, decisions: { employee: string; kind: string; decision: 'accepted' | 'removed' }[]) =>
    call<{ message: string; run: PayrollDetail }>(`/office-api/payroll/${id}/deductions`, { method: 'POST', body: JSON.stringify({ decisions }) }),
  leave: (query: string, signal?: AbortSignal) => call<LeaveList>(`/office-api/leave?${query}`, { signal }),
  leaveForm: (mine: boolean) => call<{ types: Option[]; employees: Option[] }>(`/office-api/leave/form${mine ? '?mine=1' : ''}`),
  leaveAction: (id: string, action: 'approve' | 'refuse' | 'cancel', body: Record<string, unknown> = {}) =>
    call<{ message: string }>(`/office-api/leave/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  /** Request leave (a form, for the document): for someone (HR), or for yourself with mine. */
  requestLeave: async (body: FormData) => {
    const res = await send('/office-api/leave', { method: 'POST', body, credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrf() } })
    const j = await res.json().catch(() => ({}))
    if (!res.ok) throw new ApiError(j.detail ?? j.message ?? `Error ${res.status}`, res.status, j.error ?? 'error')
    return j as { id: string; message: string }
  },
  payrollRuns: (query: string, signal?: AbortSignal) => call<PayrollList>(`/office-api/payroll?${query}`, { signal }),
  preparePayroll: (body: Record<string, unknown>) => call<{ id: string; message: string }>('/office-api/payroll', { method: 'POST', body: JSON.stringify(body) }),
  payrollRun: (id: string, query = '') => call<PayrollDetail>(`/office-api/payroll/${id}?${query}`),
  payrollAction: (id: string, action: 'recalculate' | 'approve' | 'pay', body: Record<string, unknown> = {}) =>
    call<{ message: string; run: PayrollDetail }>(`/office-api/payroll/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  loans: (query: string, signal?: AbortSignal) => call<LoanList>(`/office-api/loans?${query}`, { signal }),
  issueLoan: (body: Record<string, unknown>) => call<{ id: string; message: string }>('/office-api/loans', { method: 'POST', body: JSON.stringify(body) }),
  myHr: () => call<MyHrData>('/office-api/my-hr'),
  myPayslipPassword: (password: string, password_confirmation: string) =>
    call<{ message: string }>('/office-api/my-hr/payslip-password', { method: 'POST', body: JSON.stringify({ password, password_confirmation }) }),
  sendPayslips: (id: string, payslips: string[]) =>
    call<{ message: string; skipped: { name: string; why: string }[] }>(`/office-api/payroll/${id}/send`, { method: 'POST', body: JSON.stringify({ payslips }) }),
  payslipSends: (id: string) => call<PayslipSends>(`/office-api/payroll/${id}/sends`),
  systemHealth: () => call<HealthData>('/office-api/system/health'),
  backups: () => call<BackupsData>('/office-api/system/backups'),
  backupAction: (action: 'run' | 'verify') => call<{ message: string; good: boolean; backups: BackupsData }>('/office-api/system/backups', { method: 'POST', body: JSON.stringify({ action }) }),
  saveDestination: (id: string | null, body: Record<string, unknown>) =>
    call<{ message: string; backups: BackupsData }>(id ? `/office-api/system/backups/destinations/${id}` : '/office-api/system/backups/destinations', { method: 'POST', body: JSON.stringify(body) }),
  licence: () => call<LicenceData>('/office-api/system/licence'),
  licenceAction: (action: 'activate' | 'checkin', key = '') => call<{ message: string; good: boolean; licence: LicenceData }>('/office-api/system/licence', { method: 'POST', body: JSON.stringify({ action, key }) }),
  auditLog: (query: string, signal?: AbortSignal) => call<AuditList>(`/office-api/system/audit?${query}`, { signal }),
  auditEntry: (id: string) => call<AuditEntry>(`/office-api/system/audit/${id}`),
  verifyAudit: () => call<{ good: boolean; message: string }>('/office-api/system/audit/verify', { method: 'POST' }),
  supportConsole: (query: string, signal?: AbortSignal) => call<SupportConsoleList>(`/office-api/support-console?${query}`, { signal }),
  supportConsoleShow: (id: string) => call<SupportConsoleDetail>(`/office-api/support-console/${id}`),
  problemReports: (query: string, signal?: AbortSignal) => call<ProblemReportList>(`/office-api/system/problem-reports?${query}`, { signal }),
  problemReportAction: (id: string, action: 'close' | 'resend', resolution = '') =>
    call<{ message: string; good: boolean; report: ProblemReport }>(`/office-api/system/problem-reports/${id}/action`, { method: 'POST', body: JSON.stringify({ action, resolution }) }),
  integrations: () => call<IntegrationsData>('/office-api/system/integrations'),
  apiClients: () => call<ApiClientsData>('/office-api/system/api-clients'),
  createApiClient: (body: Record<string, unknown>) => call<{ message: string; secret: ShownOnce; clients: ApiClientsData }>('/office-api/system/api-clients', { method: 'POST', body: JSON.stringify(body) }),
  apiClientAction: (id: string, action: 'key' | 'webhook' | 'revoke', body: Record<string, unknown> = {}) =>
    call<{ message: string; secret?: ShownOnce; clients: ApiClientsData }>(`/office-api/system/api-clients/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  momoCharges: (query: string, signal?: AbortSignal) => call<MomoData>(`/office-api/system/momo?${query}`, { signal }),
  saveMomoGateway: (body: Record<string, unknown>) => call<{ message: string }>('/office-api/system/momo/gateway', { method: 'POST', body: JSON.stringify(body) }),
  supportAccess: () => call<SupportAccessData>('/office-api/system/support-access'),
  grantSupport: (body: Record<string, unknown>) => call<{ message: string; support: SupportAccessData }>('/office-api/system/support-access', { method: 'POST', body: JSON.stringify(body) }),
  revokeSupport: (id: string) => call<{ message: string; support: SupportAccessData }>(`/office-api/system/support-access/${id}/revoke`, { method: 'POST' }),
  syncCenter: () => call<SyncData>('/office-api/system/sync'),

  crmLeads: (query: string, signal?: AbortSignal) => call<CrmLeadList>(`/office-api/crm/leads?${query}`, { signal }),
  crmLead: (id: string | null) => call<CrmLeadDetail>(id ? `/office-api/crm/leads/${id}` : '/office-api/crm/leads/form'),
  saveCrmLead: (id: string | null, body: Record<string, unknown>) => call<{ id: string; message: string }>(id ? `/office-api/crm/leads/${id}` : '/office-api/crm/leads', { method: 'POST', body: JSON.stringify(body) }),
  crmLeadAction: (id: string, action: 'convert' | 'lose', body: Record<string, unknown> = {}) =>
    call<{ message: string; open?: string }>(`/office-api/crm/leads/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  crmDeals: (query: string, signal?: AbortSignal) => call<CrmDealList>(`/office-api/crm/deals?${query}`, { signal }),
  crmDeal: (id: string | null, query = '') => call<CrmDealDetail>(id ? `/office-api/crm/deals/${id}` : `/office-api/crm/deals/form${query ? `?${query}` : ''}`),
  crmContacts: (kind: 'customer' | 'lead') => (q: string, signal?: AbortSignal) =>
    call<{ results: { id: string; label: string; detail?: string }[] }>(`/office-api/crm/contacts?kind=${kind}&q=${encodeURIComponent(q)}`, { signal }),
  saveCrmDeal: (id: string | null, body: Record<string, unknown>) => call<{ id: string; message: string }>(id ? `/office-api/crm/deals/${id}` : '/office-api/crm/deals', { method: 'POST', body: JSON.stringify(body) }),
  crmDealAction: (id: string, action: 'quote' | 'win' | 'lose' | 'reopen' | 'move', body: Record<string, unknown> = {}) =>
    call<{ message: string; open?: string; deal?: CrmDealDetail }>(`/office-api/crm/deals/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  crmPipeline: (mine: boolean) => call<CrmPipelineData>(`/office-api/crm/pipeline${mine ? '?mine=1' : ''}`),
  crmFollowUps: (query: string, signal?: AbortSignal) => call<CrmFollowUpList>(`/office-api/crm/follow-ups?${query}`, { signal }),
  crmActivity: (body: Record<string, unknown>) => call<{ id: string; message: string }>('/office-api/crm/activities', { method: 'POST', body: JSON.stringify(body) }),
  crmActivityAction: (id: string, action: 'done' | 'move', body: Record<string, unknown> = {}) =>
    call<{ message: string }>(`/office-api/crm/activities/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  crmCampaigns: () => call<CrmCampaignList>('/office-api/crm/campaigns'),
  crmCampaign: (id: string | null) => call<CrmCampaignForm>(id ? `/office-api/crm/campaigns/${id}` : '/office-api/crm/campaigns/form'),
  crmReach: (body: Record<string, unknown>) => call<{ reach: string }>('/office-api/crm/campaigns/reach', { method: 'POST', body: JSON.stringify(body) }),
  saveCrmCampaign: (id: string | null, body: Record<string, unknown>) => call<{ id: string; message: string }>(id ? `/office-api/crm/campaigns/${id}` : '/office-api/crm/campaigns', { method: 'POST', body: JSON.stringify(body) }),
  crmCampaignAction: (id: string, action: 'send' | 'cancel' | 'copy') =>
    call<{ message: string; open?: string; campaigns?: CrmCampaignList }>(`/office-api/crm/campaigns/${id}/action`, { method: 'POST', body: JSON.stringify({ action }) }),
  crmStages: (query: string, signal?: AbortSignal) => call<CrmStageList>(`/office-api/crm/stages?${query}`, { signal }),
  saveCrmStage: (id: string | null, body: Record<string, unknown>) => call<{ id: string; message: string }>(id ? `/office-api/crm/stages/${id}` : '/office-api/crm/stages', { method: 'POST', body: JSON.stringify(body) }),
  archiveCrmStage: (id: string, restore: boolean, reason: string) =>
    call<{ message: string }>(`/office-api/crm/stages/${id}/archive`, { method: 'POST', body: JSON.stringify({ restore, reason: restore ? null : reason }) }),
  logBoard: (query: string, signal?: AbortSignal) => call<LogBoard>(`/office-api/logistics/board?${query}`, { signal }),
  logJobs: (query: string, signal?: AbortSignal) => call<LogJobList>(`/office-api/logistics/jobs?${query}`, { signal }),
  logJob: (id: string) => call<LogJobDetail>(`/office-api/logistics/jobs/${id}`),
  logNotes: (q: string, signal?: AbortSignal) => call<{ results: { id: string; label: string; detail?: string }[] }>(`/office-api/logistics/notes?q=${encodeURIComponent(q)}`, { signal }),
  logCode: (id: string) => call<{ code: string }>(`/office-api/logistics/jobs/${id}/action`, { method: 'POST', body: JSON.stringify({ action: 'code' }) }),
  saveLogJob: (body: Record<string, unknown>) => call<{ id: string; message: string }>('/office-api/logistics/jobs', { method: 'POST', body: JSON.stringify(body) }),
  logJobAction: (id: string, action: 'deliver' | 'fail' | 'retry' | 'cancel', body: Record<string, unknown> = {}) =>
    call<{ message: string }>(`/office-api/logistics/jobs/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  logRuns: (query: string, signal?: AbortSignal) => call<LogRunList>(`/office-api/logistics/runs?${query}`, { signal }),
  saveLogRun: (id: string | null, body: Record<string, unknown>) => call<{ id: string; message: string }>(`/office-api/logistics/runs${id ? `/${id}` : ''}`, { method: 'POST', body: JSON.stringify(body) }),
  logRunAction: (id: string, action: 'start' | 'cancel' | 'settle', body: Record<string, unknown> = {}) =>
    call<{ message: string }>(`/office-api/logistics/runs/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  logRoute: (ids: string[]) => call<{ ids: string[]; known: number }>('/office-api/logistics/route', { method: 'POST', body: JSON.stringify({ job_ids: ids }) }),
  logVehicles: (query: string, signal?: AbortSignal) => call<LogVehicleList>(`/office-api/logistics/vehicles?${query}`, { signal }),
  logVehicle: (id: string, query: string) => call<LogVehicleDetail>(`/office-api/logistics/vehicles/${id}?${query}`),
  saveLogVehicle: (id: string | null, body: LogVehicleValues) => call<{ id: string; message: string }>(`/office-api/logistics/vehicles${id ? `/${id}` : ''}`, { method: 'POST', body: JSON.stringify(body) }),
  saveLogPaper: (vehicle: string, id: string | null, body: Record<string, string>) => call<{ message: string }>(`/office-api/logistics/vehicles/${vehicle}/papers${id ? `/${id}` : ''}`, { method: 'POST', body: JSON.stringify(body) }),
  saveLogFuel: (vehicle: string, body: Record<string, unknown>) => call<{ message: string }>(`/office-api/logistics/vehicles/${vehicle}/fuel`, { method: 'POST', body: JSON.stringify(body) }),
  logCouriers: (query: string, signal?: AbortSignal) => call<LogCourierList>(`/office-api/logistics/couriers?${query}`, { signal }),
  logSuppliers: (q: string, signal?: AbortSignal) => call<{ results: { id: string; label: string }[] }>(`/office-api/logistics/couriers/suppliers?q=${encodeURIComponent(q)}`, { signal }),
  saveLogCourier: (id: string | null, body: LogCourierValues) => call<{ id: string; message: string }>(`/office-api/logistics/couriers${id ? `/${id}` : ''}`, { method: 'POST', body: JSON.stringify(body) }),
  logArchive: (what: 'vehicles' | 'couriers', id: string, restore: boolean, reason: string) =>
    call<{ message: string }>(`/office-api/logistics/${what}/${id}/archive`, { method: 'POST', body: JSON.stringify({ restore, reason: restore ? null : reason }) }),
  logZones: (query: string, signal?: AbortSignal) => call<LogZoneList>(`/office-api/logistics/zones?${query}`, { signal }),
  saveLogZone: (id: string | null, body: LogZoneList['rows'][number]['values']) => call<{ id: string; message: string }>(`/office-api/logistics/zones${id ? `/${id}` : ''}`, { method: 'POST', body: JSON.stringify(body) }),
  saveLogSlot: (id: string | null, body: LogSlotValues) => call<{ id: string; message: string }>(`/office-api/logistics/slots${id ? `/${id}` : ''}`, { method: 'POST', body: JSON.stringify(body) }),
  logZoneArchive: (id: string, restore: boolean, reason: string) =>
    call<{ message: string }>(`/office-api/logistics/zones/${id}/archive`, { method: 'POST', body: JSON.stringify({ restore, reason: restore ? null : reason }) }),
  tradeAccounts: (query: string, signal?: AbortSignal) => call<TradeAccountList>(`/office-api/wholesale/accounts?${query}`, { signal }),
  tradeCustomers: (q: string, signal?: AbortSignal) => call<{ results: CustomerOption[] }>(`/office-api/wholesale/customers?q=${encodeURIComponent(q)}`, { signal }),
  tradeProducts: (q: string, signal?: AbortSignal) => call<{ results: Option[] }>(`/office-api/wholesale/products?q=${encodeURIComponent(q)}`, { signal }),
  saveTradeAccount: (body: TradeAccountValues) => call<{ id: string; message: string }>('/office-api/wholesale/accounts', { method: 'POST', body: JSON.stringify(body) }),
  picking: (query: string, signal?: AbortSignal) => call<PickingPageData>(`/office-api/wholesale/picking?${query}`, { signal }),
  makePickList: (store: string, orders: string[], note: string) => call<{ id: string; message: string }>('/office-api/wholesale/pick-lists', { method: 'POST', body: JSON.stringify({ store, orders, note }) }),
  pickList: (id: string) => call<PickListDetail>(`/office-api/wholesale/pick-lists/${id}`),
  pickListAction: (id: string, action: 'picked' | 'pack' | 'dispatch' | 'cancel', body: Record<string, unknown> = {}) =>
    call<{ message: string; list: PickListDetail }>(`/office-api/wholesale/pick-lists/${id}`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  backorders: (query: string, signal?: AbortSignal) => call<BackorderList>(`/office-api/wholesale/backorders?${query}`, { signal }),
  tradeTerms: (query: string, signal?: AbortSignal) => call<TradeTermsList>(`/office-api/wholesale/terms?${query}`, { signal }),
  saveTradeTier: (id: string | null, body: TradeTierValues) => call<{ id: string; message: string }>(`/office-api/wholesale/tiers${id ? `/${id}` : ''}`, { method: 'POST', body: JSON.stringify(body) }),
  saveTradeDeal: (id: string | null, { products, ...v }: TradeDealValues) =>
    call<{ id: string; message: string }>(`/office-api/wholesale/deals${id ? `/${id}` : ''}`, { method: 'POST', body: JSON.stringify({ ...v, product_ids: products.map((p) => p.id) }) }),
  rebates: (query: string, signal?: AbortSignal) => call<RebateList>(`/office-api/wholesale/rebates?${query}`, { signal }),
  rebateSchemes: (query: string, signal?: AbortSignal) => call<RebateSchemeList>(`/office-api/wholesale/rebate-schemes?${query}`, { signal }),
  saveRebateScheme: (id: string | null, { products, ...v }: RebateSchemeValues) =>
    call<{ id: string; message: string }>(`/office-api/wholesale/rebate-schemes${id ? `/${id}` : ''}`, { method: 'POST', body: JSON.stringify({ ...v, product_ids: products.map((p) => p.id) }) }),
  workOutRebates: (id: string, period: string) => call<{ message: string }>(`/office-api/wholesale/rebate-schemes/${id}/work-out`, { method: 'POST', body: JSON.stringify({ period }) }),
  rebateAction: (id: string, body: { action: 'issue' | 'cancel'; payout?: string; method?: string; provider?: string; reference?: string; reason?: string }) =>
    call<{ message: string }>(`/office-api/wholesale/rebates/${id}`, { method: 'POST', body: JSON.stringify(body) }),
  rebateSchemeArchive: (id: string, restore: boolean, reason: string) =>
    call<{ message: string }>(`/office-api/wholesale/rebate-schemes/${id}/archive`, { method: 'POST', body: JSON.stringify({ restore, reason: restore ? null : reason }) }),
  tradePortal: (accountId: string) => call<TradePortalInfo>(`/office-api/wholesale/accounts/${accountId}/portal`),
  saveTradePortal: (accountId: string, warehouseId: string) =>
    call<{ message: string }>(`/office-api/wholesale/accounts/${accountId}/portal`, { method: 'POST', body: JSON.stringify({ warehouse_id: warehouseId || null }) }),
  saveTradePortalPerson: (accountId: string, personId: string | null, body: { name: string; phone: string; email: string; invite: boolean }) =>
    call<{ id: string; message: string }>(`/office-api/wholesale/accounts/${accountId}/people${personId ? `/${personId}` : ''}`, { method: 'POST', body: JSON.stringify(body) }),
  tradePortalPersonAction: (accountId: string, personId: string, action: 'invite' | 'remove') =>
    call<{ message: string }>(`/office-api/wholesale/accounts/${accountId}/people/${personId}/${action}`, { method: 'POST' }),
  sendStatements: (period: string, accountId: string | null) =>
    call<{ message: string }>('/office-api/wholesale/statements', { method: 'POST', body: JSON.stringify({ period, account_id: accountId }) }),
  tradeArchive: (what: 'accounts' | 'tiers' | 'deals', id: string, restore: boolean, reason: string) =>
    call<{ message: string }>(`/office-api/wholesale/${what}/${id}/archive`, { method: 'POST', body: JSON.stringify({ restore, reason: restore ? null : reason }) }),
  vans: (query: string, signal?: AbortSignal) => call<VanList>(`/office-api/distribution/vans?${query}`, { signal }),
  saveVan: (id: string | null, body: Record<string, unknown>) =>
    call<{ id: string; message: string }>(`/office-api/distribution/vans${id ? `/${id}` : ''}`, { method: 'POST', body: JSON.stringify(body) }),
  vanAction: (id: string, action: 'load' | 'unload' | 'settle', body: Record<string, unknown> = {}) =>
    call<{ message: string; open?: string }>(`/office-api/distribution/vans/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  distUnits: (q: string, signal?: AbortSignal) => call<{ results: UnitOption[] }>(`/office-api/distribution/units?q=${encodeURIComponent(q)}`, { signal }),
  settlements: (query: string, signal?: AbortSignal) => call<SettlementList>(`/office-api/distribution/settlements?${query}`, { signal }),
  settlement: (id: string) => call<SettlementDetail>(`/office-api/distribution/settlements/${id}`),
  settlementAction: (id: string, action: 'count' | 'submit' | 'post' | 'cancel', body: Record<string, unknown> = {}) =>
    call<{ message: string }>(`/office-api/distribution/settlements/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  salesRoutes: (query: string, signal?: AbortSignal) => call<RouteList>(`/office-api/distribution/routes?${query}`, { signal }),
  routeCustomers: (q: string, signal?: AbortSignal) => call<{ results: { id: string; label: string; detail?: string }[] }>(`/office-api/distribution/customers?q=${encodeURIComponent(q)}`, { signal }),
  saveRoute: (id: string | null, body: Record<string, unknown>) =>
    call<{ id: string; message: string }>(`/office-api/distribution/routes${id ? `/${id}` : ''}`, { method: 'POST', body: JSON.stringify(body) }),
  distArchive: (kind: 'van' | 'route', id: string, restore: boolean, reason: string) =>
    call<{ message: string }>('/office-api/distribution/archive', { method: 'POST', body: JSON.stringify({ kind, id, restore, reason: restore ? null : reason }) }),
  visits: (query: string, signal?: AbortSignal) => call<VisitList>(`/office-api/distribution/visits?${query}`, { signal }),
  repTargets: (_query = '', signal?: AbortSignal) => call<TargetList>('/office-api/distribution/targets', { signal }),
  saveRepTarget: (body: TargetValues) => call<{ message: string }>('/office-api/distribution/targets', { method: 'POST', body: JSON.stringify(body) }),
  repPerformance: (query: string, signal?: AbortSignal) => call<RepPerformance>(`/office-api/distribution/performance?${query}`, { signal }),
  mfgOrders: (query: string, signal?: AbortSignal) => call<MfgOrderList>(`/office-api/manufacturing/orders?${query}`, { signal }),
  mfgOrderForm: (product = '') => call<MfgOrderForm>(`/office-api/manufacturing/orders/form${product ? `?product=${encodeURIComponent(product)}` : ''}`),
  mfgCustomerOrders: (q: string, signal?: AbortSignal) => call<{ results: { id: string; label: string }[] }>(`/office-api/manufacturing/customer-orders?q=${encodeURIComponent(q)}`, { signal }),
  newMfgOrder: (body: Record<string, unknown>) => call<{ id: string; message: string }>('/office-api/manufacturing/orders', { method: 'POST', body: JSON.stringify(body) }),
  mfgOrder: (id: string) => call<MfgOrderDetail>(`/office-api/manufacturing/orders/${id}`),
  mfgOrderAction: (id: string, action: 'release' | 'output' | 'inspect' | 'issue' | 'return' | 'time' | 'finish' | 'cancel', body: Record<string, unknown> = {}) =>
    call<{ message: string }>(`/office-api/manufacturing/orders/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  boms: (query: string, signal?: AbortSignal) => call<BomList>(`/office-api/manufacturing/boms?${query}`, { signal }),
  bom: (id: string) => call<BomDetail>(`/office-api/manufacturing/boms/${id}`),
  bomForm: (id: string | null) => call<BomForm>(id ? `/office-api/manufacturing/boms/${id}/form` : '/office-api/manufacturing/boms/form'),
  mfgProducts: (q: string, signal?: AbortSignal) => call<{ results: { id: string; label: string }[] }>(`/office-api/manufacturing/products?q=${encodeURIComponent(q)}`, { signal }),
  mfgUnits: (q: string, signal?: AbortSignal) => call<{ results: UnitOption[] }>(`/office-api/manufacturing/units?q=${encodeURIComponent(q)}`, { signal }),
  saveBom: (id: string | null, body: Record<string, unknown>) =>
    call<{ id: string; message: string }>(`/office-api/manufacturing/boms${id ? `/${id}` : ''}`, { method: 'POST', body: JSON.stringify(body) }),
  bomAction: (id: string, action: 'activate' | 'revise' | 'make' | 'archive', body: Record<string, unknown> = {}) =>
    call<{ message: string; open?: string }>(`/office-api/manufacturing/boms/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  mfgPlan: (query: string, signal?: AbortSignal) => call<MfgPlan>(`/office-api/manufacturing/planning?${query}`, { signal }),
  raiseMfgOrders: (warehouse: string, product: string | null) =>
    call<{ message: string }>('/office-api/manufacturing/planning', { method: 'POST', body: JSON.stringify({ warehouse, product_id: product }) }),
  workCentres: (query: string, signal?: AbortSignal) => call<WorkCentreList>(`/office-api/manufacturing/centres?${query}`, { signal }),
  saveWorkCentre: (id: string | null, body: WorkCentreValues) =>
    call<{ id: string; message: string }>(`/office-api/manufacturing/centres${id ? `/${id}` : ''}`, { method: 'POST', body: JSON.stringify(body) }),
  workCentreArchive: (id: string, restore: boolean, reason: string) =>
    call<{ message: string }>(`/office-api/manufacturing/centres/${id}/archive`, { method: 'POST', body: JSON.stringify({ restore, reason: restore ? null : reason }) }),
  styles: (query: string, signal?: AbortSignal) => call<StyleList>(`/office-api/fashion/styles?${query}`, { signal }),
  style: (id: string) => call<StyleDetail>(`/office-api/fashion/styles/${id}`),
  styleForm: (id: string | null) => call<StyleForm>(id ? `/office-api/fashion/styles/${id}/form` : '/office-api/fashion/styles/form'),
  saveStyle: (id: string | null, body: StyleValues) =>
    call<{ id: string; message: string }>(`/office-api/fashion/styles${id ? `/${id}` : ''}`, { method: 'POST', body: JSON.stringify(body) }),
  styleAction: (id: string, action: 'generate' | 'price', body: Record<string, unknown> = {}) =>
    call<{ message: string }>(`/office-api/fashion/styles/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  styleArchive: (id: string, restore: boolean, reason: string) =>
    call<{ message: string }>(`/office-api/fashion/styles/${id}/archive`, { method: 'POST', body: JSON.stringify({ restore, reason: restore ? null : reason }) }),
  alterations: (query: string, signal?: AbortSignal) => call<AlterationList>(`/office-api/fashion/alterations?${query}`, { signal }),
  newAlteration: (body: Record<string, unknown>) => call<{ id: string; message: string }>('/office-api/fashion/alterations', { method: 'POST', body: JSON.stringify(body) }),
  alterationAction: (id: string, action: 'progress' | 'hand_over', body: Record<string, unknown> = {}) =>
    call<{ message: string }>(`/office-api/fashion/alterations/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  sellThrough: (query: string, signal?: AbortSignal) => call<SellThrough>(`/office-api/fashion/report?${query}`, { signal }),
  settleConsignor: (body: { consignor_id: string; branch_id: string; to: string; statement_no: string }) =>
    call<{ message: string; open?: string }>('/office-api/fashion/report/settle', { method: 'POST', body: JSON.stringify(body) }),
  repairs: (query: string, signal?: AbortSignal) => call<RepairList>(`/office-api/electronics/repairs?${query}`, { signal }),
  newRepair: (body: Record<string, unknown>) => call<{ id: string; message: string }>('/office-api/electronics/repairs', { method: 'POST', body: JSON.stringify(body) }),
  repair: (id: string) => call<RepairDetail>(`/office-api/electronics/repairs/${id}`),
  repairAction: (id: string, action: 'progress' | 'lines' | 'hand_over', body: Record<string, unknown> = {}) =>
    call<{ message: string }>(`/office-api/electronics/repairs/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  repairUnits: (q: string, signal?: AbortSignal) => call<{ results: UnitOption[] }>(`/office-api/electronics/units?q=${encodeURIComponent(q)}`, { signal }),
  repairSuppliers: (q: string, signal?: AbortSignal) => call<{ results: { id: string; label: string }[] }>(`/office-api/electronics/suppliers?q=${encodeURIComponent(q)}`, { signal }),
  serials: (query: string, signal?: AbortSignal) => call<SerialList>(`/office-api/electronics/serials?${query}`, { signal }),
  serial: (id: string) => call<SerialDetail>(`/office-api/electronics/serials/${id}`),
  serialProducts: (q: string, signal?: AbortSignal) => call<{ results: { id: string; label: string }[] }>(`/office-api/electronics/serial-products?q=${encodeURIComponent(q)}`, { signal }),
  registerSerials: (body: { warehouse_id: string; product_id: string; serials: string[] }) =>
    call<{ message: string }>('/office-api/electronics/serials/register', { method: 'POST', body: JSON.stringify(body) }),
  onlineOrders: (query: string, signal?: AbortSignal) => call<OnlineOrderList>(`/office-api/online/orders?${query}`, { signal }),
  onlineOrder: (id: string) => call<OnlineOrderDetail>(`/office-api/online/orders/${id}`),
  onlineOrderAction: (id: string, action: 'accept' | 'ready' | 'fulfil' | 'cancel', body: Record<string, unknown> = {}) =>
    call<{ message: string }>(`/office-api/online/orders/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  channels: (query: string, signal?: AbortSignal) => call<ChannelList>(`/office-api/online/channels?${query}`, { signal }),
  channel: (id: string | null) => call<ChannelDetail>(id ? `/office-api/online/channels/${id}` : '/office-api/online/channels/form'),
  saveChannel: (id: string | null, body: Record<string, unknown>) =>
    call<{ id: string; message: string }>(`/office-api/online/channels${id ? `/${id}` : ''}`, { method: 'POST', body: JSON.stringify(body) }),
  channelAction: (id: string, action: 'activate' | 'pause' | 'reconcile' | 'retry', body: Record<string, unknown> = {}) =>
    call<{ message: string; details?: string[] }>(`/office-api/online/channels/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  archiveChannel: (id: string, restore: boolean, reason: string) =>
    call<{ message: string }>(`/office-api/online/channels/${id}/archive`, { method: 'POST', body: JSON.stringify({ restore, reason: restore ? null : reason }) }),
  whatsappOrders: (query: string, signal?: AbortSignal) => call<WhatsappList>(`/office-api/online/whatsapp?${query}`, { signal }),
  whatsappOrder: (id: string) => call<WhatsappDetail>(`/office-api/online/whatsapp/${id}`),
  whatsappAction: (id: string, action: 'make_order' | 'reply' | 'decline' | 'ticket', body: Record<string, unknown> = {}) =>
    call<{ message: string; open?: string }>(`/office-api/online/whatsapp/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  whatsappUnits: (q: string, signal?: AbortSignal) => call<{ results: UnitOption[] }>(`/office-api/online/whatsapp/units?q=${encodeURIComponent(q)}`, { signal }),
  sensors: (query: string, signal?: AbortSignal) => call<SensorList>(`/office-api/sensors?${query}`, { signal }),
  sensor: (id: string | null) => call<SensorDetail>(id ? `/office-api/sensors/${id}` : '/office-api/sensors/form'),
  saveSensor: (id: string | null, body: Record<string, unknown>) =>
    call<{ id: string; message: string }>(`/office-api/sensors${id ? `/${id}` : ''}`, { method: 'POST', body: JSON.stringify(body) }),
  sensorAction: (id: string, action: 'check' | 'new_address', body: Record<string, unknown> = {}) =>
    call<{ message: string }>(`/office-api/sensors/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  sensorAddress: (id: string) => call<{ url: string }>(`/office-api/sensors/${id}/address`),
  archiveSensor: (id: string, restore: boolean, reason: string) =>
    call<{ message: string }>(`/office-api/sensors/${id}/archive`, { method: 'POST', body: JSON.stringify({ restore, reason: restore ? null : reason }) }),
  sensorAlarms: (query: string, signal?: AbortSignal) => call<AlarmList>(`/office-api/sensors/alarms?${query}`, { signal }),
  acknowledgeAlarm: (id: string, action: string, notes: string) => call<{ message: string }>(`/office-api/sensors/alarms/${id}`, { method: 'POST', body: JSON.stringify({ action, notes }) }),
  temperatureLog: (query: string, signal?: AbortSignal) => call<TemperatureLogData>(`/office-api/sensors/log?${query}`, { signal }),
  sensorClouds: (_query = '', signal?: AbortSignal) => call<CloudList>('/office-api/sensors/clouds', { signal }),
  saveCloud: (id: string | null, body: CloudValues) =>
    call<{ id: string; message: string }>(`/office-api/sensors/clouds${id ? `/${id}` : ''}`, { method: 'POST', body: JSON.stringify(body) }),
  readCloud: (id: string) => call<{ message: string }>(`/office-api/sensors/clouds/${id}/read`, { method: 'POST' }),
  equipment: (query: string, signal?: AbortSignal) => call<EquipmentList>(`/office-api/maintenance/equipment?${query}`, { signal }),
  asset: (id: string | null) => call<EquipmentDetail>(id ? `/office-api/maintenance/equipment/${id}` : '/office-api/maintenance/equipment/form'),
  saveAsset: (id: string | null, body: Record<string, unknown>) =>
    call<{ id: string; message: string }>(`/office-api/maintenance/equipment${id ? `/${id}` : ''}`, { method: 'POST', body: JSON.stringify(body) }),
  assetAction: (id: string, action: 'breakdown' | 'meter', body: Record<string, unknown>) =>
    call<{ message: string; open?: string }>(`/office-api/maintenance/equipment/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  archiveAsset: (id: string, restore: boolean, reason: string) =>
    call<{ message: string }>(`/office-api/maintenance/equipment/${id}/archive`, { method: 'POST', body: JSON.stringify({ restore, reason: restore ? null : reason }) }),
  saveMaintPlan: (asset: string, id: string | null, body: Record<string, unknown>) =>
    call<{ id: string; message: string }>(`/office-api/maintenance/equipment/${asset}/plans${id ? `/${id}` : ''}`, { method: 'POST', body: JSON.stringify(body) }),
  maintCustomers: (q: string, signal?: AbortSignal) => call<{ results: { id: string; label: string; detail?: string }[] }>(`/office-api/maintenance/customers?q=${encodeURIComponent(q)}`, { signal }),
  maintUnits: (q: string, signal?: AbortSignal) => call<{ results: UnitOption[] }>(`/office-api/maintenance/units?q=${encodeURIComponent(q)}`, { signal }),
  maintServices: (q: string, signal?: AbortSignal) => call<{ results: { id: string; label: string; detail?: string }[] }>(`/office-api/maintenance/services?q=${encodeURIComponent(q)}`, { signal }),
  workOrders: (query: string, signal?: AbortSignal) => call<WorkOrderList>(`/office-api/maintenance/orders?${query}`, { signal }),
  workOrderForm: (asset = '') => call<WorkOrderForm>(`/office-api/maintenance/orders/form${asset ? `?asset=${encodeURIComponent(asset)}` : ''}`),
  openWorkOrder: (body: Record<string, unknown>) => call<{ id: string; message: string }>('/office-api/maintenance/orders', { method: 'POST', body: JSON.stringify(body) }),
  workOrder: (id: string) => call<WorkOrderDetail>(`/office-api/maintenance/orders/${id}`),
  workOrderAction: (id: string, action: 'start' | 'labour' | 'parts' | 'parts_back' | 'wait' | 'complete' | 'invoice' | 'cancel', body: Record<string, unknown> = {}) =>
    call<{ message: string; open?: string }>(`/office-api/maintenance/orders/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  restBookings: (query: string, signal?: AbortSignal) => call<BookingList>(`/office-api/restaurant/bookings?${query}`, { signal }),
  restBookingForm: (branch = '') => call<TableBookingForm>(`/office-api/restaurant/bookings/form${branch ? `?branch=${branch}` : ''}`),
  saveBooking: (id: string | null, body: Record<string, unknown>) =>
    call<{ id: string; message: string }>(`/office-api/restaurant/bookings${id ? `/${id}` : ''}`, { method: 'POST', body: JSON.stringify(body) }),
  bookingAction: (id: string, action: 'no_show' | 'cancel' | 'forfeit', reason = '') =>
    call<{ message: string }>(`/office-api/restaurant/bookings/${id}/action`, { method: 'POST', body: JSON.stringify({ action, reason }) }),
  restBills: (query: string, signal?: AbortSignal) => call<BillList>(`/office-api/restaurant/bills?${query}`, { signal }),
  restBill: (id: string) => call<BillDetail>(`/office-api/restaurant/bills/${id}`),
  restTables: (query: string, signal?: AbortSignal) => call<TableList>(`/office-api/restaurant/tables?${query}`, { signal }),
  saveTable: (id: string | null, body: Record<string, unknown>) =>
    call<{ id: string; message: string }>(`/office-api/restaurant/tables${id ? `/${id}` : ''}`, { method: 'POST', body: JSON.stringify(body) }),
  restStations: (query: string, signal?: AbortSignal) => call<StationList>(`/office-api/restaurant/stations?${query}`, { signal }),
  saveStation: (id: string | null, body: Record<string, unknown>) =>
    call<{ id: string; message: string }>(`/office-api/restaurant/stations${id ? `/${id}` : ''}`, { method: 'POST', body: JSON.stringify(body) }),
  restModifiers: (query: string, signal?: AbortSignal) => call<ModifierList>(`/office-api/restaurant/modifiers?${query}`, { signal }),
  modifierProducts: (q: string, signal?: AbortSignal) => call<{ results: { id: string; label: string }[] }>(`/office-api/restaurant/modifiers/products?q=${encodeURIComponent(q)}`, { signal }),
  saveModifier: (id: string | null, body: Record<string, unknown>) =>
    call<{ id: string; message: string }>(`/office-api/restaurant/modifiers${id ? `/${id}` : ''}`, { method: 'POST', body: JSON.stringify(body) }),
  restArchive: (kind: 'table' | 'station' | 'modifier', id: string, restore: boolean, reason: string) =>
    call<{ message: string }>('/office-api/restaurant/archive', { method: 'POST', body: JSON.stringify({ kind, id, restore, reason: restore ? null : reason }) }),
  tipsVoids: (query: string, signal?: AbortSignal) => call<TipsVoids>(`/office-api/restaurant/tips-voids?${query}`, { signal }),
  askBusiness: () => call<AskData>('/office-api/ask'),
  today: (yesterday: boolean) => call<TodayData>(`/office-api/today${yesterday ? '?yesterday=1' : ''}`),
  departments: (query: string, signal?: AbortSignal) => call<DepartmentList>(`/office-api/departments?${query}`, { signal }),
  saveDepartment: (id: string | null, name: string) =>
    call<{ id: string; message: string }>(`/office-api/departments${id ? `/${id}` : ''}`, { method: 'POST', body: JSON.stringify({ name }) }),
  departmentArchive: (id: string, restore: boolean, reason: string) =>
    call<{ message: string }>(`/office-api/departments/${id}/archive`, { method: 'POST', body: JSON.stringify({ restore, reason: restore ? null : reason }) }),
  bonuses: (month: string) => call<BonusData>(`/office-api/bonuses?month=${month}`),
  giveBonus: (body: BonusGive) => call<{ message: string }>('/office-api/bonuses', { method: 'POST', body: JSON.stringify(body) }),
  changeBonus: (id: string, amount: string) => call<{ message: string }>(`/office-api/bonuses/${id}`, { method: 'POST', body: JSON.stringify({ amount }) }),
  removeBonuses: (ids: string[]) => call<{ message: string }>('/office-api/bonuses/remove', { method: 'POST', body: JSON.stringify({ ids }) }),
  ownLists: (_: string, signal?: AbortSignal) => call<{ lists: OwnList[] }>('/office-api/own-lists', { signal }),
  saveOwnList: (list: string, body: OwnListSave) => call<{ message: string }>(`/office-api/own-lists/${list}`, { method: 'POST', body: JSON.stringify(body) }),
  showOwnList: (list: string, code: string, shown: boolean) => call<{ message: string }>(`/office-api/own-lists/${list}/show`, { method: 'POST', body: JSON.stringify({ code, shown }) }),
  payItems: (query: string, signal?: AbortSignal) => call<PayItemList>(`/office-api/pay-items?${query}`, { signal }),
  savePayItem: (id: string | null, body: PayItemSave) => call<{ id: string; message: string }>(`/office-api/pay-items${id ? `/${id}` : ''}`, { method: 'POST', body: JSON.stringify(body) }),
  payItemArchive: (id: string, restore: boolean, reason: string) =>
    call<{ message: string }>(`/office-api/pay-items/${id}/archive`, { method: 'POST', body: JSON.stringify({ restore, reason: restore ? null : reason }) }),
  payrollRules: (id = '') => call<PayrollRules>(`/office-api/payroll-rules${id ? `?id=${id}` : ''}`),
  addPayrollRules: (body: PayrollRuleValues & { id: string; from: string }) => call<{ message: string; id: string }>('/office-api/payroll-rules', { method: 'POST', body: JSON.stringify(body) }),
  verifyPayrollRules: (body: PayrollRuleValues & { id: string; from: string }) => call<{ message: string }>('/office-api/payroll-rules/verify', { method: 'POST', body: JSON.stringify(body) }),
  setupWizard: () => call<SetupWizardData>('/office-api/setup-wizard'),
  profile: () => call<ProfileData>('/office-api/profile'),
  saveProfile: (body: ProfileSave) => call<{ message: string }>('/office-api/profile', { method: 'POST', body: JSON.stringify(body) }),
  /** A new photo (sent as a form), or remove it. */
  profilePhoto: async (photo: File | null) => {
    const body = new FormData()
    if (photo) body.append('photo', photo)
    else body.append('remove', '1')
    const res = await send('/office-api/profile/photo', { method: 'POST', body, credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrf() } })
    const json = await res.json().catch(() => ({}))
    if (!res.ok) throw new ApiError(json.errors?.photo?.[0] ?? json.detail ?? json.message ?? 'The photo could not be saved.', res.status, json.error ?? 'error')
    return json as { message: string; photo: string | null }
  },
  twoFactorStart: () => call<{ token: string; qr: string; secret: string }>('/office-api/profile/two-factor/start', { method: 'POST', body: '{}' }),
  twoFactorConfirm: (body: { token: string; code: string; password: string }) =>
    call<{ message: string; recovery_codes: string[] }>('/office-api/profile/two-factor/confirm', { method: 'POST', body: JSON.stringify(body) }),
  twoFactorCodes: (body: { code: string; password: string }) =>
    call<{ message: string; recovery_codes: string[] }>('/office-api/profile/two-factor/recovery-codes', { method: 'POST', body: JSON.stringify(body) }),
  twoFactorOff: (body: { code?: string; recovery_code?: string; password: string }) =>
    call<{ message: string }>('/office-api/profile/two-factor/disable', { method: 'POST', body: JSON.stringify(body) }),
  passkeyOptions: (name: string) => call<{ options: unknown }>('/office-api/profile/passkeys/options', { method: 'POST', body: JSON.stringify({ name }) }),
  passkeyStore: (passkey: string) => call<{ message: string }>('/office-api/profile/passkeys', { method: 'POST', body: JSON.stringify({ passkey }) }),
  passkeyRemove: (id: string) => call<{ message: string }>(`/office-api/profile/passkeys/${id}/remove`, { method: 'POST', body: '{}' }),
  reconfirm: () => call<ReconfirmState>('/office-api/confirm-its-you'),
  reconfirmCode: (body: { code?: string; password?: string }) => call<{ confirmed: boolean; minutes: number }>('/office-api/confirm-its-you', { method: 'POST', body: JSON.stringify(body) }),
  reconfirmSend: () => call<{ sent_to: string }>('/office-api/confirm-its-you/send', { method: 'POST', body: '{}' }),
  reconfirmPasskeyOptions: () => call<{ options: unknown }>('/office-api/confirm-its-you/passkey/options', { method: 'POST', body: '{}' }),
  reconfirmPasskey: (answer: string) => call<{ confirmed: boolean; minutes: number }>('/office-api/confirm-its-you/passkey', { method: 'POST', body: JSON.stringify({ answer }) }),
  /** Finish setup: sent as a form (the values as JSON, the logo and icon as files). */
  finishSetup: async (values: SetupValues, logo: File | null, icon: File | null) => {
    const body = new FormData()
    body.append('data', JSON.stringify(values))
    if (logo) body.append('logo', logo)
    if (icon) body.append('icon', icon)
    const res = await send('/office-api/setup-wizard', { method: 'POST', body, credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrf() } })
    const json = await res.json().catch(() => ({}))
    if (!res.ok) throw new ApiError(json.detail ?? json.message ?? 'The company could not be set up. Try again.', res.status, json.error ?? 'error')
    return json as { message: string; open: string; brand_problem?: string }
  },
  askQuestion: (question: string, history: { role: 'user' | 'assistant'; content: string }[]) =>
    call<AskAnswer>('/office-api/ask', { method: 'POST', body: JSON.stringify({ question, history }) }),
  askQuick: (key: string) => call<AskAnswer>('/office-api/ask/quick', { method: 'POST', body: JSON.stringify({ key }) }),
  entryChecks: (query: string, signal?: AbortSignal) => call<EntryCheckList>(`/office-api/entry-checks?${query}`, { signal }),
  runEntryChecks: () => call<{ message: string }>('/office-api/entry-checks/run', { method: 'POST' }),
  reviewEntryCheck: (id: string, status: 'checked' | 'fine', note: string) => call<{ message: string }>(`/office-api/entry-checks/${id}`, { method: 'POST', body: JSON.stringify({ status, note }) }),
  explainEntryChecks: () => call<{ text: string; notice: string | null }>('/office-api/entry-checks/explain', { method: 'POST' }),
  entryCheckPeople: () => call<{ people: { id: string; name: string; on: boolean }[] }>('/office-api/entry-checks/people'),
  setEntryCheckPerson: (id: string, on: boolean) => call<{ message: string }>(`/office-api/entry-checks/people/${id}`, { method: 'POST', body: JSON.stringify({ on }) }),
  alerts: (query: string, signal?: AbortSignal) => call<AlertList>(`/office-api/alerts?${query}`, { signal }),
  handleAlert: (id: string, status: 'resolved' | 'dismissed', note: string) => call<{ message: string }>(`/office-api/alerts/${id}`, { method: 'POST', body: JSON.stringify({ status, note }) }),
  refreshAlerts: () => call<{ message: string }>('/office-api/alerts/refresh', { method: 'POST' }),
  aiUsage: (query: string, signal?: AbortSignal) => call<AiUsageList>(`/office-api/ai-usage?${query}`, { signal }),
  aiRequest: (id: string) => call<AiRequestDetail>(`/office-api/ai-usage/${id}`),
  tickets: (query: string, signal?: AbortSignal) => call<TicketList>(`/office-api/tickets?${query}`, { signal }),
  ticketForm: () => call<TicketForm>('/office-api/tickets/form'),
  ticketCustomers: (q: string, signal?: AbortSignal) => call<{ results: { id: string; label: string; detail?: string }[] }>(`/office-api/tickets/customers?q=${encodeURIComponent(q)}`, { signal }),
  openTicket: (body: Record<string, unknown>) => call<{ id: string; message: string }>('/office-api/tickets', { method: 'POST', body: JSON.stringify(body) }),
  ticket: (id: string) => call<TicketDetail>(`/office-api/tickets/${id}`),
  ticketAction: (id: string, action: 'reply' | 'note' | 'assign' | 'work_order' | 'resolve' | 'reopen', body: Record<string, unknown> = {}) =>
    call<{ message: string; open?: string }>(`/office-api/tickets/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  serviceLevels: (_query = '', signal?: AbortSignal) => call<ServiceLevelData>('/office-api/service-levels', { signal }),
  saveServiceLevel: (id: string, body: { respond: string; resolve: string }) => call<{ message: string }>(`/office-api/service-levels/${id}`, { method: 'POST', body: JSON.stringify(body) }),
  projects: (query: string, signal?: AbortSignal) => call<ProjectList>(`/office-api/projects?${query}`, { signal }),
  project: (id: string | null, query = '') => call<ProjectDetail>(id ? `/office-api/projects/${id}` : `/office-api/projects/form${query ? `?${query}` : ''}`),
  saveProject: (id: string | null, body: Record<string, unknown>) => call<{ id: string; message: string }>(id ? `/office-api/projects/${id}` : '/office-api/projects', { method: 'POST', body: JSON.stringify(body) }),
  projectAction: (id: string, action: 'issue' | 'return' | 'invoice_time' | 'finish' | 'cancel' | 'reopen', body: Record<string, unknown> = {}) =>
    call<{ message: string; open?: string }>(`/office-api/projects/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  saveProjectTask: (project: string, id: string | null, body: Record<string, unknown>) =>
    call<{ id: string; message: string }>(`/office-api/projects/${project}/tasks${id ? `/${id}` : ''}`, { method: 'POST', body: JSON.stringify(body) }),
  saveMilestone: (project: string, id: string | null, body: Record<string, unknown>) =>
    call<{ id: string; message: string }>(`/office-api/projects/${project}/milestones${id ? `/${id}` : ''}`, { method: 'POST', body: JSON.stringify(body) }),
  invoiceMilestone: (project: string, id: string) => call<{ message: string; open: string }>(`/office-api/projects/${project}/milestones/${id}/invoice`, { method: 'POST' }),
  projectCustomers: (q: string, signal?: AbortSignal) => call<{ results: { id: string; label: string; detail?: string }[] }>(`/office-api/projects/customers?q=${encodeURIComponent(q)}`, { signal }),
  projectServices: (q: string, signal?: AbortSignal) => call<{ results: { id: string; label: string; detail?: string }[] }>(`/office-api/projects/services?q=${encodeURIComponent(q)}`, { signal }),
  projectUnits: (q: string, signal?: AbortSignal) => call<{ results: UnitOption[] }>(`/office-api/projects/units?q=${encodeURIComponent(q)}`, { signal }),
  myTime: (query: string, signal?: AbortSignal) => call<MyTimeData>(`/office-api/my-time?${query}`, { signal }),
  timeTasks: (project: string) => call<{ tasks: Option[] }>(`/office-api/my-time/tasks?project=${encodeURIComponent(project)}`),
  logTime: (id: string | null, body: Record<string, unknown>) => call<{ id: string; message: string }>(id ? `/office-api/my-time/${id}` : '/office-api/my-time', { method: 'POST', body: JSON.stringify(body) }),
  removeTime: (id: string) => call<{ message: string }>(`/office-api/my-time/${id}/remove`, { method: 'POST' }),
  timeTimer: (action: 'start' | 'stop' | 'submit', body: Record<string, unknown> = {}) =>
    call<{ message: string }>('/office-api/my-time/timer', { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  timeApprovals: (_query = '', signal?: AbortSignal) => call<TimeApprovalData>('/office-api/time-approvals', { signal }),
  answerTime: (ids: string[], action: 'approve' | 'reject', reason = '') =>
    call<{ message: string }>('/office-api/time-approvals', { method: 'POST', body: JSON.stringify({ ids, action, reason: action === 'reject' ? reason : null }) }),
  projectRates: (_query = '', signal?: AbortSignal) => call<ProjectRateData>('/office-api/project-rates', { signal }),
  saveProjectRate: (user: string, body: { cost: string; bill: string }) =>
    call<{ message: string }>(`/office-api/project-rates/${user}`, { method: 'POST', body: JSON.stringify({ cost: body.cost, bill: body.bill === '' ? null : body.bill }) }),
  serviceCalendar: (query: string, signal?: AbortSignal) => call<CalendarData>(`/office-api/services/calendar?${query}`, { signal }),
  appointments: (query: string, signal?: AbortSignal) => call<ApptList>(`/office-api/services/appointments?${query}`, { signal }),
  bookingForm: (branch = '') => call<BookingForm>(`/office-api/services/appointments/form${branch ? `?branch=${branch}` : ''}`),
  serviceStaff: (branch: string) => call<{ staff: Option[] }>(`/office-api/services/staff?branch=${branch}`),
  serviceCustomers: (q: string, signal?: AbortSignal) => call<{ results: { id: string; label: string; detail?: string }[] }>(`/office-api/services/customers?q=${encodeURIComponent(q)}`, { signal }),
  bookAppointment: (body: Record<string, unknown>) => call<{ id: string; message: string }>('/office-api/services/appointments', { method: 'POST', body: JSON.stringify(body) }),
  appointmentAction: (id: string, action: 'arrived' | 'no_show' | 'change' | 'cancel', body: Record<string, unknown> = {}) =>
    call<{ message: string }>(`/office-api/services/appointments/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  servicePasses: (query: string, signal?: AbortSignal) => call<PassList>(`/office-api/services/passes?${query}`, { signal }),
  passHistory: (id: string) => call<{ title: string; rows: { id: string; when: string | null; item: string; sessions: string; by: string | null }[] }>(`/office-api/services/passes/${id}`),
  voidPass: (id: string, reason: string) => call<{ message: string }>(`/office-api/services/passes/${id}/void`, { method: 'POST', body: JSON.stringify({ reason }) }),
  memberships: (query: string, signal?: AbortSignal) => call<MembershipList>(`/office-api/services/memberships?${query}`, { signal }),
  enrolMember: (body: Record<string, unknown>) => call<{ id: string; message: string }>('/office-api/services/memberships', { method: 'POST', body: JSON.stringify(body) }),
  membershipAction: (id: string, action: 'bill' | 'pause' | 'resume' | 'cancel', reason = '') =>
    call<{ message: string }>(`/office-api/services/memberships/${id}/action`, { method: 'POST', body: JSON.stringify({ action, reason }) }),
  membershipPlans: (query: string, signal?: AbortSignal) => call<PlanList>(`/office-api/services/plans?${query}`, { signal }),
  savePlan: (id: string | null, body: Record<string, unknown>) => call<{ id: string; message: string }>(id ? `/office-api/services/plans/${id}` : '/office-api/services/plans', { method: 'POST', body: JSON.stringify(body) }),
  archivePlan: (id: string, restore: boolean, reason: string) =>
    call<{ message: string }>(`/office-api/services/plans/${id}/archive`, { method: 'POST', body: JSON.stringify({ restore, reason: restore ? null : reason }) }),
  commissions: (query: string, signal?: AbortSignal) => call<CommissionData>(`/office-api/services/commissions?${query}`, { signal }),
  licenceKeys: (query: string, signal?: AbortSignal) => call<KeyList>(`/office-api/services/keys?${query}`, { signal }),
  loadKeys: (body: Record<string, unknown>) => call<{ message: string }>('/office-api/services/keys', { method: 'POST', body: JSON.stringify(body) }),
  keysOwed: () => call<{ message: string }>('/office-api/services/keys/owed', { method: 'POST' }),
  showKey: (id: string) => call<{ key: string }>(`/office-api/services/keys/${id}`),
  voidKey: (id: string, reason: string) => call<{ message: string }>(`/office-api/services/keys/${id}/void`, { method: 'POST', body: JSON.stringify({ reason }) }),
  goLive: () => call<GoLiveData>('/office-api/system/go-live'),
  goLiveAction: (action: string, body: Record<string, unknown> = {}) => call<{ message: string; golive: GoLiveData }>('/office-api/system/go-live', { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  importPage: (type: string) => call<ImportPageData>(`/office-api/system/import?type=${encodeURIComponent(type)}`),
  importRun: (body: Record<string, unknown>) => call<{ message?: string; duplicate?: string; import?: ImportResult }>('/office-api/system/import/run', { method: 'POST', body: JSON.stringify(body) }),
  importShow: (id: string) => call<{ import: ImportResult; message: string | null }>(`/office-api/system/import/${id}`),
  importChecked: (id: string, skipErrors: boolean) => call<{ message: string; import: ImportResult }>(`/office-api/system/import/${id}/import`, { method: 'POST', body: JSON.stringify({ skip_errors: skipErrors }) }),
  /** Upload an import file: kept on the server under a token; its first rows and suggested column matches come back. */
  importUpload: async (type: string, source: string, file: File) => {
    const body = new FormData()
    body.append('type', type)
    body.append('source', source)
    body.append('file', file)
    const res = await send('/office-api/system/import/upload', { method: 'POST', body, credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrf() } })
    const j = await res.json().catch(() => ({}))
    if (!res.ok) throw new ApiError(j.detail ?? j.message ?? `Error ${res.status}`, res.status, j.error ?? 'error')
    return j as ImportUpload
  },
  syncAction: (id: string, action: 'sync' | 'decide' | 'modes' | 'toggle' | 'resync', body: Record<string, unknown> = {}) =>
    call<{ message: string; good: boolean; sync: SyncData }>(`/office-api/system/sync/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...body }) }),
  addBranchServer: (body: Record<string, unknown>) => call<{ message: string; secret: ShownOnce; sync: SyncData }>('/office-api/system/sync/branch', { method: 'POST', body: JSON.stringify(body) }),
  /** Import a sync file from another server, or a till's unsent sales. */
  syncImport: async (kind: 'sync' | 'till', file: File) => {
    const body = new FormData()
    body.append('kind', kind)
    body.append('file', file)
    const res = await send('/office-api/system/sync/import', { method: 'POST', body, credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrf() } })
    const j = await res.json().catch(() => ({}))
    if (!res.ok) throw new ApiError(j.detail ?? j.message ?? `Error ${res.status}`, res.status, j.error ?? 'error')
    return j as { message: string; good: boolean; sync: SyncData }
  },
  markDownBatches: (keys: string[], percent: string) => call<UserDone>('/office-api/expiry/markdown', { method: 'POST', body: JSON.stringify({ keys, percent }) }),
  nhisClaims: (query: string, signal?: AbortSignal) => call<NhisClaimList>(`/office-api/nhis-claims?${query}`, { signal }),
  nhisUnclaimed: (branch: string, upTo: string) => call<{ sales: number; amount: number; currency: string; exponent: number }>(`/office-api/nhis-claims/unclaimed?branch=${branch}&up_to=${upTo}`),
  prepareNhisClaim: (branch: string, upTo: string) => call<UserDone & { id: string }>('/office-api/nhis-claims', { method: 'POST', body: JSON.stringify({ branch, up_to: upTo }) }),
  nhisClaim: (id: string, query = '') => call<NhisClaimDetail>(`/office-api/nhis-claims/${id}${query ? `?${query}` : ''}`),
  nhisClaimStep: (id: string, step: 'submit' | 'settle' | 'withdraw', body: Record<string, string>) => call<UserDone>(`/office-api/nhis-claims/${id}/${step}`, { method: 'POST', body: JSON.stringify(body) }),
  signoffs: (query: string, signal?: AbortSignal) => call<SignoffList>(`/office-api/medicine-signoffs?${query}`, { signal }),
  signOff: (ids: string[], note: string) => call<UserDone>('/office-api/medicine-signoffs', { method: 'POST', body: JSON.stringify({ ids, note }) }),
  prescriptions: (query: string, signal?: AbortSignal) => call<PrescriptionList>(`/office-api/prescriptions?${query}`, { signal }),
  prescription: (id: string) => call<PrescriptionDetail>(`/office-api/prescriptions/${id}`),
  refillReminders: (query: string, signal?: AbortSignal) => call<RefillReminderList>(`/office-api/refill-reminders?${query}`, { signal }),
  refillReminder: (id: string, step: 'send' | 'cancel') => call<UserDone>(`/office-api/refill-reminders/${id}/${step}`, { method: 'POST' }),
  drugInteractions: (query: string, signal?: AbortSignal) => call<DrugInteractionList>(`/office-api/drug-interactions?${query}`, { signal }),
  saveDrugInteraction: (id: string | null, values: DrugInteractionValues) => call<UserDone>(`/office-api/drug-interactions${id ? `/${id}` : ''}`, { method: 'POST', body: JSON.stringify(values) }),
  drugInteractionStarter: () => call<UserDone>('/office-api/drug-interactions/starter', { method: 'POST' }),
  controlledRegister: (query: string, signal?: AbortSignal) => call<ControlledRegister>(`/office-api/controlled-drug-register?${query}`, { signal }),
  priceList: (query: string, signal?: AbortSignal) => call<PriceListPage>(`/office-api/price-list?${query}`, { signal }),
  priceListOptions: () => call<PriceListOptions>('/office-api/price-list/options'),
  priceListProducts: (q: string) => call<{ rows: Option[] }>(`/office-api/price-list/products?q=${encodeURIComponent(q)}`),
  sharedProducts: (query: string, signal?: AbortSignal) => call<SharedProductList>(`/office-api/shared-products?${query}`, { signal }),
  moveAllShared: (industry: string) => call<UserDone>('/office-api/shared-products/move-all', { method: 'POST', body: JSON.stringify({ industry }) }),
  moveSuggested: (ids: string[]) => call<UserDone>('/office-api/shared-products/move-suggested', { method: 'POST', body: JSON.stringify({ ids }) }),
  promotions: (query: string, signal?: AbortSignal) => call<PromotionList>(`/office-api/promotions?${query}`, { signal }),
  promotionOptions: () => call<PromotionOptions>('/office-api/promotions/options'),
  promotionProducts: (q: string) => call<{ rows: Option[] }>(`/office-api/promotions/products?q=${encodeURIComponent(q)}`),
  promotion: (id: string) => call<{ id: string; values: PromotionValues }>(`/office-api/promotions/${id}`),
  savePromotion: (id: string | null, body: Record<string, unknown>) => call<UserDone & { id: string }>(id ? `/office-api/promotions/${id}` : '/office-api/promotions', { method: 'POST', body: JSON.stringify(body) }),
  promotionArchive: (id: string, step: 'archive' | 'restore', reason: string | null = null) => call<UserDone>(`/office-api/promotions/${id}/${step}`, { method: 'POST', body: JSON.stringify({ reason }) }),
  financialOptions: () => call<FrOptions>('/office-api/financial-reports/options'),
  shareHeadOffice: (to: string) => call<{ message: string }>('/office-api/financial-reports/share-head-office', { method: 'POST', body: JSON.stringify({ to }) }),
  withholdingCsvUrl: (month: string) => `/office-api/withholding-tax/csv?month=${encodeURIComponent(month)}`,
  invoices: (query: string, signal?: AbortSignal) => call<InvoiceList>(`/office-api/invoices?${query}`, { signal }),
  invoicesOptions: () => call<InvoiceOptions>('/office-api/invoices/options'),
  invoice: (id: string) => call<InvoiceDetail>(`/office-api/invoices/${id}`),
  /** Credit note; ApiError code "reconfirm" (with its url) = confirm it is you first, then try again. */
  creditInvoice: (id: string, reason: string, warehouse_id: string | null) =>
    call<InvoiceDetail>(`/office-api/invoices/${id}/credit`, { method: 'POST', body: JSON.stringify({ reason, warehouse_id }) }),
  requestAction: (id: string, action: string, extra: { reason?: string; lines?: Record<string, { qty: string; send_product_id: string | null }> } = {}) =>
    call<RequestDetail>(`/office-api/requests/${id}/action`, { method: 'POST', body: JSON.stringify({ action, ...extra }) }),
  counts: (query: string, signal?: AbortSignal) => call<CountList>(`/office-api/counts?${query}`, { signal }),
  countsOptions: () => call<CountOptions>('/office-api/counts/options'),
  count: (id: string) => call<CountDetail>(`/office-api/counts/${id}`),
  startCount: (body: { warehouse_id: string; bin_id: string | null; blind: boolean; note: string | null; product_ids?: string[] }) =>
    call<{ id: string }>('/office-api/counts', { method: 'POST', body: JSON.stringify(body) }),
  /** Counted quantities; a product counted again (same bin) replaces its earlier count. */
  recordCount: (id: string, items: { product_uom_id: string; qty: string }[], bin: string | null) =>
    call<CountDetail>(`/office-api/counts/${id}/record`, { method: 'POST', body: JSON.stringify({ items, bin_id: bin }) }),
  /** submit · post · cancel (with a reason). */
  countAction: (id: string, action: string, reason?: string) =>
    call<CountDetail>(`/office-api/counts/${id}/action`, { method: 'POST', body: JSON.stringify({ action, reason: reason ?? null }) }),
  /** Why a line is short or over: a reason from the list and an optional note; no reason clears it. */
  explainCount: (id: string, lineId: string, reason: string | null, note: string) =>
    call<CountDetail>(`/office-api/counts/${id}/explain`, { method: 'POST', body: JSON.stringify({ line_id: lineId, reason, note: note || null }) }),
  countSheetUrl: (id: string, format: 'pdf' | 'csv') => `/office-api/counts/${id}/sheet?format=${format}`,
  batchesAll: () => call<{ done: number; untouched: number; skipped: string[] }>('/office-api/products/batches-all', { method: 'POST', body: '{}' }),
  todo: () => call<Todo>('/office-api/todo'),
  todoCount: () => call<{ count: number }>('/office-api/todo-count'),
  /** Approve or decline a till request; ApiError code "reconfirm" (with its url) = confirm it is you first. */
  decideTill: (id: string, yes: boolean, note?: string) =>
    call<{ status: string; decided_by: string | null }>(`/office-api/till-requests/${id}/decide`, { method: 'POST', body: JSON.stringify({ yes, note: note ?? null }) }),
  /** Add a page to the person's favourites, or take it off (the same list as the classic back office's star). */
  toggleFavourite: (url: string, label: string) =>
    call<{ favourites: { url: string; label: string }[] }>('/admin-ui/favourite', { method: 'POST', body: JSON.stringify({ url, label }) }),
  setLook: (look: Prefs['office_look']) => call<{ prefs: Prefs }>('/office-api/prefs', { method: 'POST', body: JSON.stringify({ office_look: look }) }),
  /** Sign out of the back office (the same sign-in as the current one), then the sign-in page. */
  signOut: async () => {
    await send('/office-api/sign-out', { method: 'POST', credentials: 'same-origin', headers: { 'X-XSRF-TOKEN': xsrf(), Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }).catch(() => undefined)
    location.assign('/office/sign-in')
  },
  // Signing in (part 41): open signed out.
  authState: () => call<AuthState>('/office-auth/state'),
  authSignIn: (body: { login: string; password: string; remember: boolean }) =>
    call<{ signed_in?: boolean; open?: string; challenge?: AuthChallenge; change_password?: { name: string } }>('/office-auth/sign-in', { method: 'POST', body: JSON.stringify(body) }),
  authVerify: (body: { code?: string; recovery_code?: string }) => call<{ signed_in?: boolean; open?: string; change_password?: { name: string } }>('/office-auth/verify', { method: 'POST', body: JSON.stringify(body) }),
  authChoose: (provider: string, email = false) =>
    call<{ challenge: AuthChallenge; sent_to: string | null }>('/office-auth/choose', { method: 'POST', body: JSON.stringify({ provider, email }) }),
  authCancel: () => call<{ ok: boolean }>('/office-auth/cancel', { method: 'POST', body: '{}' }),
  authNewPassword: (password: string, confirmation: string) =>
    call<{ signed_in: boolean; open: string }>('/office-auth/new-password', { method: 'POST', body: JSON.stringify({ password, password_confirmation: confirmation }) }),
  demoTill: (branch: string) => call<{ open: string }>('/office-auth/demo-till', { method: 'POST', body: JSON.stringify({ branch }) }),
  forgotUsername: (login: string) => call<{ message: string }>('/office-auth/forgot-username', { method: 'POST', body: JSON.stringify({ login }) }),
  forgotPassword: (login: string) => call<ResetStep>('/office-auth/forgot-password', { method: 'POST', body: JSON.stringify({ login }) }),
  resetCode: (code: string) => call<ResetStep>('/office-auth/forgot-password/code', { method: 'POST', body: JSON.stringify({ code }) }),
  resetSecond: (body: { code?: string; recovery_code?: string }) => call<ResetStep>('/office-auth/forgot-password/second', { method: 'POST', body: JSON.stringify(body) }),
  resetChoose: (password: string, confirmation: string) =>
    call<ResetStep>('/office-auth/forgot-password/new', { method: 'POST', body: JSON.stringify({ password, password_confirmation: confirmation }) }),
  twoFactorSetupState: () => call<{ name: string; enabled: boolean; required: boolean; home: string }>('/office-api/two-factor-setup'),
}
