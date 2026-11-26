import { useNavigate } from 'react-router-dom'
import React, { useEffect } from 'react'

import { STATES } from 'helpers'
import { EFFECTIVE_PERMISSION_STATES } from 'helpers/constants/constants'
import { queryClient } from 'queryClient'
import { useAppState, useSurvey } from 'hooks'

import { languages } from '../constants'

export const StoryWrapper = ({ Story, context }) => {
  const { survey, update } = useSurvey()
  const navigate = useNavigate()
  const [, setUserDetails] = useAppState(STATES.USER_DETAIL)

  const [, setActiveLanguage] = useAppState(STATES.ACTIVE_LANGUAGE, 'en')

  const [siteSettings = {}, setSiteSettings] = useAppState(
    STATES.SITE_SETTINGS,
    { siteName: 'LimeSurvey', timezone: 'UTC', languages }
  )
  const [, setSurveyGroups] = useAppState(STATES.SURVEY_GROUPS, {})

  const [allLanguages, setAllAvailableLanguages] = useAppState(
    STATES.ALL_AVAILABLE_LANGUAGES,
    {
      en: {
        en: {
          description: 'English',
          nativedescription: 'English',
        },
      },
    }
  )

  useEffect(() => {
    // Every permission, so the components are editable unless a test says otherwise
    Object.values(EFFECTIVE_PERMISSION_STATES).forEach((state) =>
      queryClient.setQueryData(['appState', state], true)
    )
    setSiteSettings({ siteName: 'LimeSurvey', timezone: 'UTC', languages })
    setSurveyGroups({})
    setActiveLanguage('en')
    setAllAvailableLanguages({
      en: {
        en: {
          description: 'English',
          nativedescription: 'English',
        },
      },
    })
    setUserDetails({ lang: 'en' })
  }, [])

  if (survey?.sid === undefined || siteSettings.siteName === undefined) {
    return <>Loading Storybook...</>
  }

  return (
    <span data-testid="story-wrapper">
      {React.cloneElement(<Story {...context.args} />, {
        args: {
          survey,
          update,
          navigate,
          allLanguages,
        },
      })}
    </span>
  )
}
