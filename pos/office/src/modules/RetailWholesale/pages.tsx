import type { ModulePages } from '../../moduleKit'
import { TermsPage } from './TermsPage'
import { TradeAccountsPage } from './TradeAccountsPage'

/** Retail & Wholesale's back-office screens, by page key (routes.ts). */
export const pages: ModulePages = {
  'ws-accounts': () => <TradeAccountsPage />,
  'ws-terms': () => <TermsPage />,
}
