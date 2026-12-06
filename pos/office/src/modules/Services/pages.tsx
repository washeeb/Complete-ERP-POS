import type { ModulePages } from '../../moduleKit'
import { AppointmentsPage } from './AppointmentsPage'
import { CommissionsPage } from './CommissionsPage'
import { LicenceKeysPage } from './LicenceKeysPage'
import { MembershipPlansPage } from './MembershipPlansPage'
import { MembershipsPage } from './MembershipsPage'
import { ServicePassesPage } from './ServicePassesPage'
import { StaffCalendarPage } from './StaffCalendarPage'

/** Services's back-office screens, by page key (routes.ts). */
export const pages: ModulePages = {
  'svc-calendar': () => <StaffCalendarPage />,
  'svc-appointments': () => <AppointmentsPage />,
  'svc-passes': () => <ServicePassesPage />,
  'svc-memberships': () => <MembershipsPage />,
  'svc-plans': () => <MembershipPlansPage />,
  'svc-commissions': () => <CommissionsPage />,
  'svc-keys': () => <LicenceKeysPage />,
}
