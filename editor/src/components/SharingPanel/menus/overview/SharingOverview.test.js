import { render, screen } from '@testing-library/react'

import { STATES } from 'helpers'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'

import { SharingOverview } from './SharingOverview'

global.t = (key) => key

// On a direct page load, the survey is still empty when the page first renders
let mockSurvey = {}
jest.mock('hooks/useSurvey', () => ({
  useSurvey: () => ({ survey: mockSurvey, update: jest.fn() }),
}))
const mockFetchAllLanguages = jest.fn()
jest.mock('hooks/useSetAllLanguages', () => ({
  useSetAllLanguages: () => ({ fetchAllLanguages: mockFetchAllLanguages }),
}))
// The cards aren't part of these tests
jest.mock('./AliasSettingsCard', () => ({ AliasSettingsCard: () => null }))
jest.mock('./QRCodeCard', () => ({ QRCodeCard: () => null }))
jest.mock('./SocialMediaCard', () => ({ SocialMediaCard: () => null }))
jest.mock('./ParticipantsListCard', () => ({
  ParticipantsListCard: () => null,
}))
jest.mock('./LanguageSelector', () => ({
  LanguageSelector: ({ selectedLanguage }) => (
    <p>Selected language: {selectedLanguage ?? 'none'}</p>
  ),
}))

const renderOverview = (activeLanguage) => {
  const client = new QueryClient()
  client.setQueryData(['appState', STATES.ACTIVE_LANGUAGE], activeLanguage)
  client.setQueryData(['appState', STATES.ALL_AVAILABLE_LANGUAGES], {})
  client.setQueryData(['appState', STATES.USER_DETAIL], { lang: 'en' })
  render(
    <MemoryRouter>
      <QueryClientProvider client={client}>
        <SharingOverview />
      </QueryClientProvider>
    </MemoryRouter>
  )
}

describe('SharingOverview', () => {
  beforeEach(() => {
    mockSurvey = {}
  })

  test('Should wait for the survey instead of crashing on a direct page load', () => {
    renderOverview(undefined)

    expect(screen.getByRole('status')).toBeInTheDocument()
    expect(
      screen.queryByText('Share your survey and collect responses')
    ).toBeNull()
  })

  describe('with the survey loaded', () => {
    beforeEach(() => {
      mockSurvey = {
        sid: 1,
        language: 'en',
        additionalLanguages: 'de',
        languageSettings: { en: {}, de: {} },
      }
    })

    test("Should select the survey's base language when the editor has no language yet", () => {
      renderOverview(undefined)

      expect(screen.getByText('Selected language: en')).toBeInTheDocument()
    })

    test('Should select the base language when the editor language is still empty', () => {
      // A survey without additional languages, as on a direct page load
      mockSurvey = { ...mockSurvey, additionalLanguages: '' }
      renderOverview('')

      expect(screen.getByText('Selected language: en')).toBeInTheDocument()
    })

    test("Should select the editor's language when the survey has it", () => {
      renderOverview('de')

      expect(screen.getByText('Selected language: de')).toBeInTheDocument()
    })

    test('Should load the names of the survey languages', () => {
      renderOverview('')

      expect(mockFetchAllLanguages).toHaveBeenCalledWith(['en', 'de'])
    })

    test('Should select the base language when the editor has the language of another survey', () => {
      renderOverview('fr')

      expect(screen.getByText('Selected language: en')).toBeInTheDocument()
    })
  })
})
