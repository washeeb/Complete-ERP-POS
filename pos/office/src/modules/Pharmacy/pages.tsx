import type { ModulePages } from '../../moduleKit'
import { ControlledRegisterPage } from './ControlledRegisterPage'
import { DrugInteractionsPage } from './DrugInteractionsPage'
import { HealthChecksPage } from './HealthChecksPage'
import { NhisClaimPage } from './NhisClaimPage'
import { NhisClaimsPage } from './NhisClaimsPage'
import { PrescriptionsPage } from './PrescriptionsPage'
import { RefillRemindersPage } from './RefillRemindersPage'
import { SignoffsPage } from './SignoffsPage'

/** Pharmacy's back-office screens, by page key (routes.ts). */
export const pages: ModulePages = {
  'health-checks': () => <HealthChecksPage />,
  'prescriptions': () => <PrescriptionsPage />,
  'nhis-claims': () => <NhisClaimsPage />,
  'nhis-claim': ({ id, onTitle }) => <NhisClaimPage id={id ?? ''} onTitle={onTitle} />,
  'medicine-signoffs': () => <SignoffsPage />,
  'refill-reminders': () => <RefillRemindersPage />,
  'drug-interactions': () => <DrugInteractionsPage />,
  'controlled-drug-register': () => <ControlledRegisterPage />,
}
