import { APP, type ModuleRoutes } from '../../moduleKit'

/** Services's back-office pages and the classic addresses that open them. */
export const routes: ModuleRoutes = {
  pages: [
    { key: 'svc-calendar', path: /^\/office\/services\/calendar\/?$/, admin: () => '/admin/staff-calendar', title: 'Staff calendar' },
    { key: 'svc-appointments', path: /^\/office\/services\/appointments\/?$/, admin: () => '/admin/appointments', title: 'Appointments' },
    { key: 'svc-passes', path: /^\/office\/services\/passes\/?$/, admin: () => '/admin/service-passes', title: 'Prepaid passes' },
    { key: 'svc-memberships', path: /^\/office\/services\/memberships\/?$/, admin: () => '/admin/memberships', title: 'Memberships' },
    { key: 'svc-plans', path: /^\/office\/services\/plans\/?$/, admin: () => '/admin/membership-plans', title: 'Membership plans' },
    { key: 'svc-commissions', path: /^\/office\/services\/commissions\/?$/, admin: () => '/admin/commissions', title: 'Commissions' },
    { key: 'svc-keys', path: /^\/office\/services\/keys\/?$/, admin: () => '/admin/licence-keys', title: 'Licence keys' },
  ],
  rebuilt: [
    { admin: /^\/admin\/staff-calendar\/?$/, app: (_, q) => `${APP}/services/calendar${q.toString() ? `?${q.toString()}` : ''}` },
    { admin: /^\/admin\/appointments\/?$/, app: () => `${APP}/services/appointments` },
    { admin: /^\/admin\/service-passes\/?$/, app: () => `${APP}/services/passes` },
    { admin: /^\/admin\/memberships\/?$/, app: () => `${APP}/services/memberships` },
    { admin: /^\/admin\/membership-plans\/?$/, app: () => `${APP}/services/plans` },
    { admin: /^\/admin\/commissions\/?$/, app: (_, q) => `${APP}/services/commissions${q.toString() ? `?${q.toString()}` : ''}` },
    { admin: /^\/admin\/licence-keys\/?$/, app: () => `${APP}/services/keys` },
  ],
}
