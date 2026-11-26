// Import shared mocks
import 'tests/mocks'

import { screen } from '@testing-library/react'

import { renderWithProviders } from 'tests/testUtils'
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
  // The header reads the update permission from the survey data. The test
  // wrapper passes its own survey prop, so a wrapper component ignores it.
  const renderHeader = (hasSurveyUpdatePermission) => {
    const Header = () => (
      <SurveyHeader
        update={() => {}}
        survey={{ ...surveyData.survey, hasSurveyUpdatePermission }}
        allLanguages={{
          en: { description: 'English', nativedescription: 'English' },
        }}
        activeLanguage="en"
      />
    )

    return renderWithProviders(<Header />)
  }

  test('Should be hidden without survey update permission', async () => {
    await renderHeader(false)

    // The hint refers to the button, so it's hidden with it
    expect(document.querySelector('.start-button')).toBeNull()
    expect(document.querySelector('.or-press-enter-text')).toBeNull()
  })

  test('Should be shown with survey update permission', async () => {
    await renderHeader(true)

    expect(document.querySelector('.start-button')).toBeEnabled()
  })
})
