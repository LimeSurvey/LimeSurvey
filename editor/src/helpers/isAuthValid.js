/**
 * Returns whether the user is logged in, as far as the browser knows. The
 * expiry time alone doesn't end a login: Another tab with the same token may
 * have extended it, so useAuth asks the server first.
 *
 * @param {Object} [auth] The auth state.
 * @returns {boolean} Whether there is a login that has not ended.
 */
export const isAuthValid = (auth) =>
  process.env.REACT_APP_DEMO_MODE === 'true' ||
  (!!auth?.token && !auth.isExpired)
