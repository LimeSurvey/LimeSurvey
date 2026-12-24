import { useQuery } from '@tanstack/react-query'

import { AUTH_CHECK_QUERY_KEY } from 'helpers/authState'

import { useAuth } from './useAuth'

/**
 * Asks the server once per page load, and when the
 * browser restores the page, whether the stored token is still valid:
 * a logout may have revoked it. Until then nothing of the survey data stored
 * in the browser may be shown.
 *
 * @returns {{isLoggedIn: boolean, isConfirmed: boolean}} isConfirmed is true
 * when the editor can be shown.
 */
export const useAuthCheck = () => {
  const { isLoggedIn, checkAuth } = useAuth()
  const isDemoMode = process.env.REACT_APP_DEMO_MODE === 'true'

  const { isFetched } = useQuery({
    queryKey: AUTH_CHECK_QUERY_KEY,
    queryFn: checkAuth,
    enabled: isLoggedIn && !isDemoMode,
    networkMode: 'always',
    staleTime: Infinity,
    gcTime: Infinity,
    retry: false,
  })

  return { isLoggedIn, isConfirmed: isLoggedIn && (isFetched || isDemoMode) }
}

export default useAuthCheck
