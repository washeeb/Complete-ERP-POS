import type { ModulePages } from '../../moduleKit'
import { DeliveriesPage } from './DeliveriesPage'
import { DeliveryPage } from './DeliveryPage'
import { DispatchPage } from './DispatchPage'
import { RunsPage } from './RunsPage'
import { ZonesPage } from './ZonesPage'

/** Logistics' back-office screens, by page key (routes.ts). */
export const pages: ModulePages = {
  'log-dispatch': () => <DispatchPage />,
  'log-deliveries': () => <DeliveriesPage />,
  'log-delivery': ({ id, onTitle }) => <DeliveryPage id={id ?? ''} onTitle={onTitle} />,
  'log-runs': () => <RunsPage />,
  'log-zones': () => <ZonesPage />,
}
