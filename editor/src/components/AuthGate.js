import { useEffect } from 'react'
import { useIsRestoring } from '@tanstack/react-query'
import { useParams } from 'react-router-dom'

import { useAuthCheck } from 'hooks'

import { URLS } from '../helpers'
import { PageLoader } from './UIComponents/PageLoader/PageLoader'

// todo: discuss this with kevin .. about making this for authorized users and anonymous users.
export const AuthGate = ({ children }) => {
  const { isLoggedIn, isConfirmed } = useAuthCheck()
  const isRestoring = useIsRestoring()
  const { surveyId } = useParams()

  // React strict-mode runs effects twice: the timeout makes sure that only
  // the last run redirects
  useEffect(() => {
    if (isRestoring || isLoggedIn) {
      return
    }

    const redirect = () => {
      window.location.assign(
        surveyId ? URLS.SURVEY_OVERVIEW + '?surveyid=' + surveyId : URLS.ADMIN
      )
    }
    const timeoutId = setTimeout(redirect)
    // The back button can restore this page as it was left, already redirected
    window.addEventListener('pageshow', redirect)
    return () => {
      clearTimeout(timeoutId)
      window.removeEventListener('pageshow', redirect)
    }
  }, [isRestoring, isLoggedIn, surveyId])

  if (isConfirmed) {
    return children
  }

  return <PageLoader />
}

export default AuthGate
