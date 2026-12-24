import { useQuery } from '@tanstack/react-query'

import { queryClient } from 'queryClient'
import { AUTH_CHECK_QUERY_KEY } from 'helpers/authState'
import { EDITOR_SHOWN_KEY } from 'helpers/constants/constants'

import { useAuth } from './useAuth'

/**
 * Asks the server once per page load, and when the browser restores the page,
 * whether the stored token is still valid: a logout may have revoked it. Until
 * the server confirmed it, nothing of the survey data stored in the browser may
 * be shown.
 *
 * @returns {{isLoggedIn: boolean, isConfirmed: boolean, isRechecking: boolean, isCheckFailed: boolean}}
 * isConfirmed is true when the editor can be shown, isRechecking when it was
 * shown before and may have unsaved changes, isCheckFailed when the server gave
 * no answer. It is asked again when the user returns to the tab or the
 * connection is back.
 */
export const useAuthCheck = () => {
  const { isLoggedIn, checkAuth } = useAuth()
  const isDemoMode = process.env.REACT_APP_DEMO_MODE === 'true'

  const { isSuccess, isError } = useQuery({
    queryKey: AUTH_CHECK_QUERY_KEY,
    queryFn: checkAuth,
    enabled: isLoggedIn && !isDemoMode,
    networkMode: 'always',
    // Off by default with this network mode
    refetchOnReconnect: true,
    staleTime: Infinity,
    gcTime: Infinity,
    retry: 3,
  })

  const isConfirmed = isLoggedIn && (isSuccess || isDemoMode)

  return {
    isLoggedIn,
    isConfirmed,
    isRechecking:
      isLoggedIn &&
      !isConfirmed &&
      queryClient.getQueryData([EDITOR_SHOWN_KEY]) === true,
    isCheckFailed: isLoggedIn && isError,
  }
}

export default useAuthCheck
