import type { ModuleRoutes } from '../../moduleKit'

/** Retail & Wholesale's back-office pages. They are new (2026-12-18): no classic address ever opened them. */
export const routes: ModuleRoutes = {
  pages: [
    { key: 'ws-accounts', path: /^\/office\/wholesale\/accounts\/?$/, admin: () => '/admin/trade-accounts', title: 'Trade accounts' },
    { key: 'ws-terms', path: /^\/office\/wholesale\/terms\/?$/, admin: () => '/admin/trade-terms', title: 'Tiers & deals' },
  ],
  rebuilt: [],
}
