import type { ModulePages } from '../../moduleKit'
import { BillsPage } from './BillsPage'
import { BookingsPage } from './BookingsPage'
import { FloorPlanPage } from './FloorPlanPage'
import { KitchenStationsPage } from './KitchenStationsPage'
import { ModifiersPage } from './ModifiersPage'
import { TipsVoidsPage } from './TipsVoidsPage'

/** Restaurant's back-office screens, by page key (routes.ts). */
export const pages: ModulePages = {
  'rest-bookings': () => <BookingsPage />,
  'rest-bills': () => <BillsPage />,
  'rest-tables': () => <FloorPlanPage />,
  'rest-stations': () => <KitchenStationsPage />,
  'rest-modifiers': () => <ModifiersPage />,
  'rest-report': () => <TipsVoidsPage />,
}
