import { useQuery } from '@tanstack/react-query'

import { queryClient } from 'queryClient'
import { dayJsHelper } from 'helpers'
import { EDITOR_SHOWN_KEY } from 'helpers/constants/constants'
import {
  getAuthPollInterval,
  getRefreshAgeSeconds,
  toAuthState,
} from 'helpers/authState'

import { useAuthService } from './'

export const useAuth = () => {
  const { authService } = useAuthService()

  const { data: auth } = useQuery({
    queryKey: ['auth'],
    queryFn: async () => {
      const initData = queryClient.getQueryData(['auth']) || {}
      if (
        isLoggedIn(initData) &&
        getTokenAgeSeconds(initData) >= getRefreshAgeSeconds(initData)
      ) {
        return refreshAuth()
      }
      return initData
    },
    refetchOnMount: 'always',
    staleTime: Infinity,
    refetchInterval: (query) => getAuthPollInterval(query.state.data),
    // Work in another tab must not end the session of a hidden editor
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
    const tokenData = await authService.refresh(getRestHeaders(refreshedAuth))
    const currentAuth = queryClient.getQueryData(['auth'])
    // Keep the current state if the refresh failed, or if the login ended or
    // was replaced meanwhile
    return tokenData && currentAuth?.token === refreshedAuth?.token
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

  const isLoggedIn = (auth) => {
    return (
      process.env.REACT_APP_DEMO_MODE === 'true' ||
      (!!auth && !!auth.expires && new Date(auth.expires) >= new Date())
    )
  }

  const getTokenAgeSeconds = (auth) => {
    return dayJsHelper().diff(dayJsHelper(auth.created), 'second')
  }

  const logout = () => {
    setAuth({})
  }

  return {
    isLoggedIn: isLoggedIn(auth),
    checkAuth,
    logout,
    restHeaders: getRestHeaders(auth),
    userId: auth?.userId,
    token: auth?.token,
  }
}

export default useAuth
