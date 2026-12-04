import React from 'react'
import { renderHook, waitFor } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'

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
  const client = new QueryClient()
  return renderHook(() => useShowScriptEdit(), {
    wrapper: ({ children }) => (
      <QueryClientProvider client={client}>{children}</QueryClientProvider>
    ),
  })
}

describe('useShowScriptEdit', () => {
  beforeEach(() => mockGetUserSettingByName.mockReset())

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

  test('is off when the setting could not be loaded', async () => {
    mockGetUserSettingByName.mockResolvedValue({ httpStatus: 500 })
    const { result } = renderShowScriptEdit()

    await waitFor(() => expect(mockGetUserSettingByName).toHaveBeenCalled())
    expect(result.current).toBe(false)
  })
})
