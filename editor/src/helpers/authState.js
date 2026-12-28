import { persistOptions, queryClient, STORED_DATA_KEY } from 'queryClient'
import {
  SAVE_MUTATION_KEY,
  STATES,
  UNSAVED_CHANGES_LOST_KEY,
} from 'helpers/constants/constants'

import { isSaveRunning } from './network/runningSaves'
import { readAuthInitCookie } from './readAuthInitCookie'
import { markEditorUsed, onUserActivity } from './userActivity'

const AUTH_QUERY_KEY = ['auth']

// The link to log out removes the stored data before the server knows about the
// logout. Usually the login page removes it again, but a single sign-on plugin
// may skip that page.
const LOGOUT_RECHECK_DELAYS_SECONDS = [5, 30]

export const AUTH_CHECK_QUERY_KEY = ['authCheck']

const MAX_REFRESH_AGE_SECONDS = 60
const MIN_POLL_INTERVAL_MILLISECONDS = 1000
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
 * Checks the login again when another tab removes the stored survey data, as the
 * login page and the link to log out do. The editor stays visible meanwhile. If
 * its login is still valid, it stores its data again, and checks the login again
 * later: The logout may still be on its way to the server.
 *
 * @returns {Function} Stops the check.
 */
export const recheckAuthOnDataRemoval = () => {
  let timeoutIds = []

  const recheck = () =>
    queryClient.invalidateQueries({ queryKey: AUTH_CHECK_QUERY_KEY })
  const cancelRechecks = () => timeoutIds.forEach(clearTimeout)

  const handleStorage = ({ key, newValue }) => {
    if (key === STORED_DATA_KEY && newValue === null) {
      cancelRechecks()
      recheck()
      timeoutIds = LOGOUT_RECHECK_DELAYS_SECONDS.map((seconds) =>
        setTimeout(recheck, seconds * 1000)
      )
    }
  }

  window.addEventListener('storage', handleStorage)
  return () => {
    cancelRechecks()
    window.removeEventListener('storage', handleStorage)
  }
}

/**
 * Reports the use of the editor to the server, which otherwise ends the login
 * after the session lifetime. Regular use is reported by the interval of
 * useAuth, but the first one after a while at once: The login may be about to
 * expire.
 *
 * @returns {Function} Stops the reports.
 */
export const trackUserActivity = () => {
  let triedAt = -Infinity

  return onUserActivity(() => {
    markEditorUsed()
    const auth = queryClient.getQueryData(AUTH_QUERY_KEY)
    const isTriedRecently =
      Math.abs(Date.now() - triedAt) < MAX_REFRESH_AGE_SECONDS * 1000
    if (auth?.token && isRefreshDue(auth) && !isTriedRecently) {
      triedAt = Date.now()
      queryClient.refetchQueries(
        { queryKey: AUTH_QUERY_KEY },
        { cancelRefetch: false }
      )
    }
  })
}

/**
 * Returns whether a popup, dialog or form with input fields is open, e.g. the
 * image editor or the internal title in the top bar. Its input is only added to
 * the survey when the user confirms it.
 *
 * @returns {boolean} Whether there is such a popup, dialog or form.
 */
const isInputPopupOpen = () =>
  Array.from(
    document.querySelectorAll(
      '.swal2-html-container, .modal, .internal-title-form'
    )
  ).some((popup) =>
    popup.querySelector(
      ':is(input, select, textarea, [contenteditable="true"]):not(:disabled, [readonly])'
    )
  )

/**
 * Returns whether a panel of the editor, e.g. the condition designer, has input
 * that is only added to the survey when the user applies it.
 *
 * @returns {boolean} Whether there is such a panel.
 */
const isUnappliedPanelOpen = () =>
  document.querySelector('[data-unapplied-changes="true"]') !== null

