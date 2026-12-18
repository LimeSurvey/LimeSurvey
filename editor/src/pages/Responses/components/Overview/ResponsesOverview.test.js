// No 'tests/mocks' here: It mocks 'services' too, which would replace the overview data mock below
import { render, waitFor } from '@testing-library/react'

import { ResponsesTable } from '../ResponsesTable'
import { ResponsesOverview } from './ResponsesOverview'

jest.mock('react-router-dom', () => ({
  ...jest.requireActual('react-router-dom'),
  useNavigate: () => jest.fn(),
}))
// The user's date format isn't loaded here: The component's fallback format is used
jest.mock('hooks', () => ({
  useAuth: () => ({ restHeaders: {} }),
  useUserDateFormat: (fallback) => fallback,
}))
jest.mock('helpers', () => ({
  ...jest.requireActual('helpers'),
  getApiUrl: () => '/rest/v1',
}))
jest.mock('services', () => ({
  ResponseService: jest.fn().mockImplementation(() => ({
    getResponsesOverview: () =>
      Promise.resolve({
        overview: {
          responses: [{ id: 1, answers: {} }],
          dailyActivity: { data: [], legend: [] },
          statistics: { totalResponses: 1, incompleteResponses: 0 },
        },
      }),
  })),
}))
jest.mock('../ChartRenderer', () => ({ ChartRenderer: () => null }))
// The statistics pull in recharts, whose ESM-only dependencies Jest can't parse: The charts aren't tested here
jest.mock('recharts', () => new Proxy({}, { get: () => () => null }))
jest.mock('../ResponsesTable', () => ({
  ResponsesTable: jest.fn(() => null),
}))

describe('ResponsesOverview', () => {
  beforeAll(() => {
    globalThis.t = (text) => text
  })

  test('shows the last responses without the extra columns of the cloud edition', async () => {
    render(
      <ResponsesOverview
        surveyId={7}
        survey={{ sid: 7 }}
        surveyQuestions={{}}
      />
    )

    await waitFor(() => expect(ResponsesTable).toHaveBeenCalled())
    expect(ResponsesTable).toHaveBeenLastCalledWith(
      expect.objectContaining({ showExtraColumns: false }),
      expect.anything()
    )
  })
})
