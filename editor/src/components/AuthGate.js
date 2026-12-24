import { useEffect } from 'react'
import { useIsRestoring, useQuery } from '@tanstack/react-query'
import { useParams } from 'react-router-dom'

import { UNSAVED_CHANGES_LOST_QUERY_KEY } from 'helpers/authState'
import { useAuthCheck } from 'hooks'

import { URLS } from '../helpers'
import { PageLoader } from './UIComponents/PageLoader/PageLoader'

const FullPageMessage = ({ title, text, children }) => (
  <div
    className="d-flex vh-100 flex-column justify-content-center align-items-center"
    role="alert"
  >
    <h1>{title}</h1>
    <p>{text}</p>
    {children}
  </div>
)

// todo: discuss this with kevin .. about making this for authorized users and anonymous users.
export const AuthGate = ({ children }) => {
  const { isLoggedIn, isConfirmed, isCheckFailed } = useAuthCheck()
  const isRestoring = useIsRestoring()
  const { surveyId } = useParams()
  // Set by clearRefusedAuth()
  const { data: unsavedChangesLost = false } = useQuery({
    queryKey: UNSAVED_CHANGES_LOST_QUERY_KEY,
    queryFn: () => false,
    enabled: false,
  })
  const isMessageShown = !isLoggedIn && unsavedChangesLost
  const loginUrl = surveyId
    ? URLS.SURVEY_OVERVIEW + '?surveyid=' + surveyId
    : URLS.ADMIN

  // React strict-mode runs effects twice: the timeout makes sure that only
  // the last run redirects
  useEffect(() => {
    if (isRestoring || isLoggedIn || isMessageShown) {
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
  }, [isRestoring, isLoggedIn, isMessageShown, loginUrl])

  if (isConfirmed) {
    return children
  }

  if (isCheckFailed) {
    return (
      <FullPageMessage
        title={t('Sorry, we encountered an issue while fetching the data.')}
        text={t('Please try again later!')}
      />
    )
  }

  if (isMessageShown) {
    return (
      <FullPageMessage
        title={t('You have been logged out')}
        text={t(
          'Please log in again. Changes on this page that have not been saved yet will be lost.'
        )}
      >
        <a className="btn btn-primary" href={loginUrl}>
          {t('Log in')}
        </a>
      </FullPageMessage>
    )
  }

  return <PageLoader />
}

export default AuthGate
