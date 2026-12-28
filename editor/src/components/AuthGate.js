import { useEffect, useLayoutEffect } from 'react'
import { useIsRestoring, useQuery } from '@tanstack/react-query'
import { useParams } from 'react-router-dom'

import {
  EDITOR_SHOWN_KEY,
  UNSAVED_CHANGES_LOST_KEY,
} from 'helpers/constants/constants'
import { useAuthCheck } from 'hooks'
import { queryClient } from 'queryClient'

import { SwalAlert, URLS } from '../helpers'
import { FullPageMessage } from './UIComponents/FullPageMessage/FullPageMessage'
import { PageLoader } from './UIComponents/PageLoader/PageLoader'

// todo: discuss this with kevin .. about making this for authorized users and anonymous users.
export const AuthGate = ({ children }) => {
  const { isLoggedIn, isConfirmed, isRechecking, isCheckFailed } =
    useAuthCheck()
  const isRestoring = useIsRestoring()
  const { surveyId } = useParams()
  // Set when the login ends, see helpers/authState
  const { data: unsavedChangesLost = false } = useQuery({
    queryKey: [UNSAVED_CHANGES_LOST_KEY],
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

    // The user did not ask for this page if an open editor ends: the server then
    // keeps a page the user opened in another tab, to show it after the login
    const isEditorEnded = queryClient.getQueryData([EDITOR_SHOWN_KEY]) === true
    const redirectUrl = isEditorEnded
      ? loginUrl + (surveyId ? '&' : '?') + 'editorEnded=1'
      : loginUrl
    const redirect = () => window.location.assign(redirectUrl)
    const timeoutId = setTimeout(redirect)
    // The back button can restore this page as it was left, already redirected
    window.addEventListener('pageshow', redirect)
    return () => {
      clearTimeout(timeoutId)
      window.removeEventListener('pageshow', redirect)
    }
  }, [isRestoring, isLoggedIn, isMessageShown, loginUrl, surveyId])

  // Popups are rendered outside of the editor
  useLayoutEffect(() => {
    document.body.classList.toggle('hide-popups', isRechecking)
    return () => document.body.classList.remove('hide-popups')
  }, [isRechecking])

  // Popups stay open without the editor: They would cover the message and show
  // survey data
  useLayoutEffect(() => {
    if (!isLoggedIn) {
      SwalAlert.close()
    }
  }, [isLoggedIn])

  return (
    <>
      {/* Only hidden while the login is checked again: unmounting the editor
          would discard its unsaved changes */}
      {(isConfirmed || isRechecking) && (
        <div style={{ display: isConfirmed ? 'contents' : 'none' }}>
          {children}
        </div>
      )}
      {!isConfirmed && !isCheckFailed && !isMessageShown && <PageLoader />}
      {isCheckFailed && (
        <FullPageMessage
          icon="ri-error-warning-line"
          title={t('Sorry, we encountered an issue while fetching the data.')}
          text={t('Please try again later!')}
        />
      )}
      {isMessageShown && (
        <FullPageMessage
          icon="ri-logout-box-r-line"
          title={t('You have been logged out')}
          text={t(
            'Please log in again. Changes on this page that have not been saved yet will be lost.'
          )}
        >
          <a className="btn btn-success" href={loginUrl}>
            {t('Log in')}
          </a>
        </FullPageMessage>
      )}
    </>
  )
}

export default AuthGate
