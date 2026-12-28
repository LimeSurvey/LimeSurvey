import ReactDOM from 'react-dom/client'

import App from './App'
import { applyAdminThemeTokens } from './helpers/adminThemeTokens'
import { applyAppearanceMode } from './helpers/appearanceMode'
import {
  initAuthFromCookie,
  recheckAuthOnDataRemoval,
  recheckAuthOnPageRestore,
  trackUserActivity,
} from './helpers/authState'
import reportWebVitals from './reportWebVitals'

applyAppearanceMode()
applyAdminThemeTokens()
initAuthFromCookie()
recheckAuthOnPageRestore()
recheckAuthOnDataRemoval()
trackUserActivity()

const root = ReactDOM.createRoot(document.getElementById('root'))
root.render(<App />)

// If you want to start measuring performance in your app, pass a function
// to log results (for example: reportWebVitals(console.log))
// or send to an analytics endpoint. Learn more: https://bit.ly/CRA-vitals
// eslint-disable-next-line no-console
reportWebVitals(console.log)
