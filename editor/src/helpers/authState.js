import { queryClient } from 'queryClient'

import { readAuthInitCookie } from './readAuthInitCookie'

const AUTH_QUERY_KEY = ['auth']

const MAX_REFRESH_AGE_SECONDS = 60 * 30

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
 * Returns whether the token is old enough to be extended again: early enough
 * for a short session lifetime, too.
 *
 * @param {Object} auth The auth state.
 * @returns {boolean} Whether to refresh the token.
 */
export const isRefreshDue = (auth) =>
  Date.now() - new Date(auth.created) >=
  Math.min(MAX_REFRESH_AGE_SECONDS * 1000, getLifetimeMilliseconds(auth) / 4)

/**
 * Ends the editor session when the server refused its token, so AuthGate leads
 * to the login page.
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
    queryClient.setQueryData(AUTH_QUERY_KEY, {})
  }
}
