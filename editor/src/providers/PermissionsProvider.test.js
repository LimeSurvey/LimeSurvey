import { screen, waitFor } from '@testing-library/react'

import 'tests/mocks'
import { renderWithProviders, setAppState } from 'tests/testUtils'
import { STATES } from 'helpers'
import { queryClient } from 'queryClient'

import { PermissionsProvider } from './PermissionsProvider'

const mockGetUserPermissions = jest.fn()

jest.mock('hooks/useUserService', () => ({
  useUserService: () => ({ getUserPermissions: mockGetUserPermissions }),
}))

const permissionsWithArchiveExport = (surveyArchiveExport) => ({
  permissions: {
    global: {},
    survey: {},
    effective: { surveyRead: true, surveyArchiveExport },
  },
})

// Resolves after a moment, like a real request: The app state is only
// initialized once the provider rendered
const respondWith = (value) => () =>
  new Promise((resolve) => setTimeout(() => resolve(value), 10))
const failWith = (error) => () =>
  new Promise((resolve, reject) => setTimeout(() => reject(error), 10))

const getEffectivePermissions = () =>
  queryClient.getQueryData(['appState', STATES.USER_PERMISSIONS])?.effective

const renderProvider = async () => {
  await renderWithProviders(
    <PermissionsProvider>
      <p>Editor content</p>
    </PermissionsProvider>
  )
  await screen.findByText('Editor content')
}

describe('PermissionsProvider reload', () => {
  beforeEach(() => {
    mockGetUserPermissions.mockReset()
  })

  test('Should load the permissions again when a reload is requested, keeping the editor shown', async () => {
    mockGetUserPermissions
      .mockImplementationOnce(respondWith(permissionsWithArchiveExport(false)))
      .mockImplementationOnce(respondWith(permissionsWithArchiveExport(true)))
    await renderProvider()

    await setAppState(STATES.PERMISSIONS_RELOAD_REQUEST, 1)

    await waitFor(() =>
      expect(getEffectivePermissions().surveyArchiveExport).toBe(true)
    )
    expect(screen.getByText('Editor content')).toBeInTheDocument()
    expect(screen.queryByText('Checking permissions...')).toBeNull()
  })

  test('Should keep the loaded permissions when the reload fails', async () => {
    mockGetUserPermissions
      .mockImplementationOnce(respondWith(permissionsWithArchiveExport(false)))
      .mockImplementationOnce(failWith(new Error('Network error')))
    await renderProvider()

    await setAppState(STATES.PERMISSIONS_RELOAD_REQUEST, 2)

    await waitFor(() => expect(mockGetUserPermissions).toHaveBeenCalledTimes(2))
    expect(screen.getByText('Editor content')).toBeInTheDocument()
    expect(getEffectivePermissions().surveyArchiveExport).toBe(false)
  })
})
