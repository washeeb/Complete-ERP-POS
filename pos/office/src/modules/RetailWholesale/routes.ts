import { UUID, type ModuleRoutes } from '../../moduleKit'

/** Retail & Wholesale's back-office pages. They are new (2026-12-18): no classic address ever opened them. */
export const routes: ModuleRoutes = {
  pages: [
    { key: 'ws-accounts', path: /^\/office\/wholesale\/accounts\/?$/, admin: () => '/admin/trade-accounts', title: 'Trade accounts' },
    { key: 'ws-terms', path: /^\/office\/wholesale\/terms\/?$/, admin: () => '/admin/trade-terms', title: 'Tiers & deals' },
    { key: 'ws-picking', path: /^\/office\/wholesale\/picking\/?$/, admin: () => '/admin/pick-lists', title: 'Pick lists' },
    { key: 'ws-pick-list', path: new RegExp(`^/office/wholesale/pick-lists/(${UUID})/?$`), admin: (id) => `/admin/pick-lists/${id}` },
    { key: 'ws-backorders', path: /^\/office\/wholesale\/backorders\/?$/, admin: () => '/admin/back-orders', title: 'Back-orders' },
    { key: 'ws-rebates', path: /^\/office\/wholesale\/rebates\/?$/, admin: () => '/admin/rebates', title: 'Rebates' },
  ],
  rebuilt: [],
}
