// Import shared mocks
import 'tests/mocks'

import { fireEvent, screen } from '@testing-library/react'

import { renderWithProviders } from 'tests/testUtils'
import { queryClient } from 'queryClient'
import { Entities, STATES } from 'helpers'
import surveyData from 'helpers/data/survey-detail.json'

import { SurveyHeader } from './SurveyHeader'

describe('SurveyHeader', () => {
  let Survey

  beforeEach(async () => {
    Survey = surveyData.survey
    queryClient.setQueryData([STATES.SURVEY], surveyData)
    queryClient.setQueryData([STATES.BUFFER], [])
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

  test.each([
    ['survey-header-welcome-description', 'description'],
    ['survey-header-welcome-title', 'welcomeText'],
  ])('Editing %s queues only the edited language setting', (testId, prop) => {
    fireEvent.input(screen.getByTestId(testId), {
      target: { textContent: 'Edited text' },
    })

    const operations = queryClient.getQueryData([STATES.BUFFER])
    expect(operations).toHaveLength(1)
    expect(operations[0].entity).toBe(Entities.languageSetting)
    expect(operations[0].props).toEqual({ en: { [prop]: 'Edited text' } })
  })
})
