import { APP, type ModuleRoutes } from '../../moduleKit'

/** Grocery's back-office pages and the classic addresses that open them. */
export const routes: ModuleRoutes = {
  pages: [
    { key: 'scale-items', path: /^\/office\/scale-items\/?$/, admin: () => '/admin/grocery/scale-items', title: 'Scale items' },
  ],
  rebuilt: [
    { admin: /^\/admin\/grocery\/scale-items\/?$/, app: () => `${APP}/scale-items` },
  ],
}
