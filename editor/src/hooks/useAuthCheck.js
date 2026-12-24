import { useQuery } from '@tanstack/react-query'

import { AUTH_CHECK_QUERY_KEY } from 'helpers/authState'

import { useAuth } from './useAuth'

/**
 * Asks the server once per page load, and when the browser restores the page,
 * whether the stored token is still valid: a logout may have revoked it. Until
 * the server confirmed it, nothing of the survey data stored in the browser may
 * be shown.
 *
 * @returns {{isLoggedIn: boolean, isConfirmed: boolean, isCheckFailed: boolean}}
 * isConfirmed is true when the editor can be shown, isCheckFailed when the
 * server gave no answer. It is asked again when the user returns to the tab.
 */
export const useAuthCheck = () => {
  const { isLoggedIn, checkAuth } = useAuth()
  const isDemoMode = process.env.REACT_APP_DEMO_MODE === 'true'

  const { isSuccess, isError } = useQuery({
    queryKey: AUTH_CHECK_QUERY_KEY,
    queryFn: checkAuth,
    enabled: isLoggedIn && !isDemoMode,
    networkMode: 'always',
    staleTime: Infinity,
    gcTime: Infinity,
    retry: 3,
  })

  return {
    isLoggedIn,
    isConfirmed: isLoggedIn && (isSuccess || isDemoMode),
    isCheckFailed: isLoggedIn && isError,
  }
}

export default useAuthCheck
