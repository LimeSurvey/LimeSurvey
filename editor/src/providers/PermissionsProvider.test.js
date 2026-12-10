import React from 'react'
import { render, screen, waitFor } from '@testing-library/react'
import { QueryClientProvider } from '@tanstack/react-query'

import { queryClient } from 'queryClient'
import { STATES } from 'helpers'

import { PermissionsProvider } from './PermissionsProvider'

const mockGetUserPermissions = jest.fn()

jest.mock('react-router-dom', () => ({
  useParams: () => ({ surveyId: '123' }),
  useLocation: () => ({ pathname: '/survey/123' }),
}))

jest.mock('hooks', () => ({
  ...jest.requireActual('hooks/useAppState'),
  useAuth: () => ({ token: 'token' }),
  useUserService: () => ({ getUserPermissions: mockGetUserPermissions }),
}))

globalThis.t = (text) => text

const renderWithEffective = async (effective) => {
  mockGetUserPermissions.mockResolvedValue({
    permissions: { global: {}, survey: {}, effective },
  })
  render(
    <QueryClientProvider client={queryClient}>
      <PermissionsProvider>
        <div>editor</div>
      </PermissionsProvider>
    </QueryClientProvider>
  )
  await screen.findByText('editor')
}

const getScriptUpdatePermission = () =>
  queryClient.getQueryData(['appState', STATES.HAS_SCRIPT_UPDATE_PERMISSION])

describe('PermissionsProvider', () => {
  beforeEach(() => {
    queryClient.clear()
    // Existing app state, as in the editor: Without data, the state would
    // load its initial value after the permissions and overwrite them
    queryClient.setQueryData(['appState', STATES.USER_PERMISSIONS], null)
  })

  test('tells whether the user may save question scripts', async () => {
    await renderWithEffective({ surveyRead: true, scriptUpdate: true })

    await waitFor(() => expect(getScriptUpdatePermission()).toBe(true))
  })

  test('without the flag, the user may not save question scripts', async () => {
    await renderWithEffective({ surveyRead: true, surveyUpdate: true })

    await waitFor(() => expect(getScriptUpdatePermission()).toBe(false))
  })
})
