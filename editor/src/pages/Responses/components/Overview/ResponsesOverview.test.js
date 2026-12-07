import { act, screen } from '@testing-library/react'

import { renderWithProviders, setAppState } from 'tests/testUtils'
import { STATES } from 'helpers'

import { ResponseService } from 'services'

import { ResponsesOverview } from './ResponsesOverview'

// The charts and the table don't load in Jest, and aren't shown on an error
jest.mock('../ChartRenderer', () => ({ ChartRenderer: () => null }))
jest.mock('../ResponsesStatistics', () => ({
  getDataWithPercentages: (data) => data,
  statisticsGraphs: {},
}))
jest.mock('../ResponsesTable', () => ({ ResponsesTable: () => null }))

const mockGetResponsesOverview = jest.fn()
jest.mock('services', () => {
  const actual = jest.requireActual('services')
  return {
    ...actual,
    ResponseService: jest.fn(),
  }
})

describe('ResponsesOverview', () => {
  test('Should show an error instead of crashing when the overview is refused', async () => {
    // Set here: The mocks are reset before each test
    ResponseService.mockImplementation(() => ({
      getResponsesOverview: mockGetResponsesOverview,
    }))
    // The REST client returns the error instead of throwing it
    mockGetResponsesOverview.mockResolvedValue({
      code: 'UNAUTHORIZED',
      httpStatus: 401,
    })
    await renderWithProviders(
      <ResponsesOverview
        surveyId="1"
        survey={{ sid: 1 }}
        surveyQuestions={[]}
      />
    )

    expect(
      await screen.findByText('The results overview could not be loaded.')
    ).toBeInTheDocument()
  })

  test('Should only link to all responses with the permission to list them', async () => {
    ResponseService.mockImplementation(() => ({
      getResponsesOverview: mockGetResponsesOverview,
    }))
    mockGetResponsesOverview.mockResolvedValue({
      overview: {
        responses: [],
        dailyActivity: { data: [], legend: [] },
        statistics: { totalResponses: 0, incompleteResponses: 0 },
      },
    })
    await renderWithProviders(
      <ResponsesOverview
        surveyId="1"
        survey={{ sid: 1 }}
        surveyQuestions={[]}
      />
    )
    // Set after rendering: The test wrapper grants every permission when it mounts
    await setAppState(STATES.HAS_RESPONSES_LIST_PERMISSION, true)
    expect(await screen.findByText('View all responses')).toBeInTheDocument()

    await setAppState(STATES.HAS_RESPONSES_LIST_PERMISSION, false)
    await act(() => new Promise((resolve) => setTimeout(resolve, 0)))
    expect(screen.queryByText('View all responses')).toBeNull()
  })
})
