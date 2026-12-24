import { persistOptions, queryClient } from 'queryClient'
import { STATES, UNSAVED_CHANGES_LOST_KEY } from 'helpers/constants/constants'

import { readAuthInitCookie } from './readAuthInitCookie'

const AUTH_QUERY_KEY = ['auth']

export const AUTH_CHECK_QUERY_KEY = ['authCheck']

const MAX_REFRESH_AGE_SECONDS = 60 * 30
const MAX_POLL_INTERVAL_MILLISECONDS = 60 * 1000

// Error code of the REST API for a token that expired or was revoked by a
// logout. A missing permission is also a 401, but without this code.
const INVALID_TOKEN_ERROR_CODE = 'INVALID_SESSION_KEY'

const getLifetimeMilliseconds = ({ created, expires }) =>
  new Date(expires) - new Date(created)

/**
 * Converts token data the server just sent to the clock of the browser, so a
 * browser clock that is off doesn't make a fresh token look expired.
 *
 * @param {Object} tokenData The token data of the server.
 * @returns {Object} The auth state.
 */
export const toAuthState = ({ userId, token, ...dates }) => {
  const now = Date.now()

  return {
    userId,
    token,
    created: new Date(now).toISOString(),
    expires: new Date(now + getLifetimeMilliseconds(dates)).toISOString(),
  }
}

/**
 * Takes over the token of the cookie the server sets when it opens the editor.
 * Has to run before the first render: a token stored by an earlier visit may
 * look valid although it was revoked, or belong to another user.
 */
export const initAuthFromCookie = () => {
  const tokenData = readAuthInitCookie()

  if (tokenData?.token) {
    queryClient.setQueryData(AUTH_QUERY_KEY, toAuthState(tokenData))
  }
}

/**
 * Checks the login again when the browser restores the page from its
 * back/forward cache, e.g. with the back button after a logout: such a page
 * continues as it was left, without loading again.
 *
 * @returns {Function} Stops the check.
 */
export const recheckAuthOnPageRestore = () => {
  const handlePageShow = (event) => {
    if (event.persisted) {
      queryClient.resetQueries({ queryKey: AUTH_CHECK_QUERY_KEY })
    }
  }

  window.addEventListener('pageshow', handlePageShow)
  return () => window.removeEventListener('pageshow', handlePageShow)
}

/**
 * Returns the age at which a token is refreshed: early enough for the
 * session lifetime configured in the global settings.
 *
 * @param {Object} auth The auth state.
 * @returns {number} The age in seconds.
 */
export const getRefreshAgeSeconds = (auth) =>
  Math.min(MAX_REFRESH_AGE_SECONDS, getLifetimeMilliseconds(auth) / 1000 / 2)

/**
 * Returns how often to check whether the token has to be refreshed: at least
 * twice between the refresh age and the expiry, also in a very short session.
 *
 * @param {Object} [auth] The auth state, empty when not logged in.
 * @returns {number} The interval in milliseconds.
 */
export const getAuthPollInterval = (auth) =>
  auth?.expires
    ? Math.min(
        MAX_POLL_INTERVAL_MILLISECONDS,
        (getRefreshAgeSeconds(auth) * 1000) / 2
      )
    : MAX_POLL_INTERVAL_MILLISECONDS

/**
 * Remembers that changes of the open editor are lost, if there are unsaved ones
 * when the login ends, so AuthGate tells the user.
 *
 * @param {Object} [options] The options.
 * @param {boolean} [options.isSaveRefused] Whether the server refused a save.
 * @returns {boolean} Whether changes are lost: a save was refused, or one is
 *   running or waiting.
 */
const markUnsavedChangesLost = ({ isSaveRefused = false } = {}) => {
  // Not while the login is checked again after the browser restored the page:
  // the browser already warned about unsaved changes when the user left it
  const isEditorOpen =
    queryClient.getQueryState(AUTH_CHECK_QUERY_KEY)?.status === 'success'
  const hasUnsavedChanges =
    isSaveRefused ||
    queryClient.getQueryData(['appState', STATES.IS_PATCH_SURVEY_RUNNING]) ===
      true ||
    queryClient.getQueryData([STATES.BUFFER])?.length > 0

  if (!isEditorOpen || !hasUnsavedChanges) {
    return false
  }
  queryClient.setQueryData([UNSAVED_CHANGES_LOST_KEY], true)
  // The next regular update may come too late if the page is left now
  persistOptions.persister.removeClient()
  return true
}

/**
 * Remembers lost changes when the login expired in the browser, e.g. while the
 * computer was asleep. A refused token is gone already, see clearRefusedAuth().
 *
 * @returns {boolean} Whether changes are lost.
 */
export const markChangesLostByExpiry = () =>
  !!queryClient.getQueryData(AUTH_QUERY_KEY)?.token && markUnsavedChangesLost()

/**
 * Ends the editor session when the server refused its token, so AuthGate
 * leaves the editor, or first tells the user that changes are lost.
 *
 * @param {Object} error The Axios error.
 */
export const clearRefusedAuth = (error) => {
  const refusedToken = error.config?.headers?.['X-Auth-Token']
  const { token } = queryClient.getQueryData(AUTH_QUERY_KEY) || {}

  if (
    error.response?.data?.error?.code === INVALID_TOKEN_ERROR_CODE &&
    token &&
    token === refusedToken
  ) {
    markUnsavedChangesLost({ isSaveRefused: error.config.method === 'patch' })
    queryClient.setQueryData(AUTH_QUERY_KEY, {})
  }
}
