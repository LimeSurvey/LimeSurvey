// Import shared mocks
import 'tests/mocks'

import { screen } from '@testing-library/react'

import { renderWithProviders, setAppState } from 'tests/testUtils'
import { STATES } from 'helpers'
import surveyData from 'helpers/data/survey-detail.json'

import { SurveyHeader } from './SurveyHeader'

describe('SurveyHeader', () => {
  let Survey

  beforeEach(async () => {
    Survey = surveyData.survey
    await renderWithProviders(
      <SurveyHeader
        update={() => {}}
        survey={Survey}
        allLanguages={{
          en: {
            description: 'English',
            nativedescription: 'English',
          },
        }}
        activeLanguage="en"
      />
    )
  })

  test('Should have language switch select', async () => {
    const languageSelect = screen.getByTestId('language-change-select')
    expect(languageSelect).toBeInTheDocument()
  })
})

describe('SurveyHeader start survey button', () => {
  // The welcome screen is survey text: It follows the texts permission
  const renderHeader = async (locale) => {
    await renderWithProviders(
      <SurveyHeader
        update={() => {}}
        survey={surveyData.survey}
        allLanguages={{
          en: { description: 'English', nativedescription: 'English' },
        }}
        activeLanguage="en"
      />
    )
    await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, false)
    await setAppState(STATES.HAS_SURVEY_LOCALE_UPDATE_PERMISSION, locale)
  }

  afterEach(async () => {
    await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, true)
    await setAppState(STATES.HAS_SURVEY_LOCALE_UPDATE_PERMISSION, true)
  })

  test('Should be hidden without the texts permission', async () => {
    await renderHeader(false)

    // The hint refers to the button, so it's hidden with it
    expect(document.querySelector('.start-button')).toBeNull()
    expect(document.querySelector('.or-press-enter-text')).toBeNull()
  })

  test('Should be shown with the texts permission only', async () => {
    await renderHeader(true)

    expect(document.querySelector('.start-button')).toBeEnabled()
  })
})
