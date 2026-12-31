import { useMemo } from 'react'
import classNames from 'classnames'
import Col from 'react-bootstrap/Col'

import { useAppState, useSurvey } from 'hooks'
import { STATES, getSurveyDateFormatsByLanguage } from 'helpers'
import { SURVEY_MENU_TITLES } from 'helpers/constants/constants'
import { canSeeSurveyPage } from 'helpers/surveyPagePermissions'

import { SurveyHeader } from './SurveyHeader'
import { SurveyFooter } from './SurveyFooter'
import { SurveyBody } from './SurveyBody'
import { SurveyLanguageSwitch } from './SurveyLanguageSwitch'
import { PlaceholderArea, PLACEHOLDER_AREAS } from 'providers/PlaceholderArea'

export const Survey = ({ id }) => {
  const [activeLanguage] = useAppState(STATES.ACTIVE_LANGUAGE)
  const [userDetails] = useAppState(STATES.USER_DETAIL)
  const [numberOfQuestions] = useAppState(STATES.NUMBER_OF_QUESTIONS, 0)
  const { survey = {}, update } = useSurvey(id)
  const [allLanguages] = useAppState(STATES.ALL_AVAILABLE_LANGUAGES)
  const [permissions] = useAppState(STATES.USER_PERMISSIONS)
  // The page is also shown for its welcome and end screens alone, as the
  // classic text elements page: The questions need their own permission
  const canSeeQuestions = canSeeSurveyPage(
    SURVEY_MENU_TITLES.listQuestions,
    null,
    permissions?.effective
  )
  const surveySettings = useMemo(() => {
    // we could pass all needed surveysettings down the tree from here so far only showNoAnswer is used here
    return {
      showNoAnswer: survey.showNoAnswer,
      preselectNoAnswer: survey.preselectNoAnswer,
      languages: survey.languages,
      dateFormats: getSurveyDateFormatsByLanguage(survey),
    }
  }, [
    survey.showNoAnswer,
    survey.preselectNoAnswer,
    survey.languages,
    survey.languageSettings,
  ])

  const surveyHasAdditionalLanguages = () => {
    // here we check if lang switch is even possible
    return survey.additionalLanguages?.trim().length !== 0
  }

  return (
    <Col
      className={classNames(
        'd-flex',
        'mx-4',
        'flex-column',
        'justify-content-center',
        'survey'
      )}
      id="survey-col"
    >
      {surveyHasAdditionalLanguages() && (
        <SurveyLanguageSwitch
          survey={survey}
          allLanguages={allLanguages[userDetails.lang]}
        />
      )}
      <PlaceholderArea type={PLACEHOLDER_AREAS.SURVEY}>
        <SurveyHeader
          update={(updated) => update(updated)}
          numberOfQuestions={numberOfQuestions}
          activeLanguage={activeLanguage}
          survey={survey}
          allLanguages={allLanguages}
        />
      </PlaceholderArea>
      {canSeeQuestions && (
        <SurveyBody
          language={activeLanguage}
          update={update}
          questionGroups={survey.questionGroups}
          surveyId={survey.sid}
          surveySettings={surveySettings}
        />
      )}
      <PlaceholderArea type={PLACEHOLDER_AREAS.SURVEY}>
        <SurveyFooter
          language={activeLanguage}
          survey={survey}
          update={(languageSettings) => update(languageSettings)}
        />
      </PlaceholderArea>
    </Col>
  )
}
