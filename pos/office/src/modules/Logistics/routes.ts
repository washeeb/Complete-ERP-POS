import { UUID, type ModuleRoutes } from '../../moduleKit'

/** Logistics' back-office pages. They are new (2026-12-18): no classic address ever opened them. */
export const routes: ModuleRoutes = {
  pages: [
    { key: 'log-dispatch', path: /^\/office\/logistics\/dispatch\/?$/, admin: () => '/admin/logistics-dispatch', title: 'Dispatch' },
    { key: 'log-deliveries', path: /^\/office\/logistics\/deliveries\/?$/, admin: () => '/admin/logistics-deliveries', title: 'Deliveries' },
    { key: 'log-delivery', path: new RegExp(`^/office/logistics/deliveries/(${UUID})/?$`), admin: (id) => `/admin/logistics-deliveries/${id}` },
    { key: 'log-runs', path: /^\/office\/logistics\/runs\/?$/, admin: () => '/admin/logistics-runs', title: 'Runs' },
    { key: 'log-zones', path: /^\/office\/logistics\/zones\/?$/, admin: () => '/admin/logistics-zones', title: 'Delivery zones' },
  ],
  rebuilt: [],
}
