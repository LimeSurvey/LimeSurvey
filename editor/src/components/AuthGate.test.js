import axios from 'axios'
import { act, fireEvent, render, screen, waitFor } from '@testing-library/react'
import {
  focusManager,
  onlineManager,
  QueryClientProvider,
} from '@tanstack/react-query'
import { MemoryRouter, Route, Routes } from 'react-router-dom'

import { htmlPopup, STATES, SwalAlert, URLS } from 'helpers'
import {
  recheckAuthOnDataRemoval,
  recheckAuthOnPageRestore,
} from 'helpers/authState'
import { handleAxiosError } from 'helpers/network/axiosErrorHandler'
import { clearEditorUse, markEditorUsed } from 'helpers/userActivity'
import { queryClient } from 'queryClient'

import { AuthGate } from './AuthGate'
import { SurveyCodeForm } from './TopBar/SurveyCodeForm'

// The real popups instead of the shared stubs, to test that they are closed
jest.unmock('sweetalert2')
jest.unmock('sweetalert2-react-content')

const MINUTE = 60 * 1000
const HOUR = 60 * MINUTE

// The server then keeps a page the user opened in another tab
const LEFT_BY_ITSELF = '#left?editorEnded=1'

const tokenData = () => ({
  userId: 1,
  token: 'stored',
  created: new Date().toISOString(),
  expires: new Date(Date.now() + 2 * HOUR).toISOString(),
})

const gate = (children = <p>Editor content</p>) => (
  <QueryClientProvider client={queryClient}>
    <MemoryRouter>
      <AuthGate>{children}</AuthGate>
    </MemoryRouter>
  </QueryClientProvider>
)

const renderGate = (children) => render(gate(children))

// A dialog that is part of the editor, e.g. the image editor
const editorWithDialog = (
  <>
    <p>Editor content</p>
    <div className="modal">
      <input aria-label="Alternative text" />
    </div>
  </>
)

