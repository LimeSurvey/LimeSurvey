import React from 'react'
import { act, renderHook, waitFor } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'

import { STATES } from 'helpers'

import { useShowScriptEdit } from './useShowScriptEdit'

const mockGetUserSettingByName = jest.fn()

jest.mock('services', () => ({
  UserSettingsService: jest.fn().mockImplementation(() => ({
    getUserSettingByName: mockGetUserSettingByName,
  })),
}))

jest.mock('./useAuth', () => ({
  __esModule: true,
  default: () => ({ token: 'token' }),
}))

const renderShowScriptEdit = () => {
  // No automatic retries with their delays: The tests load again themselves
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  })
  return {
    client,
    ...renderHook(() => useShowScriptEdit(), {
      wrapper: ({ children }) => (
        <QueryClientProvider client={client}>{children}</QueryClientProvider>
      ),
    }),
  }
}

describe('useShowScriptEdit', () => {
  // npm test runs in demo mode, where the setting isn't loaded
  const demoMode = process.env.REACT_APP_DEMO_MODE

  beforeEach(() => {
    mockGetUserSettingByName.mockReset()
    delete process.env.REACT_APP_DEMO_MODE
  })

  afterEach(() => {
    // Assigning undefined would set the string "undefined"
    if (demoMode === undefined) {
      delete process.env.REACT_APP_DEMO_MODE
    } else {
      process.env.REACT_APP_DEMO_MODE = demoMode
    }
  })

  test('is off and not loaded in demo mode', async () => {
    process.env.REACT_APP_DEMO_MODE = 'true'
    const { result } = renderShowScriptEdit()

    expect(result.current).toBe(false)
    expect(mockGetUserSettingByName).not.toHaveBeenCalled()
  })

  test('is on when the setting is "1"', async () => {
    mockGetUserSettingByName.mockResolvedValue('1')
    const { result } = renderShowScriptEdit()

    await waitFor(() => expect(result.current).toBe(true))
    expect(mockGetUserSettingByName).toHaveBeenCalledWith('showScriptEdit')
  })

  test('is off when the setting is "0"', async () => {
    mockGetUserSettingByName.mockResolvedValue('0')
    const { result } = renderShowScriptEdit()

    await waitFor(() => expect(mockGetUserSettingByName).toHaveBeenCalled())
    expect(result.current).toBe(false)
  })

  test('is on when the setting was never saved, like the classic default', async () => {
    mockGetUserSettingByName.mockResolvedValue({ httpStatus: 404 })
    const { result } = renderShowScriptEdit()

    await waitFor(() => expect(result.current).toBe(true))
  })

  test('is off while the setting could not be loaded, and on once it loads again', async () => {
    mockGetUserSettingByName
      .mockResolvedValueOnce({ httpStatus: 500 })
      .mockResolvedValueOnce('1')
    const { result, client } = renderShowScriptEdit()

    await waitFor(() =>
      expect(client.getQueryState([STATES.SHOW_SCRIPT_EDIT])?.status).toBe(
        'error'
      )
    )
    expect(result.current).toBe(false)

    // The error isn't kept as the setting: Loading again can still turn it on
    await act(() =>
      client.refetchQueries({ queryKey: [STATES.SHOW_SCRIPT_EDIT] })
    )
    await waitFor(() => expect(result.current).toBe(true))
  })
})
