import type { ModulePages } from '../../moduleKit'
import { ScaleItemsPage } from './ScaleItemsPage'

/** Grocery's back-office screens, by page key (routes.ts). */
export const pages: ModulePages = {
  'scale-items': () => <ScaleItemsPage />,
}