const openPopupWithField = async () => {
  htmlPopup({ title: 'Question HTML', html: '<textarea></textarea>' })
  await waitFor(() =>
    expect(SwalAlert.getPopup()).toHaveTextContent('Question HTML')
  )
}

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

  describe('when the browser restores the page', () => {
    let stopRechecking

    const restorePage = async () => {
      stopRechecking = recheckAuthOnPageRestore()
      renderGate(<input aria-label="Editor content" />)
      await act(async () => {})
      await act(async () => answer.resolve({ data: tokenData() }))
      const field = await screen.findByLabelText('Editor content')
      fireEvent.change(field, { target: { value: 'not saved yet' } })
      queryClient.setQueryData([STATES.BUFFER], [{ id: 1 }])

      const restored = new Event('pageshow')
      restored.persisted = true
      await act(async () => window.dispatchEvent(restored))
      await waitFor(() => expect(axios.put).toHaveBeenCalledTimes(2))
    }

    afterEach(() => stopRechecking())

    it('hides the editor and its popups until the login is confirmed again', async () => {
      await restorePage()

      expect(screen.getByLabelText('Editor content')).not.toBeVisible()
      expect(document.body).toHaveClass('hide-popups')

      await act(async () => answer.resolve({ data: tokenData() }))

      await waitFor(() =>
        expect(screen.getByLabelText('Editor content')).toBeVisible()
      )
      expect(document.body).not.toHaveClass('hide-popups')
    })

    it('keeps the unsaved changes', async () => {
      await restorePage()
      await act(async () => answer.resolve({ data: tokenData() }))

      expect(screen.getByLabelText('Editor content')).toHaveValue(
        'not saved yet'
      )
    })

    it('leaves the editor when the login has ended', async () => {
      jest.replaceProperty(URLS, 'ADMIN', '#left')
      window.location.hash = ''
      await restorePage()
      await act(async () =>
        answer.reject({
          config: { method: 'put', headers: { 'X-Auth-Token': 'stored' } },
          response: {
            status: 401,
            data: { error: { code: 'INVALID_SESSION_KEY' } },
          },
        })
      )

      await waitFor(() => expect(window.location.hash).toBe(LEFT_BY_ITSELF))
      expect(screen.queryByLabelText('Editor content')).toBeNull()
      window.location.hash = ''
    })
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

  it('reports the last use also when the tab is hidden afterwards', async () => {
    jest.useFakeTimers()
    try {
      renderGate()
      await act(async () => jest.advanceTimersByTimeAsync(10))
      await act(async () => answer.resolve({ data: tokenData() }))
      axios.put.mockClear()

      markEditorUsed()
      focusManager.setFocused(false)
      await act(async () => jest.advanceTimersByTimeAsync(3 * MINUTE))

      expect(axios.put).toHaveBeenCalledTimes(1)
    } finally {
      clearEditorUse()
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

  it('checks the login again when the connection is back', async () => {
    jest.useFakeTimers()
    try {
      renderGate()
      await act(async () => jest.advanceTimersByTimeAsync(10))
      axios.put.mockImplementation(() => Promise.reject({ request: {} }))
      await act(async () => answer.reject({ request: {} }))
      await act(async () => {
        onlineManager.setOnline(false)
        await jest.advanceTimersByTimeAsync(20 * 1000)
      })
      expect(screen.getByRole('alert')).toBeInTheDocument()

      axios.put.mockImplementation(() => Promise.resolve({ data: tokenData() }))
      await act(async () => {
        onlineManager.setOnline(true)
        await jest.advanceTimersByTimeAsync(10)
      })

      expect(screen.getByText('Editor content')).toBeInTheDocument()
    } finally {
      onlineManager.setOnline(true)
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

  it('returns to the survey after the login', async () => {
    jest.replaceProperty(URLS, 'SURVEY_OVERVIEW', '#left')
    window.location.hash = ''
    render(
      <QueryClientProvider client={queryClient}>
        <MemoryRouter initialEntries={['/survey/5']}>
          <Routes>
            <Route
              path="/survey/:surveyId"
              element={<AuthGate>Editor content</AuthGate>}
            />
          </Routes>
        </MemoryRouter>
      </QueryClientProvider>
    )
    await act(async () => {})
    await act(async () => answer.resolve({ data: tokenData() }))
    await screen.findByText('Editor content')
    act(() => {
      queryClient.setQueryData(['auth'], {})
    })

    await waitFor(() =>
      expect(window.location.hash).toBe('#left?surveyid=5&editorEnded=1')
    )
    window.location.hash = ''
  })

  describe('when the login of an open editor expires in the browser', () => {
    // Resolves after the server was asked, with its answer
    const openEditorAndExpire = async (
      buffer,
      {
        prepare = () => {},
        serverAnswer = () => Promise.reject({}),
        children,
      } = {}
    ) => {
      jest.replaceProperty(URLS, 'ADMIN', '#left')
      window.location.hash = ''
      const { rerender } = renderGate(children)
      await act(async () => {})
      await act(async () => answer.resolve({ data: tokenData() }))
      await screen.findByText('Editor content')
      queryClient.setQueryData([STATES.BUFFER], buffer)
      await prepare()
      axios.put.mockImplementation(serverAnswer)

      // The computer was asleep for longer than the session lifetime: Only the
      // clock moved on, no timer ran
      jest.setSystemTime(Date.now() + 3 * HOUR)
      rerender(gate(children))
      await act(async () => jest.advanceTimersByTimeAsync(MINUTE))
      // The page reacts to the check, which is repeated without an answer
      await act(async () => jest.advanceTimersByTimeAsync(10 * 1000))
      // The redirect
      await act(async () => jest.advanceTimersByTimeAsync(10))
    }

    beforeEach(() => jest.useFakeTimers())

    afterEach(() => {
      jest.useRealTimers()
      window.location.hash = ''
    })

    it('tells the user that changes are lost', async () => {
      await openEditorAndExpire([{ id: 1 }])

      expect(screen.queryByText('Editor content')).toBeNull()
      expect(screen.getByRole('link')).toHaveAttribute('href', '#left')
      expect(window.location.hash).toBe('')
    })

    it('goes to the login page at once when everything is saved', async () => {
      await openEditorAndExpire([])

      expect(screen.queryByText('Editor content')).toBeNull()
      expect(window.location.hash).toBe(LEFT_BY_ITSELF)
      expect(screen.queryByRole('alert')).toBeNull()
    })

    it('tells the user that the input of an open popup is lost', async () => {
      await openEditorAndExpire([], { prepare: openPopupWithField })

      expect(screen.getByRole('link')).toHaveAttribute('href', '#left')
      await waitFor(() => expect(SwalAlert.getPopup()).toBeNull())
    })

    it('tells the user that the input of an open dialog is lost', async () => {
      await openEditorAndExpire([], { children: editorWithDialog })

      expect(screen.queryByText('Editor content')).toBeNull()
      expect(screen.getByRole('link')).toHaveAttribute('href', '#left')
    })

    it('leaves the editor also without a network connection', async () => {
      try {
        await openEditorAndExpire([], {
          prepare: () => onlineManager.setOnline(false),
        })

        expect(screen.queryByText('Editor content')).toBeNull()
        expect(window.location.hash).toBe(LEFT_BY_ITSELF)
      } finally {
        onlineManager.setOnline(true)
      }
    })

    it('keeps the editor when only the first request gets no answer', async () => {
      let isFirst = true
      await openEditorAndExpire([{ id: 1 }], {
        serverAnswer: () => {
          if (isFirst) {
            isFirst = false
            return Promise.reject({})
          }
          return Promise.resolve({ data: tokenData() })
        },
      })

      expect(screen.getByText('Editor content')).toBeVisible()
      expect(queryClient.getQueryData([STATES.BUFFER])).toEqual([{ id: 1 }])
    })

    it('leaves the editor when the server does not respond at all', async () => {
      await openEditorAndExpire([], {
        serverAnswer: (url, data, { timeout }) =>
          new Promise((resolve, reject) => {
            if (timeout) {
              setTimeout(() => reject({}), timeout)
            }
          }),
      })
      await act(async () => jest.advanceTimersByTimeAsync(MINUTE))
      await act(async () => jest.advanceTimersByTimeAsync(10))

      expect(screen.queryByText('Editor content')).toBeNull()
      expect(window.location.hash).toBe(LEFT_BY_ITSELF)
    })

    // E.g. the login page of a public network
    it('leaves the editor when the answer is a web page', async () => {
      await openEditorAndExpire([], {
        serverAnswer: () => Promise.resolve({ data: '<html></html>' }),
      })

      expect(screen.queryByText('Editor content')).toBeNull()
      expect(window.location.hash).toBe(LEFT_BY_ITSELF)
    })

    // Another tab with the same login extended it
    it('keeps the editor when the server still accepts the login', async () => {
      await openEditorAndExpire([{ id: 1 }], {
        serverAnswer: () => Promise.resolve({ data: tokenData() }),
      })

      expect(screen.getByText('Editor content')).toBeVisible()
      expect(window.location.hash).toBe('')
      expect(queryClient.getQueryData([STATES.BUFFER])).toEqual([{ id: 1 }])
    })
  })

  describe('when another tab removes the data stored in the browser', () => {
    let stopRechecking

    const removeStoredData = (key = 'REACT_QUERY_OFFLINE_CACHE') =>
      act(async () =>
        window.dispatchEvent(new StorageEvent('storage', { key }))
      )

    beforeEach(async () => {
      stopRechecking = recheckAuthOnDataRemoval()
      renderGate()
      await act(async () => {})
      await act(async () => answer.resolve({ data: tokenData() }))
      await screen.findByText('Editor content')
      axios.put.mockClear()
    })

    afterEach(() => stopRechecking())

    it('leaves the editor when the login has ended', async () => {
      await removeStoredData()
      expect(axios.put).toHaveBeenCalledTimes(1)
      await act(async () =>
        answer.reject({
          config: { method: 'put', headers: { 'X-Auth-Token': 'stored' } },
          response: {
            status: 401,
            data: { error: { code: 'INVALID_SESSION_KEY' } },
          },
        })
      )

      await waitFor(() =>
        expect(screen.queryByText('Editor content')).toBeNull()
      )
    })

    it('keeps showing the editor when the login is still valid', async () => {
      await removeStoredData()
      expect(screen.getByText('Editor content')).toBeVisible()

      await act(async () => answer.resolve({ data: tokenData() }))
      expect(screen.getByText('Editor content')).toBeVisible()
    })

    describe('and the server gives no answer', () => {
      beforeEach(async () => {
        jest.useFakeTimers()
        axios.put.mockImplementation(() => Promise.reject({}))
        await removeStoredData()
        // Longer than all attempts take
        await act(async () => jest.advanceTimersByTimeAsync(20 * 1000))
      })

      afterEach(() => jest.useRealTimers())

      it('keeps showing the editor', () => {
        expect(axios.put).toHaveBeenCalled()
        expect(screen.getByText('Editor content')).toBeVisible()
        expect(screen.queryByRole('alert')).toBeNull()
      })

      it('still tells the user when changes are lost later', async () => {
        queryClient.setQueryData([STATES.BUFFER], [{ id: 1 }])
        await act(async () => {
          handleAxiosError({
            config: { method: 'get', headers: { 'X-Auth-Token': 'stored' } },
            response: {
              status: 401,
              data: { error: { code: 'INVALID_SESSION_KEY' } },
            },
          })
          await jest.advanceTimersByTimeAsync(10)
        })

        expect(screen.getByRole('link')).toBeInTheDocument()
      })
    })

    it('does not check the login when other data is removed', async () => {
      await removeStoredData('other')
      expect(axios.put).not.toHaveBeenCalled()
    })
  })

  describe('when the server refuses the token of an open editor', () => {
    const openEditorAndRefuse = async (
      method,
      prepare = () => {},
      children
    ) => {
      // jsdom only supports navigating to a hash
      jest.replaceProperty(URLS, 'ADMIN', '#left')
      window.location.hash = ''
      renderGate(children)
      await act(async () => {})
      await act(async () => answer.resolve({ data: tokenData() }))
      await screen.findByText('Editor content')
      await prepare()

      await act(async () => {
        handleAxiosError({
          config: { method, headers: { 'X-Auth-Token': 'stored' } },
          response: {
            status: 401,
            data: { error: { code: 'INVALID_SESSION_KEY' } },
          },
        })
      })
      // Longer than the redirect takes
      await act(async () => new Promise((resolve) => setTimeout(resolve, 20)))
      expect(screen.queryByText('Editor content')).toBeNull()
    }

    afterEach(() => {
      window.location.hash = ''
    })

    it.each([
      ['the refused request was a save', 'patch', () => {}],
      [
        'changes are waiting to be saved',
        'get',
        () => queryClient.setQueryData([STATES.BUFFER], [{ id: 1 }]),
      ],
      [
        'a save is still running',
        'get',
        () =>
          queryClient.setQueryData(
            ['appState', STATES.IS_PATCH_SURVEY_RUNNING],
            true
          ),
      ],
    ])(
      'tells the user that changes are lost when %s',
      async (unused, method, prepare) => {
        await openEditorAndRefuse(method, prepare)

        expect(screen.getByRole('alert')).toBeInTheDocument()
        expect(screen.getByRole('link')).toHaveAttribute('href', '#left')
        expect(window.location.hash).toBe('')
      }
    )

    it('closes an open popup, which is not part of the editor', async () => {
      await openEditorAndRefuse('patch', async () => {
        htmlPopup({ title: 'Question HTML' })
        await waitFor(() =>
          expect(SwalAlert.getPopup()).toHaveTextContent('Question HTML')
        )
      })

      await waitFor(() => expect(SwalAlert.getPopup()).toBeNull())
      expect(screen.getByRole('alert')).toBeInTheDocument()
    })

    it('tells the user that the input of an open popup is lost', async () => {
      await openEditorAndRefuse('get', openPopupWithField)

      expect(screen.getByRole('link')).toHaveAttribute('href', '#left')
    })

    it('tells the user that the input of an open dialog is lost', async () => {
      await openEditorAndRefuse('get', undefined, editorWithDialog)

      expect(screen.getByRole('link')).toHaveAttribute('href', '#left')
    })

    it('tells the user that a typed internal title is lost', async () => {
      await openEditorAndRefuse(
        'get',
        () =>
          fireEvent.change(document.getElementById('internal-title-input'), {
            target: { value: 'not saved yet' },
          }),
        <>
          <p>Editor content</p>
          <SurveyCodeForm isNew onSave={() => {}} onCancel={() => {}} />
        </>
      )

      expect(screen.getByRole('link')).toHaveAttribute('href', '#left')
    })

    it('goes to the login page at once when an open popup has no input', async () => {
      await openEditorAndRefuse('get', async () => {
        htmlPopup({ title: 'Are you sure?', html: '<p>Text</p>' })
        await waitFor(() => expect(SwalAlert.getPopup()).not.toBeNull())
      })

      await waitFor(() => expect(window.location.hash).toBe(LEFT_BY_ITSELF))
      expect(screen.queryByRole('link')).toBeNull()
    })

    it('goes to the login page at once when everything is saved', async () => {
      await openEditorAndRefuse('get')

      await waitFor(() => expect(window.location.hash).toBe(LEFT_BY_ITSELF))
      expect(screen.queryByRole('alert')).toBeNull()
    })
  })
})
