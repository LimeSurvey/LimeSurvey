import { act, screen } from '@testing-library/react'

import 'tests/mocks'
import { renderWithProviders, setAppState } from 'tests/testUtils'
import { STATES } from 'helpers'
import { queryClient } from 'queryClient'
import surveyData from 'helpers/data/survey-detail.json'

import { SurveyOverview } from './SurveyOverview'

const mockUseStatisticsAtGlance = jest.fn()
jest.mock('hooks/useStatisticsAtGlance', () => ({
  useStatisticsAtGlance: (...args) => mockUseStatisticsAtGlance(...args),
}))
jest.mock('hooks/useSurveyArchive', () => ({
  useSurveyArchive: () => ({
    surveyArchives: [],
    fetchFilteredSurveyArchivesByBase: jest.fn(),
  }),
}))
jest.mock('shared/BrandedQRCode', () => ({ BrandedQRCode: () => null }))

const survey = surveyData.survey

const renderOverview = async ({
  statisticsRead,
  surveyUpdate,
  activation = true,
}) => {
  mockUseStatisticsAtGlance.mockReturnValue({
    statistics: { totalResponses: 3, incompleteResponses: 1 },
    refetch: jest.fn(),
    isFetching: false,
  })
  // Set after rendering: The test wrapper sets the permissions when it mounts
  await renderWithProviders(
    <SurveyOverview
      survey={survey}
      numberOfQuestions={1}
      hasSurveyActivationPermission={activation}
    />
  )
  // The test wrapper passes its loaded survey: Make that one active
  await act(async () => {
    queryClient.setQueryData([STATES.SURVEY], (loaded) => ({
      ...loaded,
      survey: { ...loaded.survey, active: true, hasResponsesTable: true },
    }))
    await new Promise((resolve) => setTimeout(resolve, 0))
  })
  await setAppState(STATES.HAS_STATISTICS_READ_PERMISSION, statisticsRead)
  await setAppState(STATES.USER_PERMISSIONS, {
    effective: { surveyUpdate },
  })
}

describe('SurveyOverview permissions', () => {
  afterEach(async () => {
    await setAppState(STATES.HAS_STATISTICS_READ_PERMISSION, true)
    await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, true)
    await setAppState(STATES.USER_PERMISSIONS, null)
  })

  test('Should show the response counts and the edit button with the permissions', async () => {
    await renderOverview({ statisticsRead: true, surveyUpdate: true })

    expect(screen.getByText('Total responses')).toBeInTheDocument()
    expect(screen.getByText('Edit survey')).toBeInTheDocument()
    expect(mockUseStatisticsAtGlance).toHaveBeenLastCalledWith(survey.sid, {
      enabled: true,
    })
  })

  test('Should neither show nor request the response counts without the statistics permission', async () => {
    await renderOverview({ statisticsRead: false, surveyUpdate: true })

    expect(screen.queryByText('Total responses')).toBeNull()
    expect(mockUseStatisticsAtGlance).toHaveBeenLastCalledWith(survey.sid, {
      enabled: false,
    })
  })

  test('Should hide the edit button without the permission to change the survey', async () => {
    await renderOverview({ statisticsRead: true, surveyUpdate: false })

    expect(screen.queryByText('Edit survey')).toBeNull()
  })

  // On an active survey, as the classic editor's stop button: Hidden without
  // the permission
  test.each([
    [true, true],
    [false, false],
  ])(
    'Should show the deactivate button with the activation permission %s',
    async (activation, isShown) => {
      await renderOverview({
        statisticsRead: true,
        surveyUpdate: true,
        activation,
      })

      expect(!!screen.queryByRole('button', { name: 'Deactivate' })).toBe(
        isShown
      )
    }
  )

  // As the classic editor: Only with the survey content update permission
  test.each([
    [true, true],
    [false, false],
  ])(
    'Should show the preview with the survey content update permission %s',
    async (surveyUpdate, isShown) => {
      await renderOverview({ statisticsRead: true, surveyUpdate })
      await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, surveyUpdate)

      expect(!!screen.queryByRole('button', { name: /Preview survey/ })).toBe(
        isShown
      )
    }
  )
})
