import type { ModulePages } from '../../moduleKit'
import { BackordersPage } from './BackordersPage'
import { PickingPage } from './PickingPage'
import { PickListPage } from './PickListPage'
import { RebatesPage } from './RebatesPage'
import { TermsPage } from './TermsPage'
import { TradeAccountsPage } from './TradeAccountsPage'

/** Retail & Wholesale's back-office screens, by page key (routes.ts). */
export const pages: ModulePages = {
  'ws-accounts': () => <TradeAccountsPage />,
  'ws-terms': () => <TermsPage />,
  'ws-picking': () => <PickingPage />,
  'ws-pick-list': ({ id, onTitle }) => <PickListPage key={id} id={id ?? ''} onTitle={onTitle} />,
  'ws-backorders': () => <BackordersPage />,
  'ws-rebates': () => <RebatesPage />,
}
