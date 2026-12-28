import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

import 'tests/mocks'
import {
  renderWithProviders,
  setAppState,
  setSurveyUpdatePermission,
} from 'tests/testUtils'
import { STATES } from 'helpers'
import { persistOptions, queryClient } from 'queryClient'

import { AddQuestion } from './AddQuestion'

describe('AddQuestion', () => {
  afterEach(async () => {
    await setSurveyUpdatePermission(true)
    await setAppState(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION, true)
    await setAppState(STATES.IS_SURVEY_ACTIVE, false)
  })

  test('shows the add button with the content permissions', async () => {
    await renderWithProviders(<AddQuestion />)

    expect(screen.getByTestId('add-question-button')).toBeEnabled()
  })

  test('hides the add button without the content create permission, also with the update permission', async () => {
    await renderWithProviders(<AddQuestion />)
    await setSurveyUpdatePermission(true)
    await setAppState(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION, false)

    expect(screen.queryByTestId('add-question-button')).toBeNull()
  })

  test('shows the add button with only the content create permission', async () => {
    await renderWithProviders(<AddQuestion />)
    await setSurveyUpdatePermission(false)
    await setAppState(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION, true)

    expect(screen.getByTestId('add-question-button')).toBeEnabled()
  })

  test('keeps the add button visible but disabled on an active survey', async () => {
    await renderWithProviders(<AddQuestion />)
    await setAppState(STATES.IS_SURVEY_ACTIVE, true)

    expect(screen.getByTestId('add-question-button')).toBeDisabled()
  })

  test('names the add button after its group', async () => {
    await renderWithProviders(<AddQuestion groupName="Demographics" />)

    expect(
      screen.getByRole('button', { name: 'Add question to group Demographics' })
    ).toBeInTheDocument()
  })

  test('names the add button without a group', async () => {
    await renderWithProviders(<AddQuestion />)

    expect(
      screen.getByRole('button', { name: 'Add question' })
    ).toBeInTheDocument()
  })

  test('does not keep the add button that opened the inserter after a reload', async () => {
    await renderWithProviders(<AddQuestion />)
    await userEvent.click(screen.getByTestId('add-question-button'))

    const query = queryClient
      .getQueryCache()
      .find({ queryKey: ['appState', STATES.QUESTION_INSERTER_OPENER] })

    expect(query.state.data).toBeTruthy()
    expect(persistOptions.dehydrateOptions.shouldDehydrateQuery(query)).toBe(
      false
    )
  })
})
