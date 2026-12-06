import type { ModulePages } from '../../moduleKit'
import { AlterationsPage } from './AlterationsPage'
import { SellThroughPage } from './SellThroughPage'
import { StyleFormPage } from './StyleFormPage'
import { StylePage } from './StylePage'
import { StylesPage } from './StylesPage'

/** Fashion's back-office screens, by page key (routes.ts). */
export const pages: ModulePages = {
  'fsh-styles': () => <StylesPage />,
  'fsh-style-form': ({ id, onTitle }) => <StyleFormPage id={id} onTitle={onTitle} />,
  'fsh-style': ({ id, onTitle }) => <StylePage id={id ?? ''} onTitle={onTitle} />,
  'fsh-alterations': () => <AlterationsPage />,
  'fsh-sell-through': () => <SellThroughPage />,
}
