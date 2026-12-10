// Import shared mocks
import 'tests/mocks'

import { renderWithProviders, setAppState } from 'tests/testUtils'
import { STATES } from 'helpers'
import { SurveyFooter } from './SurveyFooter'
import { screen } from '@testing-library/react'
import surveyData from 'helpers/data/survey-detail.json'

describe('SurveyFooter', () => {
  beforeEach(async () => {})

  test('Survey footer should render the finish button', async () => {
    await renderWithProviders(
      <SurveyFooter
        language="en"
        update={() => {}}
        isEmpty={!surveyData.survey.questionGroups?.length}
        survey={surveyData.survey}
      />
    )

    const finishButton = await screen.findByTestId(
      'survey-footer-finish-button'
    )

    expect(finishButton).toBeInTheDocument()
  })

  test('Survey footer end text editor should use rich text toolbar mode', async () => {
    await renderWithProviders(
      <SurveyFooter
        language="en"
        update={() => {}}
        isEmpty={!surveyData.survey.questionGroups?.length}
        survey={surveyData.survey}
      />
    )

    const endTextEditor = await screen.findByTestId(
      'survey-footer-end-text-content-editor'
    )

    expect(endTextEditor.getAttribute('data-show-toolbar')).toBe('true')
    expect(endTextEditor.getAttribute('data-use-rich-text-editor')).toBe('true')
  })

  describe('end texts permission', () => {
    afterEach(async () => {
      await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, true)
      await setAppState(STATES.HAS_SURVEY_LOCALE_UPDATE_PERMISSION, true)
    })

    const renderFooter = () =>
      renderWithProviders(
        <SurveyFooter
          language="en"
          update={() => {}}
          isEmpty={false}
          survey={surveyData.survey}
        />
      )

    test('Should be editable with the texts permission only', async () => {
      await renderFooter()
      await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, false)
      await setAppState(STATES.HAS_SURVEY_LOCALE_UPDATE_PERMISSION, true)

      expect(document.querySelector('.survey-footer')).not.toHaveClass(
        'cursor-not-allowed'
      )
    })

    test('Should be locked without the texts permission', async () => {
      await renderFooter()
      await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, true)
      await setAppState(STATES.HAS_SURVEY_LOCALE_UPDATE_PERMISSION, false)

      expect(document.querySelector('.survey-footer')).toHaveClass(
        'cursor-not-allowed'
      )
    })

    // Only a preview of what participants see: It does nothing in the editor
    test('Should show the finish button without the texts permission', async () => {
      await renderFooter()
      await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, false)
      await setAppState(STATES.HAS_SURVEY_LOCALE_UPDATE_PERMISSION, false)

      expect(
        screen.getByTestId('survey-footer-finish-button')
      ).toBeInTheDocument()
    })

    test('Should show the finish button with the texts permission only', async () => {
      await renderFooter()
      await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, false)
      await setAppState(STATES.HAS_SURVEY_LOCALE_UPDATE_PERMISSION, true)

      expect(
        screen.getByTestId('survey-footer-finish-button')
      ).toBeInTheDocument()
    })
  })
})
