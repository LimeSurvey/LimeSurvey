import axios from 'axios'
import { act, fireEvent, render, screen } from '@testing-library/react'
import { focusManager, QueryClientProvider } from '@tanstack/react-query'
import { MemoryRouter } from 'react-router-dom'

import { STATES, URLS } from 'helpers'
import {
  endExpiredLogin,
  recheckAuthOnDataRemoval,
  trackUserActivity,
} from 'helpers/authState'
import { handleAxiosError } from 'helpers/network/axiosErrorHandler'
import { clearEditorUse } from 'helpers/userActivity'
import { queryClient } from 'queryClient'

import { AuthGate } from './AuthGate'

const SECOND = 1000
const MINUTE = 60 * SECOND
const HOUR = 60 * MINUTE

describe('AuthGate and the use of the editor', () => {
  const demoMode = process.env.REACT_APP_DEMO_MODE
  let server
  let stops

  const refusal = (method = 'put') => ({
    config: { method, headers: { 'X-Auth-Token': 'stored' } },
    response: {
      status: 401,
      data: { error: { code: 'INVALID_SESSION_KEY' } },
    },
  })

  const tokenData = () => ({
    userId: 1,
    token: 'stored',
    created: new Date().toISOString(),
    expires: new Date(server.expire).toISOString(),
  })

  const isBackground = ([, , { params }]) => !!params?.background
  const countUses = () =>
    axios.put.mock.calls.filter((call) => !isBackground(call)).length

  const pass = async (time) => {
    await act(async () => jest.advanceTimersByTimeAsync(time))
    // The page reacts to the end of the login
    await act(async () => jest.advanceTimersByTimeAsync(10))
  }
  const use = () =>
    act(async () => {
      fireEvent.keyDown(document.body)
      await jest.advanceTimersByTimeAsync(10)
    })

  const openEditor = async (lifetime = 2 * HOUR) => {
    server = { lifetime, expire: Date.now() + lifetime }
    queryClient.setQueryData(['auth'], tokenData())
    render(
      <QueryClientProvider client={queryClient}>
        <MemoryRouter>
          <AuthGate>
            <p>Editor content</p>
          </AuthGate>
        </MemoryRouter>
      </QueryClientProvider>
    )
    await pass(100)
    expect(screen.getByText('Editor content')).toBeVisible()
    axios.put.mockClear()
  }

  const expectLeft = () => {
    expect(screen.queryByText('Editor content')).toBeNull()
    expect(window.location.hash).toBe('#left?editorEnded=1')
  }

  beforeEach(() => {
    process.env.REACT_APP_DEMO_MODE = 'false'
    jest.useFakeTimers()
    jest.spyOn(console, 'error').mockImplementation(() => {})
    // jsdom only supports navigating to a hash
    jest.replaceProperty(URLS, 'ADMIN', '#left')
    window.location.hash = ''
    // Like the server: Only a use extends the token, for all tabs
    jest.spyOn(axios, 'put').mockImplementation(async (...call) => {
      if (server.expire < Date.now()) {
        throw refusal()
      }
      if (!isBackground(call)) {
        server.expire = Date.now() + server.lifetime
      }
      return { data: tokenData() }
    })
    clearEditorUse()
    stops = [trackUserActivity(), recheckAuthOnDataRemoval()]
  })

  afterEach(() => {
    stops.forEach((stop) => stop())
    focusManager.setFocused(undefined)
    process.env.REACT_APP_DEMO_MODE = demoMode
    queryClient.clear()
    window.location.hash = ''
    jest.restoreAllMocks()
    jest.useRealTimers()
  })

  it('ends when nobody uses it for the session lifetime, not before', async () => {
    await openEditor()
    await pass(2 * HOUR - MINUTE)
    expect(screen.getByText('Editor content')).toBeVisible()
    expect(countUses()).toBe(0)

    await pass(3 * MINUTE)
    expectLeft()
  })

  it('counts from the last use', async () => {
    await openEditor()
    await pass(HOUR)
    await use()
    await pass(2 * HOUR - 2 * MINUTE)
    expect(screen.getByText('Editor content')).toBeVisible()

    await pass(4 * MINUTE)
    expectLeft()
  })

  // Otherwise the server ends the login too early after the computer slept
  it('reports the use at most once a minute, but also the last one', async () => {
    await openEditor()
    for (let i = 0; i < 100; i++) {
      await use()
      await pass(3 * SECOND)
    }
    expect(countUses()).toBeGreaterThanOrEqual(4)
    expect(countUses()).toBeLessThanOrEqual(6)

    const lastUse = Date.now()
    await pass(MINUTE + SECOND)
    expect(server.expire).toBeGreaterThanOrEqual(
      lastUse + 2 * HOUR - 3 * SECOND
    )
  })

  it('stays open all day while it is used', async () => {
    await openEditor()
    for (let i = 0; i < 10; i++) {
      await pass(HOUR)
      await use()
    }
    expect(screen.getByText('Editor content')).toBeVisible()
  })

  it('reports the use at once when the user returns just before the end', async () => {
    await openEditor()
    await pass(2 * HOUR - 5 * SECOND)
    await use()

    expect(countUses()).toBe(1)
    await pass(HOUR)
    expect(screen.getByText('Editor content')).toBeVisible()
  })

  it('cannot be continued after the session lifetime', async () => {
    await openEditor()
    // The computer was asleep: No timer ran
    jest.setSystemTime(Date.now() + 3 * HOUR)
    await use()
    await pass(SECOND)

    expectLeft()
  })

  it.each([
    ['visible', true],
    ['hidden', false],
  ])(
    'stays open in a %s tab while another tab or the administration is used',
    async (_, isFocused) => {
      await openEditor()
      focusManager.setFocused(isFocused)
      for (let i = 0; i < 10; i++) {
        await pass(HOUR)
        server.expire = Date.now() + server.lifetime
      }
      expect(countUses()).toBe(0)
      expect(screen.getByText('Editor content')).toBeVisible()

      await pass(2 * HOUR + 2 * MINUTE)
      expect(screen.queryByText('Editor content')).toBeNull()
    }
  )

  it('does not count the check after another tab removed the data as use', async () => {
    await openEditor()
    await pass(HOUR)
    await act(async () =>
      window.dispatchEvent(
        new StorageEvent('storage', { key: 'REACT_QUERY_OFFLINE_CACHE' })
      )
    )

    expect(axios.put).toHaveBeenCalledTimes(1)
    expect(countUses()).toBe(0)
  })

  // A plugin for single sign-on may skip the login page, which removes the data
  // again after the logout
  it.each([
    ['a moment', 3 * SECOND],
    ['longer', 20 * SECOND],
  ])(
    'leaves the editor when the logout that removed the data takes %s',
    async (_, duration) => {
      await openEditor()
      await act(async () =>
        window.dispatchEvent(
          new StorageEvent('storage', { key: 'REACT_QUERY_OFFLINE_CACHE' })
        )
      )
      await pass(duration)
      expect(screen.getByText('Editor content')).toBeVisible()

      server.expire = 0
      await pass(15 * SECOND)
      expectLeft()
    }
  )

  it('reports the use again when the server gave no answer', async () => {
    await openEditor()
    await pass(10 * MINUTE)
    axios.put.mockImplementationOnce(() => Promise.reject({}))
    await use()
    const before = server.expire
    await pass(2 * MINUTE)

    expect(server.expire).toBeGreaterThan(before)
  })

  it('does not ask an unreachable server at every use', async () => {
    await openEditor()
    await pass(10 * MINUTE)
    axios.put.mockImplementation(() => Promise.reject({}))
    for (let i = 0; i < 60; i++) {
      await use()
      await pass(SECOND)
    }
    expect(axios.put.mock.calls.length).toBeLessThanOrEqual(4)
  })

  it('tells the user when changes are lost', async () => {
    await openEditor()
    await pass(2 * HOUR - MINUTE)
    queryClient.setQueryData([STATES.BUFFER], [{ id: 1 }])
    await pass(3 * MINUTE)

    expect(screen.queryByText('Editor content')).toBeNull()
    expect(screen.getByRole('link')).toHaveAttribute('href', '#left')
    expect(window.location.hash).toBe('')
  })

  it.each([
    ['a very short', 30 * SECOND],
    ['a short', 10 * MINUTE],
    ['a long', 24 * HOUR],
  ])('follows %s session lifetime', async (_, lifetime) => {
    await openEditor(lifetime)
    for (let i = 0; i < 4; i++) {
      await pass(lifetime * 0.7)
      await use()
    }
    expect(screen.getByText('Editor content')).toBeVisible()

    await pass(lifetime + 2 * MINUTE)
    expectLeft()
  })

  describe('after the login ended with unsaved changes', () => {
    const endWithoutAnswer = async () => {
      queryClient.setQueryData([STATES.BUFFER], [{ id: 1 }])
      await act(async () => {
        queryClient.setQueryData(
          ['auth'],
          endExpiredLogin(queryClient.getQueryData(['auth']))
        )
        await jest.advanceTimersByTimeAsync(10)
      })
      expect(screen.getByRole('link')).toBeInTheDocument()
    }

    it('keeps the message when another request is refused late', async () => {
      await openEditor()
      await endWithoutAnswer()
      await act(async () => {
        handleAxiosError(refusal('get'))
        await jest.advanceTimersByTimeAsync(100)
      })

      expect(screen.getByRole('link')).toBeInTheDocument()
      expect(window.location.hash).toBe('')
    })

    it('does not show the editor again when a refresh is answered late', async () => {
      await openEditor()
      await pass(10 * MINUTE)
      let answer
      axios.put.mockImplementation(
        () =>
          new Promise((resolve) => {
            answer = () => resolve({ data: tokenData() })
          })
      )
      await use()
      expect(axios.put).toHaveBeenCalledTimes(1)
      await endWithoutAnswer()
      await act(async () => {
        answer()
        await jest.advanceTimersByTimeAsync(100)
      })

      expect(screen.queryByText('Editor content')).toBeNull()
      expect(screen.getByRole('link')).toBeInTheDocument()
    })
  })

  it('never ends in the demo mode, which has no login', async () => {
    process.env.REACT_APP_DEMO_MODE = 'true'
    await openEditor()
    queryClient.setQueryData(['auth'], {})
    await use()
    await pass(24 * HOUR)

    expect(screen.getByText('Editor content')).toBeVisible()
    expect(axios.put).not.toHaveBeenCalled()
  })
})
