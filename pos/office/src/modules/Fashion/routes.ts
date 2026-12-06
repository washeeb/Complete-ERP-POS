import { APP, UUID, type ModuleRoutes } from '../../moduleKit'

/** Fashion's back-office pages and the classic addresses that open them. */
export const routes: ModuleRoutes = {
  pages: [
    { key: 'fsh-styles', path: /^\/office\/fashion\/styles\/?$/, admin: () => '/admin/styles', title: 'Styles' },
    { key: 'fsh-style-form', path: /^\/office\/fashion\/styles\/new\/?$/, admin: (id) => id ? `/admin/styles/${id}` : '/admin/styles' },
    { key: 'fsh-style', path: new RegExp(`^/office/fashion/styles/(${UUID})/?$`), admin: (id) => `/admin/styles/${id}` },
    { key: 'fsh-style-form', path: new RegExp(`^/office/fashion/styles/(${UUID})/edit/?$`), admin: (id) => id ? `/admin/styles/${id}` : '/admin/styles' },
    { key: 'fsh-alterations', path: /^\/office\/fashion\/alterations\/?$/, admin: () => '/admin/alterations', title: 'Alterations' },
    { key: 'fsh-sell-through', path: /^\/office\/fashion\/sell-through\/?$/, admin: () => '/admin/fashion-report', title: 'Sell-through & consignment' },
  ],
  rebuilt: [
    { admin: /^\/admin\/styles\/?$/, app: (_, q) => `${APP}/fashion/styles${q.get('tableSearch') ? `?q=${encodeURIComponent(q.get('tableSearch')!)}` : ''}` },
    { admin: new RegExp(`^/admin/styles/(${UUID})$`), app: (m) => `${APP}/fashion/styles/${m[1]}` },
    { admin: /^\/admin\/alterations\/?$/, app: (_, q) => `${APP}/fashion/alterations${q.get('tableSearch') ? `?q=${encodeURIComponent(q.get('tableSearch')!)}` : ''}` },
    { admin: /^\/admin\/fashion-report\/?$/, app: (_, q) => `${APP}/fashion/sell-through${q.toString() ? `?${q.toString()}` : ''}` },
  ],
}
