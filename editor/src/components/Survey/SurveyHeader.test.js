// Import shared mocks
import 'tests/mocks'

import { fireEvent, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

import { renderWithProviders, setAppState } from 'tests/testUtils'
import { queryClient } from 'queryClient'
import { Entities, STATES } from 'helpers'
import { getQuestionTypeInfo } from 'components/QuestionTypes/getQuestionTypeInfo'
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

  // Only a preview of what participants see: It does nothing in the editor
  test('Should be shown without the texts permission', async () => {
    await renderHeader(false)

    expect(document.querySelector('.start-button')).toBeInTheDocument()
    expect(document.querySelector('.or-press-enter-text')).toBeInTheDocument()
  })

  test('Should be shown with the texts permission only', async () => {
    await renderHeader(true)

    expect(document.querySelector('.start-button')).toBeEnabled()
  })
})

describe('SurveyHeader welcome screen settings', () => {
  /**
   * Renders the header with the given permissions, and clicks it.
   * @param {{texts: boolean, settings: boolean}} permissions Whether the user may change the survey texts and settings.
   * @returns {Promise<void>} Resolves after the click.
   */
  const clickHeaderWith = async ({ texts, settings }) => {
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
    await setAppState(STATES.HAS_SURVEY_LOCALE_UPDATE_PERMISSION, texts)
    await setAppState(STATES.HAS_SURVEY_SETTINGS_UPDATE_PERMISSION, settings)
    queryClient.setQueryData([STATES.FOCUSED_ENTITY], {})

    fireEvent.click(screen.getByTestId('survey-header-section'))
  }
  const getFocusedType = () =>
    queryClient.getQueryData([STATES.FOCUSED_ENTITY])?.focused?.info?.type

  afterEach(async () => {
    await setAppState(STATES.HAS_SURVEY_LOCALE_UPDATE_PERMISSION, true)
    await setAppState(STATES.HAS_SURVEY_SETTINGS_UPDATE_PERMISSION, true)
  })

  test('Should open them with the settings permission only', async () => {
    await clickHeaderWith({ texts: false, settings: true })

    expect(getFocusedType()).toBe(getQuestionTypeInfo().WELCOME_SCREEN.type)
  })

  test('Should not open them without the texts and the settings permission', async () => {
    await clickHeaderWith({ texts: false, settings: false })

    expect(getFocusedType()).toBeUndefined()
  })

  test.each([
    [true, false],
    [false, true],
  ])(
    'Should only show the no permission hint on the section without the texts and the settings permission (settings %s)',
    async (settings, showsHint) => {
      await clickHeaderWith({ texts: false, settings })

      await userEvent.hover(screen.getByTestId('survey-header-section'))

      if (showsHint) {
        expect(await screen.findByText('No permission.')).toBeInTheDocument()
      } else {
        await new Promise((resolve) => setTimeout(resolve, 50))
        expect(screen.queryByText('No permission.')).toBeNull()
      }
    }
  )
})

describe('SurveyHeader turned off', () => {
  const renderHeader = (showWelcome) =>
    renderWithProviders(
      // The wrapper passes its own survey to the component it wraps directly
      <div>
        <SurveyHeader
          update={() => {}}
          survey={{ ...surveyData.survey, showWelcome }}
          allLanguages={{
            en: { description: 'English', nativedescription: 'English' },
          }}
          activeLanguage="en"
        />
      </div>
    )

  // Turned off, it's shown like the questions: Readable, and without the
  // disabled class (which also blocks clicks) editable for users who may
  // change it
  test.each([false, true])(
    'Should not fade the welcome screen when show welcome is %s',
    async (showWelcome) => {
      await renderHeader(showWelcome)

      expect(screen.getByTestId('survey-header-section')).not.toHaveClass(
        'inactive-section-header'
      )
      expect(
        document.querySelector('.survey-header-container')
      ).not.toHaveClass('disabled')
    }
  )
})
