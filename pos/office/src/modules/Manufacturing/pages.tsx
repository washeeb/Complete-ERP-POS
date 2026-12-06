import type { ModulePages } from '../../moduleKit'
import { BomFormPage } from './BomFormPage'
import { BomPage } from './BomPage'
import { BomsPage } from './BomsPage'
import { MfgOrderPage } from './MfgOrderPage'
import { MfgOrdersPage } from './MfgOrdersPage'
import { PlanningPage } from './PlanningPage'
import { WorkCentresPage } from './WorkCentresPage'

/** Manufacturing's back-office screens, by page key (routes.ts). */
export const pages: ModulePages = {
  'mfg-orders': () => <MfgOrdersPage />,
  'mfg-order': ({ id, onTitle }) => <MfgOrderPage id={id ?? ''} onTitle={onTitle} />,
  'mfg-boms': () => <BomsPage />,
  'mfg-bom-form': ({ id, onTitle }) => <BomFormPage id={id} onTitle={onTitle} />,
  'mfg-bom': ({ id, onTitle }) => <BomPage id={id ?? ''} onTitle={onTitle} />,
  'mfg-planning': () => <PlanningPage />,
  'mfg-centres': () => <WorkCentresPage />,
}
