import { APP, UUID, type ModuleRoutes } from '../../moduleKit'

/** Pharmacy's back-office pages and the classic addresses that open them. */
export const routes: ModuleRoutes = {
  pages: [
    { key: 'health-checks', path: /^\/office\/health-checks\/?$/, admin: () => '/admin/health-checks', title: 'Health checks' },
    { key: 'prescriptions', path: /^\/office\/prescriptions\/?$/, admin: () => '/admin/prescriptions', title: 'Prescriptions' },
    { key: 'nhis-claims', path: /^\/office\/nhis-claims\/?$/, admin: () => '/admin/nhis-claims', title: 'NHIS claims' },
    { key: 'nhis-claim', path: new RegExp(`^/office/nhis-claims/(${UUID})/?$`), admin: (id) => `/admin/nhis-claims/${id}` },
    { key: 'medicine-signoffs', path: /^\/office\/medicine-signoffs\/?$/, admin: () => '/admin/medicine-signoffs', title: 'Sales to sign off' },
    { key: 'refill-reminders', path: /^\/office\/refill-reminders\/?$/, admin: () => '/admin/refill-reminders', title: 'Refill reminders' },
    { key: 'drug-interactions', path: /^\/office\/drug-interactions\/?$/, admin: () => '/admin/drug-interactions', title: 'Drug interactions' },
    { key: 'controlled-drug-register', path: /^\/office\/controlled-drug-register\/?$/, admin: () => '/admin/controlled-drug-register', title: 'Controlled-drug register' },
  ],
  rebuilt: [
    { admin: /^\/admin\/health-checks\/?$/, app: () => `${APP}/health-checks` },
    { admin: /^\/admin\/nhis-claims\/?$/, app: () => `${APP}/nhis-claims` },
    { admin: new RegExp(`^/admin/nhis-claims/(${UUID})$`), app: (m) => `${APP}/nhis-claims/${m[1]}` },
    { admin: /^\/admin\/medicine-signoffs\/?$/, app: () => `${APP}/medicine-signoffs` },
    { admin: /^\/admin\/prescriptions\/?$/, app: () => `${APP}/prescriptions` },
    { admin: new RegExp(`^/admin/prescriptions/(${UUID})$`), app: (m) => `${APP}/prescriptions?open=${m[1]}` },
    { admin: /^\/admin\/refill-reminders\/?$/, app: () => `${APP}/refill-reminders` },
    { admin: /^\/admin\/drug-interactions\/?$/, app: () => `${APP}/drug-interactions` },
    { admin: /^\/admin\/controlled-drug-register\/?$/, app: () => `${APP}/controlled-drug-register` },
  ],
}
