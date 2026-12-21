import { Dropdown } from 'react-bootstrap'
import { L10ns, RemoveHTMLTagsInString } from 'helpers'

// Returns the survey's title in the active language, or in its base language
const getSurveyTitle = (survey, activeLanguage) =>
  RemoveHTMLTagsInString(
    L10ns({
      prop: 'title',
      language: activeLanguage,
      l10ns: survey.languageSettings,
    }) ||
      L10ns({
        prop: 'title',
        language: survey.language,
        l10ns: survey.languageSettings,
      })
  )

export const SurveyListComponent = ({
  surveyId,
  surveyList,
  activeLanguage,
  handleSurveySwitch,
}) => {
  return (
    <Dropdown
      className="survey-switch-dropdown"
      // Opens to the left, under the survey title
      align="end"
      onSelect={(sid) => {
        if (String(sid) !== String(surveyId)) {
          handleSurveySwitch(sid)
        }
      }}
    >
      <Dropdown.Toggle
        variant="link"
        className="survey-switch-toggle"
        aria-label={t('Surveys')}
        data-testid="survey-switch-toggle"
      >
        <i className="ri-arrow-down-s-line" aria-hidden="true" />
      </Dropdown.Toggle>
      <Dropdown.Menu className="survey-switch-menu">
        {surveyList.map((survey) => {
          const isCurrent = String(survey.sid) === String(surveyId)
          return (
            <Dropdown.Item
              key={survey.sid}
              as="button"
              eventKey={survey.sid}
              active={isCurrent}
              aria-current={isCurrent ? 'page' : undefined}
            >
              {getSurveyTitle(survey, activeLanguage)}
            </Dropdown.Item>
          )
        })}
      </Dropdown.Menu>
    </Dropdown>
  )
}
