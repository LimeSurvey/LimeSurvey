import { queryClient } from 'queryClient'

import { initAuthFromCookie, isRefreshDue } from '../authState'

const MINUTE = 60 * 1000

const tokenData = (token, age, lifetime = 120 * MINUTE) => ({
  userId: 1,
  token,
  created: new Date(Date.now() - age).toISOString(),
  expires: new Date(Date.now() - age + lifetime).toISOString(),
})

const setInitCookie = (data) => {
  document.cookie =
    'LS_AUTH_INIT=' + encodeURIComponent(JSON.stringify(data)) + '; path=/'
}

describe('authState', () => {
  afterEach(() => {
    document.cookie =
      'LS_AUTH_INIT=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/'
    queryClient.clear()
  })

  it('replaces a stored token by the one of a new login', () => {
    queryClient.setQueryData(['auth'], tokenData('old', 0))
    setInitCookie(tokenData('new', 0))

    initAuthFromCookie()

    expect(queryClient.getQueryData(['auth']).token).toBe('new')
  })

  it('keeps the stored token when there is no cookie', () => {
    queryClient.setQueryData(['auth'], tokenData('old', 0))

    initAuthFromCookie()

    expect(queryClient.getQueryData(['auth']).token).toBe('old')
  })

  it('keeps the lifetime when the clock of the browser is ahead', () => {
    setInitCookie(tokenData('new', 180 * MINUTE))

    initAuthFromCookie()

    const { expires } = queryClient.getQueryData(['auth'])
    const remaining = new Date(expires) - Date.now()
    expect(Math.abs(remaining - 120 * MINUTE)).toBeLessThan(5000)
  })

  it.each([
    ['30 minutes of a long lifetime', 7 * 24 * 60, 30],
    ['a quarter of a short lifetime', 10, 2.5],
  ])('refreshes the token after %s', (unused, lifetime, age) => {
    const auth = (minutes) =>
      tokenData('a', minutes * MINUTE, lifetime * MINUTE)

    expect(isRefreshDue(auth(age - 0.5))).toBe(false)
    expect(isRefreshDue(auth(age + 0.5))).toBe(true)
  })
})
