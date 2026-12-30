import React from 'react'
import { act, renderHook, waitFor } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'

import { queryClient } from 'queryClient'
import { STATES } from 'helpers'

import {
  getCachedHasArchivedParticipants,
  useSurveyArchive,
} from './useSurveyArchive'

const mockGetSurveyArchives = jest.fn()
// Whether the user may activate the survey
let mockHasActivationPermission = true

jest.mock('./useAppState', () => ({
  useAppState: () => [mockHasActivationPermission],
}))

jest.mock('./useAuth', () => ({
  __esModule: true,
  default: () => ({ restHeaders: {} }),
}))

jest.mock('services', () => ({
  SurveyArchiveService: class {
    getSurveyArchives = (...args) => mockGetSurveyArchives(...args)
  },
}))

const wrapper = ({ children }) => {
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  })
  return <QueryClientProvider client={client}>{children}</QueryClientProvider>
}

// A participant table archived alone (e.g. when switching to open access) and
// a response table archived with its participants at deactivation
const tokensOnlyArchive = {
  types: ['tokens'],
  newformat: false,
  count: 0,
  timestamp: 20260101120000,
}
const responsesArchive = {
  types: ['survey', 'questions'],
  newformat: true,
  count: 5,
  timestamp: 20260201120000,
}

const loadArchives = async (archives) => {
  mockGetSurveyArchives.mockResolvedValue(archives)
  const hook = renderHook(() => useSurveyArchive(123), { wrapper })
  await act(async () => {
    await hook.result.current.fetchSurveyArchives()
  })
  return hook
}

