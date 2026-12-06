import { APP, UUID, type ModuleRoutes } from '../../moduleKit'

/** Distribution's back-office pages and the classic addresses that open them. */
export const routes: ModuleRoutes = {
  pages: [
    { key: 'dist-vans', path: /^\/office\/distribution\/vans\/?$/, admin: () => '/admin/vans', title: 'Vans' },
    { key: 'dist-settlements', path: /^\/office\/distribution\/settlements\/?$/, admin: () => '/admin/van-settlements', title: 'Van settlements' },
    { key: 'dist-settlement', path: new RegExp(`^/office/distribution/settlements/(${UUID})/?$`), admin: (id) => `/admin/van-settlements/${id}` },
    { key: 'dist-routes', path: /^\/office\/distribution\/routes\/?$/, admin: () => '/admin/routes', title: 'Routes' },
    { key: 'dist-visits', path: /^\/office\/distribution\/visits\/?$/, admin: () => '/admin/visits', title: 'Visits' },
    { key: 'dist-targets', path: /^\/office\/distribution\/targets\/?$/, admin: () => '/admin/rep-targets', title: 'Rep targets' },
    { key: 'dist-performance', path: /^\/office\/distribution\/performance\/?$/, admin: () => '/admin/rep-performance', title: 'Rep performance' },
  ],
  rebuilt: [
    { admin: /^\/admin\/vans\/?$/, app: (_, q) => `${APP}/distribution/vans${q.get('tableSearch') ? `?q=${encodeURIComponent(q.get('tableSearch')!)}` : ''}` },
    { admin: new RegExp(`^/admin/vans/(${UUID})/edit$`), app: () => `${APP}/distribution/vans` },
    { admin: /^\/admin\/van-settlements\/?$/, app: () => `${APP}/distribution/settlements` },
    { admin: new RegExp(`^/admin/van-settlements/(${UUID})$`), app: (m) => `${APP}/distribution/settlements/${m[1]}` },
    { admin: /^\/admin\/routes\/?$/, app: (_, q) => `${APP}/distribution/routes${q.get('tableSearch') ? `?q=${encodeURIComponent(q.get('tableSearch')!)}` : ''}` },
    { admin: /^\/admin\/visits\/?$/, app: () => `${APP}/distribution/visits` },
    { admin: /^\/admin\/rep-targets\/?$/, app: () => `${APP}/distribution/targets` },
    { admin: /^\/admin\/rep-performance\/?$/, app: (_, q) => `${APP}/distribution/performance${q.toString() ? `?${q.toString()}` : ''}` },
  ],
}
