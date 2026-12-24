import { queryClient } from 'queryClient'
import { handleAxiosError } from 'helpers/network/axiosErrorHandler'

import { getRefreshAgeSeconds, initAuthFromCookie } from '../authState'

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

    beforeEach(() => jest.useFakeTimers())

    afterEach(() => {
      process.env.NODE_ENV = nodeEnv
      window.localStorage.clear()
      jest.useRealTimers()
    })

    // Refuses a request while the survey is stored and about to be stored again
    const refuseWithStoredSurvey = (method) =>
      jest.isolateModules(() => {
        // Nothing is stored in the test environment
        process.env.NODE_ENV = 'development'
        const { queryClient: client, persistOptions } = require('queryClient')
        const {
          handleAxiosError: handleError,
        } = require('helpers/network/axiosErrorHandler')
        const storeSurvey = () =>
          persistOptions.persister.persistClient({
            clientState: { queries: [{ title: 'edited' }], mutations: [] },
          })
        storeSurvey()
        jest.advanceTimersByTime(1000)
        expect(storedData()).toContain('edited')
        storeSurvey()

        client.setQueryData(['authCheck'], true)
        client.setQueryData(
          ['auth'],
          tokenData('current', Date.now(), minutes(120))
        )
        handleError({
          response: {
            status: 401,
            data: { error: { code: 'INVALID_SESSION_KEY' } },
          },
          config: { method, headers: { 'X-Auth-Token': 'current' } },
        })
      })

    const storedData = () =>
      window.localStorage.getItem('REACT_QUERY_OFFLINE_CACHE') ?? ''

    // Otherwise the editor shows the lost changes after the next login, as if
    // they were saved
    it('is removed at once and for good when changes are lost', () => {
      refuseWithStoredSurvey('patch')
      expect(storedData()).not.toContain('edited')

      jest.advanceTimersByTime(1000)
      expect(storedData()).not.toContain('edited')
    })

    it('is kept when everything is saved', () => {
      refuseWithStoredSurvey('get')
      jest.advanceTimersByTime(1000)
      expect(storedData()).toContain('edited')
    })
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