describe('useSurveyArchive', () => {
  // The tests run with REACT_APP_DEMO_MODE=true (yarn test), which turns the
  // archive lookup off: The tests that need it on turn the demo off
  const demoMode = process.env.REACT_APP_DEMO_MODE

  beforeEach(() => {
    mockGetSurveyArchives.mockReset()
    mockHasActivationPermission = true
    delete process.env.REACT_APP_DEMO_MODE
  })

  afterEach(() => {
    process.env.REACT_APP_DEMO_MODE = demoMode
  })

  test('Should only list the response archives that can be restored', async () => {
    const { result } = await loadArchives([tokensOnlyArchive, responsesArchive])

    await waitFor(() =>
      expect(result.current.surveyArchives).toEqual([responsesArchive])
    )
  })

  test('Should report a participant archive that is not a response archive', async () => {
    const { result } = await loadArchives([tokensOnlyArchive, responsesArchive])

    await waitFor(() =>
      expect(result.current.hasArchivedParticipants).toBe(true)
    )
  })

  test('Should report no participant archive when there is none', async () => {
    const { result } = await loadArchives([responsesArchive])

    await waitFor(() =>
      expect(result.current.surveyArchives).toEqual([responsesArchive])
    )
    expect(result.current.hasArchivedParticipants).toBe(false)
  })

  describe('with the archive lookup', () => {
    test('Should load the archives before returning them when no lookup succeeded yet', async () => {
      mockGetSurveyArchives.mockRejectedValueOnce(new Error('Network error'))
      mockGetSurveyArchives.mockResolvedValueOnce([responsesArchive])
      const { result } = renderHook(() => useSurveyArchive(123), { wrapper })
      await waitFor(() =>
        expect(mockGetSurveyArchives).toHaveBeenCalledTimes(1)
      )

      let loaded
      await act(async () => {
        loaded = await result.current.loadSurveyArchives()
      })

      expect(loaded).toEqual({
        surveyArchives: [responsesArchive],
        hasArchivedParticipants: false,
      })
    })

    test('Should not report an empty list when the archives could not be loaded', async () => {
      mockGetSurveyArchives.mockRejectedValue(new Error('Network error'))
      const { result } = renderHook(() => useSurveyArchive(123), { wrapper })

      let loaded
      await act(async () => {
        loaded = await result.current.loadSurveyArchives()
      })

      expect(loaded).toBeNull()
    })

    test('Should return the loaded archives without a new request', async () => {
      mockGetSurveyArchives.mockResolvedValue([
        tokensOnlyArchive,
        responsesArchive,
      ])
      const { result } = renderHook(() => useSurveyArchive(123), { wrapper })
      await waitFor(() =>
        expect(result.current.surveyArchives).toEqual([responsesArchive])
      )

      let loaded
      await act(async () => {
        loaded = await result.current.loadSurveyArchives()
      })

      expect(loaded).toEqual({
        surveyArchives: [responsesArchive],
        hasArchivedParticipants: true,
      })
      expect(mockGetSurveyArchives).toHaveBeenCalledTimes(1)
    })

    test('Should wait for a running refresh instead of returning the old archives', async () => {
      mockGetSurveyArchives.mockResolvedValueOnce([tokensOnlyArchive])
      const { result } = renderHook(() => useSurveyArchive(123), { wrapper })
      await waitFor(() =>
        expect(result.current.hasArchivedParticipants).toBe(true)
      )
      // A deactivation archived the responses: The refresh is still running
      let finishRefresh
      mockGetSurveyArchives.mockReturnValueOnce(
        new Promise((resolve) => {
          finishRefresh = resolve
        })
      )
      act(() => {
        result.current.fetchSurveyArchives()
      })
      await waitFor(() =>
        expect(mockGetSurveyArchives).toHaveBeenCalledTimes(2)
      )

      let loaded
      await act(async () => {
        const loading = result.current.loadSurveyArchives()
        finishRefresh([responsesArchive, tokensOnlyArchive])
        loaded = await loading
      })

      expect(loaded).toEqual({
        surveyArchives: [responsesArchive],
        hasArchivedParticipants: true,
      })
      // Joined the running refresh
      expect(mockGetSurveyArchives).toHaveBeenCalledTimes(2)
    })

    // The server refuses the lookup to most users who may not activate the
    // survey, and only the activation offers the archives
    test('Should not look the archives up without the activation permission', async () => {
      mockHasActivationPermission = false
      mockGetSurveyArchives.mockResolvedValue([responsesArchive])
      const { result } = renderHook(() => useSurveyArchive(123), { wrapper })

      let loaded
      await act(async () => {
        loaded = await result.current.loadSurveyArchives()
      })

      expect(loaded).toEqual({
        surveyArchives: [],
        hasArchivedParticipants: false,
      })
      expect(result.current.surveyArchives).toEqual([])
      expect(mockGetSurveyArchives).not.toHaveBeenCalled()
    })

    // The activation refreshes the archives on every editor load
    test('Should not refresh the archives without the activation permission', async () => {
      mockHasActivationPermission = false
      mockGetSurveyArchives.mockResolvedValue([responsesArchive])
      const { result } = renderHook(() => useSurveyArchive(123), { wrapper })

      await act(async () => {
        await result.current.fetchSurveyArchives()
      })

      expect(mockGetSurveyArchives).not.toHaveBeenCalled()
    })

    test('Should refresh the archives with the activation permission', async () => {
      mockGetSurveyArchives.mockResolvedValue([responsesArchive])
      const { result } = renderHook(() => useSurveyArchive(123), { wrapper })
      await waitFor(() =>
        expect(mockGetSurveyArchives).toHaveBeenCalledTimes(1)
      )

      await act(async () => {
        await result.current.fetchSurveyArchives()
      })

      expect(mockGetSurveyArchives).toHaveBeenCalledTimes(2)
    })
  })

  describe('getCachedHasArchivedParticipants', () => {
    afterEach(() => {
      queryClient.removeQueries({ queryKey: [STATES.SURVEY_ARCHIVES] })
    })

    test('Should report the archived participant table of the looked up survey', () => {
      queryClient.setQueryData(
        [STATES.SURVEY_ARCHIVES, 123],
        [tokensOnlyArchive, responsesArchive]
      )

      expect(getCachedHasArchivedParticipants(123)).toBe(true)
      expect(getCachedHasArchivedParticipants('123')).toBe(true)
    })

    test('Should report none for a survey without one or without a lookup', () => {
      queryClient.setQueryData(
        [STATES.SURVEY_ARCHIVES, 123],
        [responsesArchive]
      )
      queryClient.setQueryData(
        [STATES.SURVEY_ARCHIVES, 456],
        [tokensOnlyArchive]
      )

      expect(getCachedHasArchivedParticipants(123)).toBe(false)
      expect(getCachedHasArchivedParticipants(789)).toBe(false)
    })
  })

  describe('in the demo', () => {
    const demoMode = process.env.REACT_APP_DEMO_MODE

    beforeEach(() => {
      process.env.REACT_APP_DEMO_MODE = 'true'
    })

    afterEach(() => {
      process.env.REACT_APP_DEMO_MODE = demoMode
    })

    test('Should report no archives without a request, as there is no server', async () => {
      const { result } = renderHook(() => useSurveyArchive(123), { wrapper })

      let loaded
      await act(async () => {
        loaded = await result.current.loadSurveyArchives()
      })

      expect(loaded).toEqual({
        surveyArchives: [],
        hasArchivedParticipants: false,
      })
      expect(mockGetSurveyArchives).not.toHaveBeenCalled()
    })
  })
})
