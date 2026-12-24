import { useQuery } from '@tanstack/react-query'

import { queryClient } from 'queryClient'
import { dayJsHelper } from 'helpers'
import { getRefreshAgeSeconds, toAuthState } from 'helpers/authState'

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
    refetchInterval: 1000 * 60,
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
    const tokenData = await authService.refresh(
      getRestHeaders(queryClient.getQueryData(['auth']))
    )
    // Without data the refresh failed: keep the state, which was cleared
    // if the server no longer accepts the token
    return tokenData
      ? toAuthState(tokenData)
      : queryClient.getQueryData(['auth'])
  }

  // Resolves once the server confirmed or refused the token. When it could
  // not be reached, the login is kept.
  const checkAuth = async () => {
    setAuth(await refreshAuth())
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
