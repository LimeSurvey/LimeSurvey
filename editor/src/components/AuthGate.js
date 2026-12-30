import { useAuth } from 'hooks'
import { useEffect } from 'react'
import { useParams } from 'react-router-dom'

import { URLS } from '../helpers'
import { Loader } from './UIComponents/Loader/Loader'

// todo: discuss this with kevin .. about making this for authorized users and anonymous users.
export const AuthGate = ({ children }) => {
  const { isLoggedIn } = useAuth()
  const { surveyId } = useParams()

  // React strict-mode can cause useEffect to run multiple times
  // - even when there are no changes in dependencies, to ensure we
  // - only redirect after the final call of the useEffect callback
  // - use setTimeout to delay executing our effect code until
  // - the final call of the useEffect callback
  useEffect(() => {
    if (isLoggedIn) {
      return
    }

    const redirect = () =>
      window.location.assign(
        surveyId ? URLS.SURVEY_OVERVIEW + '?surveyid=' + surveyId : URLS.ADMIN
      )
    const timeoutId = setTimeout(redirect, 1000)
    // The back button can restore this page as it was left, already redirected
    window.addEventListener('pageshow', redirect)
    return () => {
      clearTimeout(timeoutId)
      window.removeEventListener('pageshow', redirect)
    }
  }, [isLoggedIn, surveyId])

  return isLoggedIn ? children : <Loader fullPage showBranding />
}

export default AuthGate
