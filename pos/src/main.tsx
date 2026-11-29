import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import './index.css'
import App from './App.tsx'
import { TillTheme } from './ui/TillTheme'
import { applyTheme, getTheme } from './theme'
import { watchErrors } from './problems'
import { startUpdates } from './swUpdate'
import { applyPrefs } from './prefs'
import { isCustomerScreen } from './customerDisplay'
import { CustomerScreen } from './screens/CustomerScreen'

document.documentElement.dataset.build = __BUILD_STAMP__ // traceable copy (release builds)
applyTheme(getTheme(), false) // before the first paint: no flash of the wrong theme
applyPrefs() // the text size chosen in till Settings
watchErrors() // remembered for "Report a problem"
startUpdates() // a new till version takes over at the sign-in screen

// The customer screen (?display=customer) shows only what the till window on this computer publishes.
createRoot(document.getElementById('root')!).render(
  <StrictMode>
    {isCustomerScreen() ? <CustomerScreen /> : (
      <TillTheme>
        <App />
      </TillTheme>
    )}
  </StrictMode>,
)
