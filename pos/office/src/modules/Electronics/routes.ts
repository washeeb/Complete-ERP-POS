import { APP, UUID, type ModuleRoutes } from '../../moduleKit'

/** Electronics's back-office pages and the classic addresses that open them. */
export const routes: ModuleRoutes = {
  pages: [
    { key: 'ele-repairs', path: /^\/office\/electronics\/repairs\/?$/, admin: () => '/admin/repair-jobs', title: 'Repairs' },
    { key: 'ele-repair', path: new RegExp(`^/office/electronics/repairs/(${UUID})/?$`), admin: (id) => `/admin/repair-jobs/${id}` },
    { key: 'ele-serials', path: /^\/office\/electronics\/serials\/?$/, admin: () => '/admin/serial-numbers', title: 'Serial numbers' },
    { key: 'ele-serial', path: new RegExp(`^/office/electronics/serials/(${UUID})/?$`), admin: (id) => `/admin/serial-numbers/${id}` },
  ],
  rebuilt: [
    { admin: /^\/admin\/repair-jobs\/?$/, app: (_, q) => `${APP}/electronics/repairs${q.get('tableSearch') ? `?q=${encodeURIComponent(q.get('tableSearch')!)}` : ''}` },
    { admin: new RegExp(`^/admin/repair-jobs/(${UUID})$`), app: (m) => `${APP}/electronics/repairs/${m[1]}` },
    { admin: /^\/admin\/serial-numbers\/?$/, app: (_, q) => `${APP}/electronics/serials${q.get('tableSearch') ? `?q=${encodeURIComponent(q.get('tableSearch')!)}` : ''}` },
    { admin: new RegExp(`^/admin/serial-numbers/(${UUID})$`), app: (m) => `${APP}/electronics/serials/${m[1]}` },
  ],
}
