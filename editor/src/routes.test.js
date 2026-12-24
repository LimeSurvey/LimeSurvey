import axios from 'axios'
import { act, render, screen } from '@testing-library/react'
import { QueryClientProvider } from '@tanstack/react-query'
import { MemoryRouter } from 'react-router-dom'

import { STATES } from 'helpers'
import { queryClient } from 'queryClient'

import routes from './routes'

jest.mock('components/TopBar', () => ({
  TopBar: () => <p>Top bar</p>,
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

  it('shows the stored top bar only after the server confirmed the login', async () => {
    process.env.REACT_APP_DEMO_MODE = 'false'
    const auth = {
      userId: 1,
      token: 'stored',
      created: new Date().toISOString(),
      expires: new Date(Date.now() + 60 * 60 * 1000).toISOString(),
    }
    let confirm
    jest
      .spyOn(axios, 'put')
      .mockReturnValue(new Promise((resolve) => (confirm = resolve)))
    queryClient.setQueryData(['auth'], auth)
    queryClient.setQueryData(['appState', STATES.TOPBAR_CONFIG], {
      surveyId: 1,
    })

    render(
      <QueryClientProvider client={queryClient}>
        <MemoryRouter>{routes[0].element}</MemoryRouter>
      </QueryClientProvider>
    )
    await act(async () => {})
    expect(screen.queryByText('Top bar')).toBeNull()

    await act(async () => confirm({ data: auth }))
    expect(await screen.findByText('Top bar')).toBeInTheDocument()
  })
})
