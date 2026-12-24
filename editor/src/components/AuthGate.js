import { useEffect, useLayoutEffect } from 'react'
import { useIsRestoring } from '@tanstack/react-query'
import { useParams } from 'react-router-dom'

import { useAuthCheck } from 'hooks'

import { URLS } from '../helpers'
import { PageLoader } from './UIComponents/PageLoader/PageLoader'

// todo: discuss this with kevin .. about making this for authorized users and anonymous users.
export const AuthGate = ({ children }) => {
  const { isLoggedIn, isConfirmed, isRechecking, isCheckFailed } =
    useAuthCheck()
  const isRestoring = useIsRestoring()
  const { surveyId } = useParams()
  const loginUrl = surveyId
    ? URLS.SURVEY_OVERVIEW + '?surveyid=' + surveyId
    : URLS.ADMIN

  // React strict-mode runs effects twice: the timeout makes sure that only
  // the last run redirects
  useEffect(() => {
    if (isRestoring || isLoggedIn) {
      return
    }

    const redirect = () => window.location.assign(loginUrl)
    const timeoutId = setTimeout(redirect)
    // The back button can restore this page as it was left, already redirected
    window.addEventListener('pageshow', redirect)
    return () => {
      clearTimeout(timeoutId)
      window.removeEventListener('pageshow', redirect)
    }
  }, [isRestoring, isLoggedIn, loginUrl])

  // Popups are rendered outside of the editor
  useLayoutEffect(() => {
    document.body.classList.toggle('hide-popups', isRechecking)
    return () => document.body.classList.remove('hide-popups')
  }, [isRechecking])

  return (
    <>
      {/* Only hidden while the login is checked again: unmounting the editor
          would discard its unsaved changes */}
      {(isConfirmed || isRechecking) && (
        <div style={{ display: isConfirmed ? 'contents' : 'none' }}>
          {children}
        </div>
      )}
      {!isConfirmed && !isCheckFailed && <PageLoader />}
      {isCheckFailed && (
        <div
          className="d-flex vh-100 flex-column justify-content-center align-items-center"
          role="alert"
        >
          <h1>
            {t('Sorry, we encountered an issue while fetching the data.')}
          </h1>
          <p>{t('Please try again later!')}</p>
        </div>
      )}
    </>
  )
}

export default AuthGate
