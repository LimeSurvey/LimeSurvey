import { act, renderHook } from '@testing-library/react'
import { onlineManager, QueryClientProvider } from '@tanstack/react-query'

import { queryClient } from 'queryClient'
import {
  EDITOR_SHOWN_KEY,
  UNSAVED_CHANGES_LOST_KEY,
} from 'helpers/constants/constants'
import { useResponses } from 'hooks/useResponses'
import { handleAxiosError } from 'helpers/network/axiosErrorHandler'

import {
  endExpiredLogin,
  getRefreshAgeSeconds,
  initAuthFromCookie,
} from '../authState'

const minutes = (count) => count * 60 * 1000

const setInitCookie = (data) => {
  document.cookie =
    'LS_AUTH_INIT=' + encodeURIComponent(JSON.stringify(data)) + '; path=/'
}

const tokenData = (token, createdAt, lifetime) => ({
  userId: 1,
  token,
  created: new Date(createdAt).toISOString(),
  expires: new Date(createdAt + lifetime).toISOString(),
})

const storedToken = () => queryClient.getQueryData(['auth'])?.token

describe('authState', () => {
  beforeEach(() => {
    jest.spyOn(console, 'error').mockImplementation(() => {})
  })

  afterEach(() => {
    document.cookie =
      'LS_AUTH_INIT=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/'
    queryClient.clear()
    jest.restoreAllMocks()
  })

  describe('initAuthFromCookie', () => {
    it('replaces a stored token that has not expired yet', () => {
      queryClient.setQueryData(
        ['auth'],
        tokenData('old', Date.now(), minutes(120))
      )
      setInitCookie(tokenData('new', Date.now(), minutes(120)))

      initAuthFromCookie()

      expect(storedToken()).toBe('new')
    })

    it('keeps the stored token when there is no cookie', () => {
      queryClient.setQueryData(
        ['auth'],
        tokenData('old', Date.now(), minutes(120))
      )

      initAuthFromCookie()

      expect(storedToken()).toBe('old')
    })

    it('keeps the lifetime when the clock of the browser is ahead', () => {
      setInitCookie(tokenData('new', Date.now() - minutes(180), minutes(120)))

      initAuthFromCookie()

      const { expires } = queryClient.getQueryData(['auth'])
      const remaining = new Date(expires) - Date.now()
      expect(Math.abs(remaining - minutes(120))).toBeLessThan(5000)
    })
  })

  describe('getRefreshAgeSeconds', () => {
    it.each([
      ['30 minutes for a long session', 120, 30 * 60],
      ['half of the lifetime for a short session', 10, 5 * 60],
    ])('is %s', (unused, lifetime, expected) => {
      expect(
        getRefreshAgeSeconds(tokenData('a', Date.now(), minutes(lifetime)))
      ).toBe(expected)
    })
  })

  describe('the data stored in the browser', () => {
    const nodeEnv = process.env.NODE_ENV

    const demoMode = process.env.REACT_APP_DEMO_MODE

    beforeEach(() => {
      jest.useFakeTimers()
      // The demo mode of the test script needs no login
      process.env.REACT_APP_DEMO_MODE = 'false'
    })

    afterEach(() => {
      process.env.NODE_ENV = nodeEnv
      process.env.REACT_APP_DEMO_MODE = demoMode
      window.localStorage.clear()
      jest.useRealTimers()
    })

    const storedData = () =>
      window.localStorage.getItem('REACT_QUERY_OFFLINE_CACHE') ?? ''

    // Runs the callback while the survey is stored and about to be stored again
    const withStoredSurvey = (callback) =>
      jest.isolateModules(() => {
        // Nothing is stored in the test environment
        process.env.NODE_ENV = 'development'
        const { queryClient: client, persistOptions } = require('queryClient')
        const storeSurvey = () =>
          persistOptions.persister.persistClient({
            clientState: { queries: [{ title: 'edited' }], mutations: [] },
          })
        client.setQueryData(['authCheck'], true)
        client.setQueryData(
          ['auth'],
          tokenData('current', Date.now(), minutes(120))
        )
        storeSurvey()
        jest.advanceTimersByTime(1000)
        expect(storedData()).toContain('edited')
        storeSurvey()

        callback(storeSurvey)
      })

    const refuse = (method) =>
      require('helpers/network/axiosErrorHandler').handleAxiosError({
        response: {
          status: 401,
          data: { error: { code: 'INVALID_SESSION_KEY' } },
        },
        config: { method, headers: { 'X-Auth-Token': 'current' } },
      })

    // Otherwise the next person at the computer can read the survey, and the
    // editor shows lost changes after the next login as if they were saved
    it.each([
      ['changes are lost', 'patch'],
      ['everything is saved', 'get'],
    ])(
      'is removed at once and for good after a logout when %s',
      (_, method) => {
        withStoredSurvey(() => refuse(method))
        expect(storedData()).toBe('')

        jest.advanceTimersByTime(1000)
        expect(storedData()).toBe('')
      }
    )

    it('is removed at once and for good when the login expired', () => {
      withStoredSurvey(() => {
        require('queryClient').queryClient.setQueryData(
          ['auth'],
          require('helpers/authState').endExpiredLogin
        )
      })
      expect(storedData()).toBe('')

      jest.advanceTimersByTime(1000)
      expect(storedData()).toBe('')
    })

    it('is not replaced by a tab whose login has ended', () => {
      withStoredSurvey((storeSurvey) => {
        refuse('patch')
        window.localStorage.setItem('REACT_QUERY_OFFLINE_CACHE', 'other tab')
        storeSurvey()
      })

      jest.advanceTimersByTime(1000)
      expect(storedData()).toBe('other tab')
    })

    it('is only stored again after a removal once the login is confirmed', () => {
      withStoredSurvey((storeSurvey) => {
        const { queryClient: client } = require('queryClient')
        const stopRechecking =
          require('helpers/authState').recheckAuthOnDataRemoval()
        // The login page after a logout in another tab
        window.localStorage.clear()
        window.dispatchEvent(
          new StorageEvent('storage', { key: 'REACT_QUERY_OFFLINE_CACHE' })
        )
        storeSurvey()
        jest.advanceTimersByTime(1000)
        expect(storedData()).toBe('')

        client.setQueryData(['authCheck'], true)
        storeSurvey()
        jest.advanceTimersByTime(1000)
        expect(storedData()).toContain('edited')
        stopRechecking()
      })
    })

    it('is only stored again after the back button once the login is confirmed', () => {
      withStoredSurvey((storeSurvey) => {
        const { queryClient: client } = require('queryClient')
        const stopRechecking =
          require('helpers/authState').recheckAuthOnPageRestore()
        client.setQueryData([EDITOR_SHOWN_KEY], true)
        // The login page after a logout in this tab, then the back button
        window.localStorage.clear()
        const restored = new Event('pageshow')
        restored.persisted = true
        window.dispatchEvent(restored)
        storeSurvey()
        jest.advanceTimersByTime(1000)
        expect(storedData()).toBe('')

        client.setQueryData(['authCheck'], true)
        storeSurvey()
        jest.advanceTimersByTime(1000)
        expect(storedData()).toContain('edited')
        stopRechecking()
      })
    })

    it('is kept in the demo mode, which has no login', () => {
      process.env.REACT_APP_DEMO_MODE = 'true'
      withStoredSurvey((storeSurvey) => {
        require('queryClient').queryClient.setQueryData(['auth'], {})
        window.localStorage.clear()
        storeSurvey()
      })

      jest.advanceTimersByTime(1000)
      expect(storedData()).toContain('edited')
    })
  })

  // It is held back until the connection is back, so no request is running
  it('remembers that a response changed without a connection is lost', async () => {
    queryClient.setQueryData(['authCheck'], true)
    queryClient.setQueryData(
      ['auth'],
      tokenData('current', Date.now(), minutes(120))
    )
    onlineManager.setOnline(false)
    try {
      const { result } = renderHook(
        () =>
          useResponses(1, { pageIndex: 0, pageSize: 10 }, [], [], {
            enabled: false,
          }),
        {
          wrapper: ({ children }) => (
            <QueryClientProvider client={queryClient}>
              {children}
            </QueryClientProvider>
          ),
        }
      )
      await act(async () => result.current.mutateOperations([{ id: 1 }]))
      endExpiredLogin(queryClient.getQueryData(['auth']))

      expect(queryClient.getQueryData([UNSAVED_CHANGES_LOST_KEY])).toBe(true)
    } finally {
      queryClient.getMutationCache().clear()
      onlineManager.setOnline(true)
    }
  })

  describe('a refused request', () => {
    const refuse = (token, code) =>
      handleAxiosError({
        response: { status: 401, data: code ? { error: { code } } : null },
        config: { headers: { 'X-Auth-Token': token } },
      })

    beforeEach(() => {
      queryClient.setQueryData(
        ['auth'],
        tokenData('current', Date.now(), minutes(120))
      )
    })

    it('ends the session when the server no longer accepts the token', () => {
      refuse('current', 'INVALID_SESSION_KEY')
      expect(storedToken()).toBeUndefined()
    })

    it('keeps the session when only a permission is missing', () => {
      refuse('current')
      expect(storedToken()).toBe('current')
    })

    it('keeps the session when the refused token was replaced meanwhile', () => {
      refuse('previous', 'INVALID_SESSION_KEY')
      expect(storedToken()).toBe('current')
    })
  })
})
