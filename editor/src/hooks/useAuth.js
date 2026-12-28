import { useQuery } from '@tanstack/react-query'

import { queryClient } from 'queryClient'
import { EDITOR_SHOWN_KEY } from 'helpers/constants/constants'
import {
  endExpiredLogin,
  getAuthPollInterval,
  hasExpired,
  isRefreshDue,
  toAuthState,
} from 'helpers/authState'
import { isAuthValid } from 'helpers/isAuthValid'
import {
  clearEditorUse,
  isEditorUsed,
  markEditorUsed,
} from 'helpers/userActivity'

import { useAuthService } from './'

const EXPIRED_RETRY_DELAYS_SECONDS = [1, 2, 4]

export const useAuth = () => {
  const { authService } = useAuthService()

  const { data: auth } = useQuery({
    queryKey: ['auth'],
    queryFn: async () => {
      const initData = queryClient.getQueryData(['auth']) || {}
      if (
        isAuthValid(initData) &&
        (hasExpired(initData) || (isEditorUsed() && isRefreshDue(initData)))
      ) {
        let auth = await refreshAuth()
        // Without an answer, an expired login only ends after some attempts:
        // The connection may not be ready yet after the computer woke up
        for (const seconds of EXPIRED_RETRY_DELAYS_SECONDS) {
          if (!hasExpired(auth)) {
            return auth
          }
          await new Promise((resolve) => setTimeout(resolve, seconds * 1000))
          auth = await refreshAuth()
        }
        return hasExpired(auth) ? endExpiredLogin(auth) : auth
      }
      return initData
    },
    // The login also expires without a connection
    networkMode: 'always',
    refetchOnMount: 'always',
    staleTime: Infinity,
    refetchInterval: (query) => getAuthPollInterval(query.state.data),
    // Also reports the last use of a tab that is hidden now
    refetchIntervalInBackground: true,
    meta: {
      persist: true,
    },
  })

  const setAuth = (value) => {
    return queryClient.setQueryData(['auth'], value)
  }

  const refreshAuth = async () => {
    const refreshedAuth = queryClient.getQueryData(['auth'])
    // Only the use of the editor extends the login. Without it, the server tells
    // whether another tab or the administration was used
    const isUsed = isEditorUsed()
    clearEditorUse()
    const tokenData = await authService.refresh(
      getRestHeaders(refreshedAuth),
      !isUsed
    )
    if (isUsed && !tokenData?.token) {
      markEditorUsed()
    }
    const currentAuth = queryClient.getQueryData(['auth'])
    // Keep the current state if the refresh failed or something else than the
    // server answered, or if the login ended or was replaced meanwhile
    return tokenData?.token &&
      currentAuth?.token === refreshedAuth?.token &&
      !currentAuth.isExpired
      ? toAuthState(tokenData)
      : currentAuth
  }

  // Resolves once the server confirmed or refused the token. Rejects without
  // an answer: the login is kept, but it is not known whether it is valid.
  const checkAuth = async () => {
    const uncheckedAuth = queryClient.getQueryData(['auth'])
    const checkedAuth = await refreshAuth()
    if (checkedAuth === uncheckedAuth) {
      throw new Error('The login could not be checked')
    }
    setAuth(checkedAuth)
    if (checkedAuth?.token) {
      queryClient.setQueryData([EDITOR_SHOWN_KEY], true)
    }
    return true
  }

  const getRestHeaders = (auth) => {
    return {
      'mode': 'cors',
      // Sent as a custom header instead of the standard 'Authorization'
      // header: on IIS with Windows Authentication enabled, an
      // 'Authorization' header on the request is intercepted and
      // challenged by IIS itself before it reaches the backend, causing
      // the browser to show a credential prompt (issue #20692).
      'X-Auth-Token': auth?.token,
      // ClientApplication is a custom header to
      // indicate that we are running the
      // LimeSurvey Single Page Application
      'ClientApplication':
        process.env.REACT_APP_RELEASE + '@' + process.env.REACT_APP_COMMIT_HASH,
    }
  }

  const logout = () => {
    setAuth({})
  }

  return {
    isLoggedIn: isAuthValid(auth),
    checkAuth,
    logout,
    restHeaders: getRestHeaders(auth),
    userId: auth?.userId,
    token: auth?.token,
  }
}

export default useAuth