/**
 * Returns the age at which a token is refreshed if the editor was used: The
 * server ends the login one session lifetime after the last use it knows.
 *
 * @param {Object} auth The auth state.
 * @returns {number} The age in seconds.
 */
export const getRefreshAgeSeconds = (auth) =>
  Math.min(MAX_REFRESH_AGE_SECONDS, getLifetimeMilliseconds(auth) / 1000 / 4)

/**
 * Returns whether the token is old enough to be refreshed again.
 *
 * @param {Object} auth The auth state.
 * @returns {boolean} Whether the use of the editor can be reported.
 */
export const isRefreshDue = (auth) =>
  Date.now() - new Date(auth.created) >= getRefreshAgeSeconds(auth) * 1000

/**
 * Returns how often to check whether the token has to be refreshed or has
 * expired: also in time in a very short session.
 *
 * @param {Object} [auth] The auth state, empty when not logged in.
 * @returns {number} The interval in milliseconds.
 */
export const getAuthPollInterval = (auth) =>
  auth?.expires
    ? Math.min(
        MAX_POLL_INTERVAL_MILLISECONDS,
        Math.max(
          MIN_POLL_INTERVAL_MILLISECONDS,
          getRefreshAgeSeconds(auth) * 1000
        )
      )
    : MAX_POLL_INTERVAL_MILLISECONDS

/**
 * Remembers that changes of the open editor are lost, if there are unsaved ones
 * when the login ends, so AuthGate tells the user.
 *
 * @param {Object} [options] The options.
 * @param {boolean} [options.isSaveRefused] Whether the server refused a save.
 * @returns {boolean} Whether changes are lost: a save was refused, or one is
 *   running or waiting, or a popup with input or a panel with changes that are
 *   not applied is open.
 */
const markUnsavedChangesLost = ({ isSaveRefused = false } = {}) => {
  // Not while the login is checked again after the browser restored the page:
  // the browser already warned about unsaved changes when the user left it
  const isEditorOpen = queryClient.getQueryData(AUTH_CHECK_QUERY_KEY) === true
  const hasUnsavedChanges =
    isSaveRefused ||
    isSaveRunning() ||
    // Also counts changes that wait for a connection
    queryClient.isMutating({ mutationKey: [SAVE_MUTATION_KEY] }) > 0 ||
    queryClient.getQueryData(['appState', STATES.IS_PATCH_SURVEY_RUNNING]) ===
      true ||
    queryClient.getQueryData([STATES.BUFFER])?.length > 0 ||
    isInputPopupOpen() ||
    isUnappliedPanelOpen()

  if (!isEditorOpen || !hasUnsavedChanges) {
    return false
  }
  queryClient.setQueryData([UNSAVED_CHANGES_LOST_KEY], true)
  return true
}

/**
 * Returns whether the token has passed its expiry time. Another tab with the
 * same token may have extended it, so only the server knows whether it is valid.
 *
 * @param {Object} [auth] The auth state.
 * @returns {boolean} Whether there is such a token.
 */
export const hasExpired = (auth) =>
  !!auth?.token && new Date(auth.expires) < new Date()

/**
 * Ends the editor session when the login expired and the server gave no answer.
 * Like clearRefusedAuth(), but called before the auth state changes: Open
 * dialogs are gone afterwards.
 *
 * @param {Object} auth The auth state.
 * @returns {Object} The new auth state, see isAuthValid().
 */
export const endExpiredLogin = (auth) => {
  markUnsavedChangesLost()
  persistOptions.persister.removeClient()
  return { ...auth, isExpired: true }
}

/**
 * Ends the editor session when the server refused its token, so AuthGate
 * leaves the editor, or first tells the user that changes are lost. Also
 * removes the stored survey data.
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
    markUnsavedChangesLost({
      isSaveRefused: error.config.method === 'patch' || !!error.config.isSave,
    })
    queryClient.setQueryData(AUTH_QUERY_KEY, {})
    persistOptions.persister.removeClient()
  }
}
