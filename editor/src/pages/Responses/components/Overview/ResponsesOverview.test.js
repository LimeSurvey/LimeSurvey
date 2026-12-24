import { useState } from 'react'
import { act, screen } from '@testing-library/react'

import { renderWithProviders, setAppState } from 'tests/testUtils'
import { STATES } from 'helpers'

import { ResponseService } from 'services'

import { ResponsesOverview } from './ResponsesOverview'

// The charts and the table don't load in Jest, and aren't shown on an error
jest.mock('../ChartRenderer', () => ({ ChartRenderer: () => null }))
jest.mock('../ResponsesStatistics', () => ({
  // Returns the chart rows, as the real function does
  getDataWithPercentages: (data) => data?.data ?? [],
  statisticsGraphs: {},
}))
// Records the questions and the props the overview table gets
const mockTableQuestions = []
const mockTableProps = []
jest.mock('../ResponsesTable', () => ({
  ResponsesTable: (props) => {
    mockTableQuestions.push(props.surveyQuestions)
    mockTableProps.push(props)
    return <div data-testid="overview-responses-table" />
  },
}))

const mockGetResponsesOverview = jest.fn()
// Replaces the shared mock of the services: The test wrapper waits for the
// survey, so it is loaded from the test data, as there
jest.mock('services', () => {
  const actual = jest.requireActual('services')
  const surveyData = require('helpers/data/survey-detail.json')
  return {
    ...actual,
    ResponseService: jest.fn(),
    SurveyService: class MockSurveyService {
      getSurveyDetail = async () => surveyData
    },
  }
})

/**
 * An overview of the given survey.
 * @param {number} totalResponses Its total number of responses.
 * @param {Object} [surveyQuestions] The questions of its latest responses.
 * @returns {Object} The overview, as the API returns it.
 */
const overviewOf = (totalResponses, surveyQuestions) => ({
  overview: {
    responses: [],
    surveyQuestions,
    dailyActivity: { data: [], legend: [] },
    statistics: { totalResponses, incompleteResponses: 0 },
  },
})

// Opens another survey in the overview
let mockSwitchSurvey
const SurveySwitcher = () => {
  const [surveyId, setSurveyId] = useState('1')
  mockSwitchSurvey = setSurveyId
  return (
    <ResponsesOverview
      surveyId={surveyId}
      survey={{ sid: surveyId }}
      surveyQuestions={[]}
    />
  )
}

describe('ResponsesOverview', () => {
  beforeEach(() => {
    mockTableQuestions.length = 0
    mockTableProps.length = 0
    ResponseService.mockImplementation(() => ({
      getResponsesOverview: mockGetResponsesOverview,
    }))
  })

  test('Should show its responses with the questions the overview returned', async () => {
    const questions = { Q1: { title: 'Q1' } }
    mockGetResponsesOverview.mockResolvedValue(overviewOf(1, questions))
    // The page has no questions: Users who may only see the statistics
    // can't load the responses list
    await renderWithProviders(
      <ResponsesOverview
        surveyId="1"
        survey={{ sid: 1 }}
        surveyQuestions={undefined}
      />
    )

    await screen.findByText('Total responses')
    expect(mockTableQuestions.at(-1)).toBe(questions)
  })

  test('Should not show the overview of a survey the user already left', async () => {
    // The first survey's overview arrives only after the switch
    let finishFirstOverview
    const firstOverview = new Promise((resolve) => {
      finishFirstOverview = resolve
    })
    mockGetResponsesOverview.mockImplementation((surveyId) =>
      surveyId === '1' ? firstOverview : Promise.resolve(overviewOf(22))
    )
    await renderWithProviders(<SurveySwitcher />)

    await act(async () => mockSwitchSurvey('2'))
    // The total and the complete responses of the second survey
    expect(await screen.findAllByText('22')).not.toHaveLength(0)
    await act(async () => finishFirstOverview(overviewOf(11)))

    expect(screen.getAllByText('22')).not.toHaveLength(0)
    expect(screen.queryAllByText('11')).toHaveLength(0)
  })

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

  test('Should only show the latest responses with the permission to list them', async () => {
    mockGetResponsesOverview.mockResolvedValue(overviewOf(1))
    await renderWithProviders(
      <ResponsesOverview
        surveyId="1"
        survey={{ sid: 1 }}
        surveyQuestions={[]}
      />
    )
    // Set after rendering: The test wrapper grants every permission when it mounts
    await setAppState(STATES.HAS_RESPONSES_LIST_PERMISSION, true)
    expect(
      await screen.findByTestId('overview-responses-table')
    ).toBeInTheDocument()

    // The statistics stay
    await setAppState(STATES.HAS_RESPONSES_LIST_PERMISSION, false)
    expect(screen.queryByTestId('overview-responses-table')).toBeNull()
    expect(screen.getByText('Total responses')).toBeInTheDocument()
  })

  test('Should show the latest responses without the extra columns of other editions', async () => {
    mockGetResponsesOverview.mockResolvedValue(overviewOf(1))
    await renderWithProviders(
      <ResponsesOverview
        surveyId="1"
        survey={{ sid: 1 }}
        surveyQuestions={[]}
      />
    )

    await screen.findByTestId('overview-responses-table')
    expect(mockTableProps.at(-1).showExtraColumns).toBe(false)
  })
})
