import { APP, UUID, type ModuleRoutes } from '../../moduleKit'

/** Restaurant's back-office pages and the classic addresses that open them. */
export const routes: ModuleRoutes = {
  pages: [
    { key: 'rest-bookings', path: /^\/office\/restaurant\/bookings\/?$/, admin: () => '/admin/reservations', title: 'Bookings' },
    { key: 'rest-bills', path: /^\/office\/restaurant\/bills\/?$/, admin: () => '/admin/dining-orders', title: 'Bills' },
    { key: 'rest-tables', path: /^\/office\/restaurant\/tables\/?$/, admin: () => '/admin/dining-tables', title: 'Floor plan' },
    { key: 'rest-stations', path: /^\/office\/restaurant\/stations\/?$/, admin: () => '/admin/kitchen-stations', title: 'Kitchen stations' },
    { key: 'rest-modifiers', path: /^\/office\/restaurant\/modifiers\/?$/, admin: () => '/admin/modifier-groups', title: 'Modifiers' },
    { key: 'rest-report', path: /^\/office\/restaurant\/tips-voids\/?$/, admin: () => '/admin/restaurant-report', title: 'Tips & voids' },
  ],
  rebuilt: [
    { admin: /^\/admin\/reservations\/?$/, app: (_, q) => `${APP}/restaurant/bookings${q.get('tableSearch') ? `?q=${encodeURIComponent(q.get('tableSearch')!)}` : ''}` },
    { admin: /^\/admin\/dining-orders\/?$/, app: (_, q) => `${APP}/restaurant/bills${q.get('tableSearch') ? `?q=${encodeURIComponent(q.get('tableSearch')!)}` : ''}` },
    { admin: new RegExp(`^/admin/dining-orders/(${UUID})$`), app: (m) => `${APP}/restaurant/bills?bill=${m[1]}` },
    { admin: /^\/admin\/dining-tables\/?$/, app: () => `${APP}/restaurant/tables` },
    { admin: /^\/admin\/kitchen-stations\/?$/, app: () => `${APP}/restaurant/stations` },
    { admin: /^\/admin\/modifier-groups\/?$/, app: () => `${APP}/restaurant/modifiers` },
    { admin: /^\/admin\/restaurant-report\/?$/, app: (_, q) => `${APP}/restaurant/tips-voids${q.toString() ? `?${q.toString()}` : ''}` },
  ],
}
