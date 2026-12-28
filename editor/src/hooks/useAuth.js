import { useQuery } from '@tanstack/react-query'

import { queryClient } from 'queryClient'
import { isRefreshDue, toAuthState } from 'helpers/authState'

import { useAuthService } from './'

export const useAuth = () => {
  const { authService } = useAuthService()

  const { data: auth } = useQuery({
    queryKey: ['auth'],
    queryFn: async () => {
      const initData = queryClient.getQueryData(['auth']) || {}
      return isLoggedIn(initData) && isRefreshDue(initData)
        ? refreshAuth()
        : initData
    },
    refetchOnMount: 'always',
    staleTime: Infinity,
    refetchInterval: 1000 * 60,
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
    // Keep the current state if the refresh failed or something else than the
    // server answered, or if the login ended or was replaced meanwhile
    return tokenData?.token && currentAuth?.token === refreshedAuth?.token
      ? toAuthState(tokenData)
      : currentAuth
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

  const logout = () => {
    setAuth({})
  }

  return {
    isLoggedIn: isLoggedIn(auth),
    logout,
    restHeaders: getRestHeaders(auth),
    userId: auth?.userId,
    token: auth?.token,
  }
}

export default useAuth
