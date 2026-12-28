import { act, render, screen, waitFor } from '@testing-library/react'
import { QueryClientProvider } from '@tanstack/react-query'
import { MemoryRouter, Route, Routes } from 'react-router-dom'

import { STATES, URLS } from 'helpers'
import { handleAxiosError } from 'helpers/network/axiosErrorHandler'
import { PermissionsProvider } from 'providers/PermissionsProvider'
import { persistOptions, queryClient } from 'queryClient'
import { RestClient } from 'services'

import { AuthGate } from './AuthGate'

const permissions = { global: {}, survey: {}, effective: { surveyRead: true } }

const refusal = (code) => ({
  config: { headers: { 'X-Auth-Token': 'stored' } },
  response: { status: 401, data: { error: { code } } },
})

const renderEditor = async () => {
  render(
    <QueryClientProvider client={queryClient}>
      <MemoryRouter initialEntries={['/survey/1']}>
        <Routes>
          <Route
            path="/survey/:surveyId"
            element={
              <AuthGate>
                <PermissionsProvider>
                  <p>Editor content</p>
                </PermissionsProvider>
              </AuthGate>
            }
          />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>
  )
  await act(async () => {})
}

describe('AuthGate', () => {
  const demoMode = process.env.REACT_APP_DEMO_MODE
  let answer

  beforeEach(() => {
    // The demo mode of the test script needs no login
    process.env.REACT_APP_DEMO_MODE = 'false'
    jest.spyOn(console, 'error').mockImplementation(() => {})
    jest.spyOn(RestClient.prototype, 'get').mockImplementation(
      () =>
        new Promise((resolve) => {
          answer = {
            accept: () => resolve({ permissions }),
            refuse: (code) => resolve(handleAxiosError(refusal(code))),
          }
        })
    )
    // jsdom only supports navigating to a hash
    jest.replaceProperty(URLS, 'SURVEY_OVERVIEW', '#overview')
    window.location.hash = ''
    // As stored by an earlier visit
    queryClient.setQueryData(['appState', STATES.USER_PERMISSIONS], {
      ...permissions,
      surveyId: '1',
    })
    queryClient.setQueryData(['auth'], {
      userId: 1,
      token: 'stored',
      created: new Date().toISOString(),
      expires: new Date(Date.now() + 60 * 60 * 1000).toISOString(),
    })
  })

  afterEach(() => {
    process.env.REACT_APP_DEMO_MODE = demoMode
    queryClient.clear()
    jest.restoreAllMocks()
  })

  const expectLoginPage = async () => {
    await waitFor(
      () => expect(window.location.hash).toBe('#overview?surveyid=1'),
      { timeout: 3000 }
    )
    expect(screen.queryByText('Editor content')).toBeNull()
  }

  it('shows the editor only after the server accepted the stored token', async () => {
    await renderEditor()
    expect(screen.queryByText('Editor content')).toBeNull()

    await act(async () => answer.accept())
    expect(screen.getByText('Editor content')).toBeInTheDocument()
  })

  it('never shows the editor when the server refuses the stored token', async () => {
    await renderEditor()
    await act(async () => answer.refuse('INVALID_SESSION_KEY'))

    expect(screen.queryByText('Editor content')).toBeNull()
    await expectLoginPage()
  })

  it('leaves the open editor when the server refuses the token of a request', async () => {
    await renderEditor()
    await act(async () => answer.accept())

    act(() => {
      handleAxiosError(refusal('INVALID_SESSION_KEY'))
    })

    await expectLoginPage()
  })

  it('stays in the editor when only a permission is missing', async () => {
    await renderEditor()
    await act(async () => answer.accept())

    act(() => {
      handleAxiosError(refusal(undefined))
    })

    expect(screen.getByText('Editor content')).toBeInTheDocument()
    expect(queryClient.getQueryData(['auth']).token).toBe('stored')
  })

  it('goes to the login page again when the back button restores the page', async () => {
    queryClient.setQueryData(['auth'], {})
    await renderEditor()
    await expectLoginPage()

    window.location.hash = ''
    window.dispatchEvent(new Event('pageshow'))

    expect(window.location.hash).toBe('#overview?surveyid=1')
  })

  it('does not store the top bar, which is shown before the server is asked', () => {
    const isStored = (state) => {
      const queryKey = ['appState', state]
      queryClient.setQueryDefaults(queryKey, { meta: { persist: true } })
      queryClient.setQueryData(queryKey, { surveyId: 1 })
      return persistOptions.dehydrateOptions.shouldDehydrateQuery(
        queryClient.getQueryCache().find({ queryKey })
      )
    }

    expect(isStored(STATES.SURVEY_HASH)).toBe(true)
    expect(isStored(STATES.TOPBAR_CONFIG)).toBe(false)
  })
})
