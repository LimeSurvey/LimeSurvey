import axios from 'axios'
import { act, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { QueryClientProvider } from '@tanstack/react-query'
import { MemoryRouter } from 'react-router-dom'

import { STATES } from 'helpers'
import { recheckAuthOnPageRestore } from 'helpers/authState'
import { queryClient } from 'queryClient'

import routes from './routes'

jest.mock('components/TopBar', () => ({
  TopBar: () => <input aria-label="Top bar" />,
}))

// The charts of the responses page use modules Jest can't parse
jest.mock('pages/Responses/Responses', () => ({ Responses: () => null }))

describe('root layout', () => {
  const demoMode = process.env.REACT_APP_DEMO_MODE

  afterEach(() => {
    process.env.REACT_APP_DEMO_MODE = demoMode
    queryClient.clear()
    jest.restoreAllMocks()
  })

  const auth = () => ({
    userId: 1,
    token: 'stored',
    created: new Date().toISOString(),
    expires: new Date(Date.now() + 60 * 60 * 1000).toISOString(),
  })
  let answer

  const renderLayout = async () => {
    process.env.REACT_APP_DEMO_MODE = 'false'
    jest.spyOn(axios, 'put').mockImplementation(
      () =>
        new Promise((resolve, reject) => {
          answer = { resolve, reject }
        })
    )
    queryClient.setQueryData(['auth'], auth())
    queryClient.setQueryData(['appState', STATES.TOPBAR_CONFIG], {
      surveyId: 1,
    })

    render(
      <QueryClientProvider client={queryClient}>
        <MemoryRouter>{routes[0].element}</MemoryRouter>
      </QueryClientProvider>
    )
    await act(async () => {})
  }

  it('shows the stored top bar only after the server confirmed the login', async () => {
    await renderLayout()
    expect(screen.queryByLabelText('Top bar')).toBeNull()

    await act(async () => answer.resolve({ data: auth() }))
    expect(await screen.findByLabelText('Top bar')).toBeVisible()
  })

  describe('when the browser restores the page', () => {
    let stopRechecking

    const restorePage = async () => {
      stopRechecking = recheckAuthOnPageRestore()
      await renderLayout()
      await act(async () => answer.resolve({ data: auth() }))
      fireEvent.change(await screen.findByLabelText('Top bar'), {
        target: { value: 'not saved yet' },
      })

      const restored = new Event('pageshow')
      restored.persisted = true
      await act(async () => window.dispatchEvent(restored))
      await waitFor(() => expect(axios.put).toHaveBeenCalledTimes(2))
    }

    afterEach(() => stopRechecking())

    it('hides the top bar until the login is confirmed again, but keeps its input', async () => {
      await restorePage()
      expect(screen.getByLabelText('Top bar')).not.toBeVisible()

      await act(async () => answer.resolve({ data: auth() }))

      await waitFor(() =>
        expect(screen.getByLabelText('Top bar')).toBeVisible()
      )
      expect(screen.getByLabelText('Top bar')).toHaveValue('not saved yet')
    })

    it('removes the top bar when the login has ended', async () => {
      jest.spyOn(console, 'error').mockImplementation(() => {})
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

      await waitFor(() => expect(screen.queryByLabelText('Top bar')).toBeNull())
    })
  })
})
