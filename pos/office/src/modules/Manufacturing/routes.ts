import { APP, UUID, type ModuleRoutes } from '../../moduleKit'

/** Manufacturing's back-office pages and the classic addresses that open them. */
export const routes: ModuleRoutes = {
  pages: [
    { key: 'mfg-orders', path: /^\/office\/manufacturing\/orders\/?$/, admin: () => '/admin/work-orders', title: 'Work orders' },
    { key: 'mfg-order', path: new RegExp(`^/office/manufacturing/orders/(${UUID})/?$`), admin: (id) => `/admin/work-orders/${id}` },
    { key: 'mfg-boms', path: /^\/office\/manufacturing\/boms\/?$/, admin: () => '/admin/boms', title: 'Bills of materials' },
    { key: 'mfg-bom-form', path: /^\/office\/manufacturing\/boms\/new\/?$/, admin: (id) => id ? `/admin/boms/${id}/edit` : '/admin/boms/create' },
    { key: 'mfg-bom', path: new RegExp(`^/office/manufacturing/boms/(${UUID})/?$`), admin: (id) => `/admin/boms/${id}` },
    { key: 'mfg-bom-form', path: new RegExp(`^/office/manufacturing/boms/(${UUID})/edit/?$`), admin: (id) => id ? `/admin/boms/${id}/edit` : '/admin/boms/create' },
    { key: 'mfg-planning', path: /^\/office\/manufacturing\/planning\/?$/, admin: () => '/admin/production-planning', title: 'Production planning' },
    { key: 'mfg-centres', path: /^\/office\/manufacturing\/centres\/?$/, admin: () => '/admin/work-centres', title: 'Work centres' },
  ],
  rebuilt: [
    { admin: /^\/admin\/work-orders\/?$/, app: (_, q) => `${APP}/manufacturing/orders${q.get('tableSearch') ? `?q=${encodeURIComponent(q.get('tableSearch')!)}` : ''}` },
    { admin: new RegExp(`^/admin/work-orders/(${UUID})$`), app: (m) => `${APP}/manufacturing/orders/${m[1]}` },
    { admin: /^\/admin\/boms\/?$/, app: (_, q) => `${APP}/manufacturing/boms${q.get('tableSearch') ? `?q=${encodeURIComponent(q.get('tableSearch')!)}` : ''}` },
    { admin: /^\/admin\/boms\/create\/?$/, app: () => `${APP}/manufacturing/boms/new` },
    { admin: new RegExp(`^/admin/boms/(${UUID})$`), app: (m) => `${APP}/manufacturing/boms/${m[1]}` },
    { admin: new RegExp(`^/admin/boms/(${UUID})/edit$`), app: (m) => `${APP}/manufacturing/boms/${m[1]}/edit` },
    { admin: /^\/admin\/production-planning\/?$/, app: () => `${APP}/manufacturing/planning` },
    { admin: /^\/admin\/work-centres\/?$/, app: () => `${APP}/manufacturing/centres` },
  ],
}
