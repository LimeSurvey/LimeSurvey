import axios from 'axios'
import { act, render, screen, waitFor } from '@testing-library/react'
import { focusManager, QueryClientProvider } from '@tanstack/react-query'
import { MemoryRouter } from 'react-router-dom'

import { STATES, URLS } from 'helpers'
import { recheckAuthOnPageRestore } from 'helpers/authState'
import { handleAxiosError } from 'helpers/network/axiosErrorHandler'
import { queryClient } from 'queryClient'

import { AuthGate } from './AuthGate'

const HOUR = 60 * 60 * 1000

const tokenData = () => ({
  userId: 1,
  token: 'stored',
  created: new Date().toISOString(),
  expires: new Date(Date.now() + 2 * HOUR).toISOString(),
})

const renderGate = () =>
  render(
    <QueryClientProvider client={queryClient}>
      <MemoryRouter>
        <AuthGate>
          <p>Editor content</p>
        </AuthGate>
      </MemoryRouter>
    </QueryClientProvider>
  )

describe('AuthGate', () => {
  const demoMode = process.env.REACT_APP_DEMO_MODE
  let answer

  beforeEach(() => {
    // The demo mode of the test script needs no login
    process.env.REACT_APP_DEMO_MODE = 'false'
    // jsdom reports the redirect as "not implemented"
    jest.spyOn(console, 'error').mockImplementation(() => {})
    jest.spyOn(axios, 'put').mockImplementation(
      () =>
        new Promise((resolve, reject) => {
          answer = { resolve, reject }
        })
    )
    queryClient.setQueryData(['auth'], tokenData())
  })

  afterEach(() => {
    process.env.REACT_APP_DEMO_MODE = demoMode
    document.cookie =
      'LS_AUTH_INIT=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/'
    queryClient.clear()
    jest.restoreAllMocks()
  })

  it('shows nothing of the editor before the server confirmed the login', async () => {
    const { container } = renderGate()
    await act(async () => {})

    expect(screen.queryByText('Editor content')).toBeNull()
    expect(container.querySelector('.loader')).toBeInTheDocument()
  })

  it('shows the editor after the server confirmed the login', async () => {
    renderGate()
    await act(async () => {})
    await act(async () => answer.resolve({ data: tokenData() }))

    expect(await screen.findByText('Editor content')).toBeInTheDocument()
  })

  it('never shows the editor when the server refuses the token, even while the cookie still has it', async () => {
    document.cookie =
      'LS_AUTH_INIT=' +
      encodeURIComponent(JSON.stringify(tokenData())) +
      '; path=/'
    const { unmount } = renderGate()
    await act(async () => {})
    await act(async () =>
      answer.reject({
        response: {
          status: 401,
          data: { error: { code: 'INVALID_SESSION_KEY' } },
        },
        config: { headers: { 'X-Auth-Token': 'stored' } },
      })
    )
    unmount()
    renderGate()
    await act(async () => {})

    expect(screen.queryByText('Editor content')).toBeNull()
    expect(queryClient.getQueryData(['auth'])?.token).toBeUndefined()
  })

  it('checks the login again when the browser restores the page', async () => {
    const stopRechecking = recheckAuthOnPageRestore()
    renderGate()
    await act(async () => {})
    await act(async () => answer.resolve({ data: tokenData() }))
    expect(await screen.findByText('Editor content')).toBeInTheDocument()

    const restored = new Event('pageshow')
    restored.persisted = true
    await act(async () => window.dispatchEvent(restored))

    await waitFor(() => expect(screen.queryByText('Editor content')).toBeNull())
    expect(axios.put).toHaveBeenCalledTimes(2)
    stopRechecking()
  })

  it('leaves the editor again when a page without login is restored', async () => {
    queryClient.setQueryData(['auth'], {})
    // jsdom only supports navigating to a hash
    jest.replaceProperty(URLS, 'ADMIN', '#left')
    renderGate()
    await waitFor(() => expect(window.location.hash).toBe('#left'))
    window.location.hash = ''

    await act(async () => window.dispatchEvent(new Event('pageshow')))

    expect(window.location.hash).toBe('#left')
    window.location.hash = ''
  })

  it('keeps refreshing the token while the tab is hidden', async () => {
    jest.useFakeTimers()
    try {
      focusManager.setFocused(false)
      renderGate()
      await act(async () => jest.advanceTimersByTimeAsync(10))
      await act(async () => answer.resolve({ data: tokenData() }))
      axios.put.mockClear()

      await act(async () => jest.advanceTimersByTimeAsync(HOUR))

      expect(axios.put).toHaveBeenCalled()
    } finally {
      focusManager.setFocused(undefined)
      jest.useRealTimers()
    }
  })

  it('hides the editor while the login cannot be checked, and tries again', async () => {
    jest.useFakeTimers()
    try {
      renderGate()
      await act(async () => jest.advanceTimersByTimeAsync(10))
      // The server can't be reached
      axios.put.mockImplementation(() => Promise.reject({ request: {} }))
      await act(async () => answer.reject({ request: {} }))
      await act(async () => jest.advanceTimersByTimeAsync(20 * 1000))

      expect(screen.queryByText('Editor content')).toBeNull()
      expect(screen.getByRole('alert')).toBeInTheDocument()
      expect(queryClient.getQueryData(['auth']).token).toBe('stored')

      // Back online: the user returns to the tab
      axios.put.mockImplementation(() => Promise.resolve({ data: tokenData() }))
      await act(async () => {
        focusManager.setFocused(false)
        focusManager.setFocused(true)
        await jest.advanceTimersByTimeAsync(10)
      })

      expect(screen.getByText('Editor content')).toBeInTheDocument()
    } finally {
      focusManager.setFocused(undefined)
      jest.useRealTimers()
    }
  })

  it('does not restore a login that ended while the token was refreshed', async () => {
    renderGate()
    await act(async () => {})

    // Another request was refused after a logout
    await act(async () => queryClient.setQueryData(['auth'], {}))
    await act(async () => answer.resolve({ data: tokenData() }))

    expect(queryClient.getQueryData(['auth']).token).toBeUndefined()
    expect(screen.queryByText('Editor content')).toBeNull()
  })

  it('refreshes the token of a very short session in time', async () => {
    jest.useFakeTimers()
    try {
      const shortTokenData = () => ({
        ...tokenData(),
        expires: new Date(Date.now() + 30 * 1000).toISOString(),
      })
      axios.put.mockImplementation(() =>
        Promise.resolve({ data: shortTokenData() })
      )
      queryClient.setQueryData(['auth'], shortTokenData())
      renderGate()

      await act(async () => jest.advanceTimersByTimeAsync(5 * 60 * 1000))

      expect(screen.getByText('Editor content')).toBeInTheDocument()
    } finally {
      jest.useRealTimers()
    }
  })

  describe('when the server refuses the token of an open editor', () => {
    const openEditorAndRefuse = async (method, prepare = () => {}) => {
      // jsdom only supports navigating to a hash
      jest.replaceProperty(URLS, 'ADMIN', '#left')
      window.location.hash = ''
      renderGate()
      await act(async () => {})
      await act(async () => answer.resolve({ data: tokenData() }))
      await screen.findByText('Editor content')
      prepare()

      await act(async () => {
        handleAxiosError({
          config: { method, headers: { 'X-Auth-Token': 'stored' } },
          response: {
            status: 401,
            data: { error: { code: 'INVALID_SESSION_KEY' } },
          },
        })
      })
      await act(async () => new Promise((resolve) => setTimeout(resolve, 20)))
      expect(screen.queryByText('Editor content')).toBeNull()
    }

    afterEach(() => {
      window.location.hash = ''
    })

    const expectMessage = () => {
      expect(screen.getByRole('alert')).toBeInTheDocument()
      expect(screen.getByRole('link')).toHaveAttribute('href', '#left')
      expect(window.location.hash).toBe('')
    }

    it('tells the user when the refused request was a save', async () => {
      await openEditorAndRefuse('patch')
      expectMessage()
    })

    it('tells the user when changes are waiting to be saved', async () => {
      await openEditorAndRefuse('get', () =>
        queryClient.setQueryData([STATES.BUFFER], [{ id: 1 }])
      )
      expectMessage()
    })

    it('tells the user when a save is still running', async () => {
      await openEditorAndRefuse('get', () =>
        queryClient.setQueryData(
          ['appState', STATES.IS_PATCH_SURVEY_RUNNING],
          true
        )
      )
      expectMessage()
    })

    it('leaves the editor at once when everything is saved', async () => {
      await openEditorAndRefuse('get')
      await waitFor(() => expect(window.location.hash).toBe('#left'))
      expect(screen.queryByRole('alert')).toBeNull()
    })
  })
})
