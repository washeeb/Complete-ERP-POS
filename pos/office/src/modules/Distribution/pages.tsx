import type { ModulePages } from '../../moduleKit'
import { RepPerformancePage } from './RepPerformancePage'
import { RepTargetsPage } from './RepTargetsPage'
import { SalesRoutesPage } from './SalesRoutesPage'
import { SettlementPage } from './SettlementPage'
import { SettlementsPage } from './SettlementsPage'
import { VansPage } from './VansPage'
import { VisitsPage } from './VisitsPage'

/** Distribution's back-office screens, by page key (routes.ts). */
export const pages: ModulePages = {
  'dist-vans': () => <VansPage />,
  'dist-settlements': () => <SettlementsPage />,
  'dist-settlement': ({ id, onTitle }) => <SettlementPage id={id ?? ''} onTitle={onTitle} />,
  'dist-routes': () => <SalesRoutesPage />,
  'dist-visits': () => <VisitsPage />,
  'dist-targets': () => <RepTargetsPage />,
  'dist-performance': () => <RepPerformancePage />,
}
