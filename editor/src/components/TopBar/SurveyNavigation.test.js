import { screen } from '@testing-library/react'

import 'tests/mocks'
import { renderWithProviders, setAppState } from 'tests/testUtils'
import { STATES } from 'helpers'

import { SurveyNavigation } from './SurveyNavigation'

/**
 * Sets the permissions the results pages need.
 * @param {{list: boolean, statistics: boolean}} permissions Whether the user may list the responses and see the statistics.
 * @returns {Promise<void>} Resolves after the re-render.
 */
const setResultsPermissions = async ({ list, statistics }) => {
  await setAppState(STATES.HAS_RESPONSES_LIST_PERMISSION, list)
  await setAppState(STATES.HAS_STATISTICS_READ_PERMISSION, statistics)
}

describe('SurveyNavigation', () => {
  afterEach(async () => {
    await setResultsPermissions({ list: false, statistics: false })
  })

  test('Should offer the results to users who may list the responses', async () => {
    await renderWithProviders(<SurveyNavigation surveyId="1" />)
    await setResultsPermissions({ list: true, statistics: false })

    expect(screen.getByText('Results')).toBeInTheDocument()
  })

  test('Should offer the results to users who may see the statistics', async () => {
    await renderWithProviders(<SurveyNavigation surveyId="1" />)
    await setResultsPermissions({ list: false, statistics: true })

    expect(screen.getByText('Results')).toBeInTheDocument()
  })

  test('Should hide the results from users who may neither list the responses nor see the statistics', async () => {
    await renderWithProviders(<SurveyNavigation surveyId="1" />)
    // Changing the responses alone opens neither page
    await setAppState(STATES.HAS_RESPONSES_UPDATE_PERMISSION, true)
    await setResultsPermissions({ list: false, statistics: false })

    expect(screen.getByText('Editor')).toBeInTheDocument()
    expect(screen.queryByText('Results')).toBeNull()
  })
})
