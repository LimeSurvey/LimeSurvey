import { useState } from 'react'
import { act, screen } from '@testing-library/react'

import 'tests/mocks'
import { renderWithProviders, setAppState } from 'tests/testUtils'
import { STATES } from 'helpers'

import { useResponses } from 'hooks/useResponses'
import { panelItemsKeys } from './Sidebars'
import { Responses } from './Responses'

// The results menu the route opens
let mockMenu
const mockNavigate = jest.fn()
const mockSetSearchParams = jest.fn()
jest.mock('react-router-dom', () => {
  const actual = jest.requireActual('react-router-dom')
  return {
    ...actual,
    useParams: () => ({
      ...actual.useParams(),
      panel: 'results',
      menu: mockMenu,
    }),
    useNavigate: () => mockNavigate,
    useSearchParams: () => [new URLSearchParams(), mockSetSearchParams],
  }
})

jest.mock('hooks/useResponses', () => ({ useResponses: jest.fn() }))

// Only the page itself is tested
jest.mock('./Sidebars/LeftSideBar', () => ({ LeftSideBar: () => null }))
jest.mock('./Sidebars/RightSideBar', () => ({ RightSideBar: () => null }))
jest.mock('./ResponsesHeader', () => ({ ResponsesHeader: () => null }))
jest.mock('./components', () => ({
  ResponsesTable: () => <div>Responses list</div>,
  ExportResponsesModal: () => null,
  ResponsesStatistics: () => null,
}))
jest.mock('./components/Overview/ResponsesOverview', () => ({
  ResponsesOverview: () => <div>Results overview</div>,
}))

/**
 * Sets the permissions of the results pages.
 * @param {{list: boolean, statistics: boolean}} permissions Whether the user may list the responses and see the statistics.
 * @returns {Promise<void>} Resolves after the re-render.
 */
const setResultsPermissions = async ({ list, statistics }) => {
  await setAppState(STATES.HAS_RESPONSES_LIST_PERMISSION, list)
  await setAppState(STATES.HAS_STATISTICS_READ_PERMISSION, statistics)
}

// Opens the page once the test set the permissions, like a page load
let mockOpenPage
const PageOpener = () => {
  const [isOpen, setIsOpen] = useState(false)
  mockOpenPage = () => setIsOpen(true)
  return isOpen ? <Responses /> : null
}

describe('Responses page', () => {
  beforeEach(() => {
    mockNavigate.mockClear()
    mockSetSearchParams.mockClear()
    // A user who may not list the responses gets none
    useResponses.mockImplementation((...args) => ({
      responses: args[4]?.enabled === false ? undefined : { responses: [] },
      error: null,
      isFetching: false,
      mutateOperations: () => {},
      exportResponses: () => {},
      isExporting: false,
      findResponsePageIndex: () => {},
    }))
  })

  afterEach(async () => {
    await setResultsPermissions({ list: false, statistics: false })
  })

  test('Should show the overview without loading the responses to users who may only see the statistics', async () => {
    mockMenu = panelItemsKeys.overview
    await renderWithProviders(<Responses />)
    // Set after rendering: The test wrapper grants every permission when it mounts
    await setResultsPermissions({ list: false, statistics: true })

    expect(useResponses.mock.lastCall[4]).toEqual({ enabled: false })
    expect(screen.getByText('Results overview')).toBeInTheDocument()
    expect(screen.queryByText('Loading responses...')).toBeNull()
  })

  test('Should redirect a refused menu without navigating back to it', async () => {
    mockMenu = panelItemsKeys.overview
    await renderWithProviders(<PageOpener />)
    await setResultsPermissions({ list: true, statistics: false })

    await act(async () => mockOpenPage())

    expect(mockNavigate).toHaveBeenCalledWith(
      expect.objectContaining({
        pathname: expect.stringContaining(`/results/${panelItemsKeys.list}`),
      }),
      { replace: true }
    )
    // Would navigate to the refused menu again, after the redirect
    expect(mockSetSearchParams).not.toHaveBeenCalled()
  })

  test('Should keep the page and size in the URL of an allowed menu', async () => {
    mockMenu = panelItemsKeys.list
    await renderWithProviders(<PageOpener />)
    await setResultsPermissions({ list: true, statistics: false })

    await act(async () => mockOpenPage())

    expect(mockNavigate).not.toHaveBeenCalled()
    expect(mockSetSearchParams.mock.lastCall[0].toString()).toBe(
      'page=1&size=10'
    )
  })
})
