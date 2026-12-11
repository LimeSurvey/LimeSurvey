import React, { useEffect, useState } from 'react'
import { useLocation, useParams } from 'react-router-dom'

import { getQuestionTypeInfo } from 'components/QuestionTypes'
import { SiteSettingsService } from 'services'
import {
  useAppState,
  useFocused,
  useSurvey,
  useSurveyGroupsService,
  useSetAllLanguages,
  useTranslationsService,
} from 'hooks'
import {
  EntitiesType,
  STATES,
  getApiUrl,
  getGroupById,
  getQuestionById,
  getSyncedFocusState,
} from 'helpers'
import { queryClient } from 'queryClient'

import { identifyAndReportMissingTranslations } from '../../i18n/scripts/identifyAndReportMissingTranslations'

export const EditorContextController = ({ children }) => {
  const { surveyId } = useParams()
  const location = useLocation()

  const { survey = {}, update } = useSurvey(surveyId)
  const { unFocus, setFocused } = useFocused()
  const { fetchAllLanguages } = useSetAllLanguages()
  const { surveyGroupsService } = useSurveyGroupsService()
  const { translationsService } = useTranslationsService()

  const [navigatedSurveyId, setNavigatedSurveyId] = useState(null)
  const hasNavigated =
    !!survey.sid && navigatedSurveyId?.toString() === survey.sid.toString()

  const [, setAttributeDescriptions] = useAppState(
    STATES.ATTRIBUTE_DESCRIPTIONS,
    {}
  )
  const [, setIsSurveyActive] = useAppState(STATES.IS_SURVEY_ACTIVE, false)
  const [, setCodeToQuestion] = useAppState(STATES.CODE_TO_QUESTION, {})
  const [, setSaveStatue] = useAppState(STATES.SAVE_STATUS, {})
  const [, setNumberOfQuestions] = useAppState(STATES.NUMBER_OF_QUESTIONS, 0)
  const [, setSiteSettings] = useAppState(STATES.SITE_SETTINGS, {})
  const [, setSurveyGroups] = useAppState(STATES.SURVEY_GROUPS, {})
  const [, setActiveLanguage] = useAppState(
    STATES.ACTIVE_LANGUAGE,
    survey.language
  )
  const [userDetails] = useAppState(STATES.USER_DETAIL)

  // Survey Metadata & State Calculation
  useEffect(() => {
    setSaveStatue('')
    setAttributeDescriptions(survey?.attributeDescriptions || {})
    if (survey.sid) fetchAllLanguages(survey.languages)
  }, [survey.sid])

  useEffect(() => {
    setIsSurveyActive(survey?.active)
  }, [survey.sid, survey?.active])

  useEffect(() => {
    if (!survey?.questionGroups) {
      return
    }
    const codeToQuestion = {}
    let questionNumber = 1
    for (const questionGroup of survey.questionGroups) {
      for (const question of questionGroup.questions) {
        if (question.title) {
          codeToQuestion[question.title] = {
            question: { ...question, questionNumber },
          }
        }

        questionNumber++
      }
    }
    setCodeToQuestion(codeToQuestion)
  }, [survey.questionGroups, survey.sid])

  useEffect(() => {
    let numberOfQuestions = 0
    if (!survey?.questionGroups) {
      return
    }

    for (const questionGroup of survey.questionGroups) {
      numberOfQuestions += questionGroup.questions.length
    }

    // The server sends only the number of the questions the user may not see
    setNumberOfQuestions(survey.questionCount ?? numberOfQuestions)
  }, [survey.questionGroups, survey.questionCount])

  // New Survey Initialization
  useEffect(() => {
    if (!survey.questionGroups || !survey.newSurvey) {
      return
    }
    if (survey?.questionGroups[0]?.questions?.length === 1) {
      setFocused(survey?.questionGroups[0].questions[0], 0, 0)
      update({ newSurvey: false })
    }
  }, [survey.newSurvey])

  // URL Deep Linking & Focus Management
  useEffect(() => {
    // prevent browser auto scroll onPageLoad
    if ('scrollRestoration' in history) {
      history.scrollRestoration = 'manual'
    }

    if (!survey.sid || hasNavigated) {
      return
    }

    setNavigatedSurveyId(survey.sid)
    unFocus()

    const query = new URLSearchParams(location.search)
    const queryKey = query.keys().next().value
    const queryValue = +query.get(queryKey)

    if (queryKey === EntitiesType.welcomeScreen) {
      setFocused(
        { info: getQuestionTypeInfo().WELCOME_SCREEN },
        undefined,
        undefined,
        false
      )
    } else if (queryKey === EntitiesType.endScreen) {
      setFocused(
        { info: getQuestionTypeInfo().END_SCREEN },
        undefined,
        undefined,
        false
      )
    } else if (queryValue) {
      if (queryKey === EntitiesType.question) {
        const questionInfo = getQuestionById(queryValue, survey)
        setFocused(
          questionInfo.question,
          questionInfo.groupIndex,
          questionInfo.questionIndex,
          false
        )
      } else if (queryKey === EntitiesType.group) {
        const groupInfo = getGroupById(queryValue, survey)
        setFocused(groupInfo.group, groupInfo.index, undefined, false)
      }
    } else {
      unFocus()
    }
  }, [survey.sid])

  // Keep the focus in sync with the survey: Update the stored indexes when
  // groups or questions move, and remove the focus when the entity is gone
  useEffect(() => {
    // Wait for the deep link handling, it sets the initial focus
    if (!hasNavigated) {
      return
    }

    const syncedFocusState = getSyncedFocusState(
      queryClient.getQueryData([STATES.FOCUSED_ENTITY]),
      survey
    )

    if (syncedFocusState === null) {
      unFocus()
    } else if (syncedFocusState) {
      queryClient.setQueryData([STATES.FOCUSED_ENTITY], syncedFocusState)
    }
  }, [survey.questionGroups, hasNavigated])

  // Settings: The survey update permission is set by PermissionsProvider
  useEffect(() => {
    setActiveLanguage(survey.language)
  }, [survey.sid, survey.language])

  useEffect(() => {
    if (
      process.env.REACT_APP_DEMO_MODE === 'true' ||
      process.env.STORYBOOK_DEV === 'true'
    ) {
      setSiteSettings({ siteName: 'LimeSurvey', timezone: 'UTC' })
      return
    }
    const siteSettingsService = new SiteSettingsService(getApiUrl())
    siteSettingsService.getSiteData().then((result) => {
      if (result) {
        setSiteSettings(result)
      }
    })
    surveyGroupsService.getSurveyGroups().then((result) => {
      if (result?.data) {
        setSurveyGroups(result.data)
      }
    })
  }, [])

  // Translations report logic
  useEffect(() => {
    let missingTranslationTimeOut
    // Check if we're in DEV_MODE
    if (
      process.env.NODE_ENV === 'development' &&
      userDetails &&
      userDetails.lang
    ) {
      // Set a new timer
      missingTranslationTimeOut = setTimeout(async () => {
        await identifyAndReportMissingTranslations(
          translationsService,
          userDetails.lang
        )
      }, 30000) // 30 seconds debounce
    }

    // Cleanup function
    return () => {
      clearTimeout(missingTranslationTimeOut)
    }
  }, [userDetails.lang])

  return <>{children}</>
}
