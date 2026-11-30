import { renderHook } from '@testing-library/react'

import pluginManager from 'plugins/PluginManager'
import { PLUGIN_SLOTS } from 'plugins/slots'

import { useExtraResponseActions } from './useExtraResponseActions'

jest.mock('plugins/PluginManager', () => ({
  __esModule: true,
  default: { getPlugin: jest.fn(), hasPlugin: jest.fn() },
}))

const survey = { sid: 7 }
const table = {}

describe('useExtraResponseActions', () => {
  beforeEach(() => {
    pluginManager.getPlugin.mockReset()
  })

  test('returns no actions without a plugin', () => {
    const { result } = renderHook(() =>
      useExtraResponseActions({ survey, table })
    )

    expect(result.current({ id: 1 })).toEqual([])
  })

  test('calls the plugin hook once for the table and returns its actions per response', () => {
    const usePluginActions = jest.fn(() => (response) => [
      { label: `Action ${response.id}`, onClick: () => {} },
    ])
    pluginManager.getPlugin.mockImplementation((slot) =>
      slot === PLUGIN_SLOTS.RESPONSE_ACTIONS_EXTRA_ITEMS
        ? usePluginActions
        : undefined
    )

    const { result } = renderHook(() =>
      useExtraResponseActions({ survey, table })
    )

    expect(usePluginActions).toHaveBeenCalledTimes(1)
    expect(usePluginActions).toHaveBeenCalledWith({ survey, table })
    expect(result.current({ id: 3 })[0].label).toBe('Action 3')
  })

  test('returns no actions when the plugin hook returns no function', () => {
    pluginManager.getPlugin.mockReturnValue(() => [])

    const { result } = renderHook(() =>
      useExtraResponseActions({ survey, table })
    )

    expect(result.current({ id: 1 })).toEqual([])
  })
})
