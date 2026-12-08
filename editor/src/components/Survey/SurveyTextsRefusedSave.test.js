import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

import { renderWithProviders, setAppState } from 'tests/testUtils'
import { STATES } from 'helpers'
import { queryClient } from 'queryClient'
import surveyData from 'helpers/data/survey-detail.json'

import { SurveyFooter } from './SurveyFooter'
import { SurveyHeader } from './SurveyHeader'

// Instead of the shared mocks' editor, which never saves: Saves on click
jest.mock('components/UIComponents', () => ({
  ...jest.requireActual('components/UIComponents'),
  ContentEditor: ({ testId, update }) => (
    <button data-testid={testId} onClick={() => update('Changed text')} />
  ),
}))

describe('Survey texts whose save is refused', () => {
  // Changes are only queued for the open survey
  beforeEach(() => queryClient.setQueryData([STATES.SURVEY], surveyData))
  afterEach(() => setAppState(STATES.HAS_SURVEY_LOCALE_UPDATE_PERMISSION, true))

  // In a wrapper: The test wrapper would replace the update prop of its child
  const renderers = {
    header: (update) =>
      renderWithProviders(
        <div>
          <SurveyHeader
            update={update}
            survey={surveyData.survey}
            allLanguages={{
              en: { description: 'English', nativedescription: 'English' },
            }}
            activeLanguage="en"
          />
        </div>
      ),
    footer: (update) =>
      renderWithProviders(
        <div>
          <SurveyFooter
            language="en"
            update={update}
            isEmpty={false}
            survey={surveyData.survey}
          />
        </div>
      ),
  }

  test.each([
    ['header', 'survey-header-welcome-description', true],
    ['header', 'survey-header-welcome-description', false],
    ['footer', 'survey-footer-end-text-content-editor', true],
    ['footer', 'survey-footer-end-text-content-editor', false],
  ])(
    'The %s shows an edit of %s only once it is queued (texts permission %s)',
    async (part, testId, hasPermission) => {
      const update = jest.fn()
      await renderers[part](update)
      // E.g. taken back by a permission reload while editing
      await setAppState(
        STATES.HAS_SURVEY_LOCALE_UPDATE_PERMISSION,
        hasPermission
      )

      await userEvent.click(await screen.findByTestId(testId))

      expect(update).toHaveBeenCalledTimes(hasPermission ? 1 : 0)
    }
  )
})
