import pluginManager from 'plugins/PluginManager'
import { PLUGIN_SLOTS } from 'plugins/slots'

import { getExtraColumns } from './getExtraColumns'

jest.mock('plugins/PluginManager', () => ({
  __esModule: true,
  default: { getPlugin: jest.fn(), hasPlugin: jest.fn() },
}))

const survey = { sid: 1 }

describe('getExtraColumns', () => {
  beforeEach(() => {
    pluginManager.getPlugin.mockReset()
  })

  test('returns no columns without a registry entry', () => {
    expect(getExtraColumns(survey)).toEqual([])
  })

  test('passes the survey to the registry entry and forces columns to be neither sortable nor filterable', () => {
    const provider = jest.fn(() => [{ id: 'extra', enableSorting: true }])
    pluginManager.getPlugin.mockImplementation((slot) =>
      slot === PLUGIN_SLOTS.RESPONSES_TABLE_EXTRA_COLUMNS ? provider : undefined
    )

    const columns = getExtraColumns(survey)

    expect(provider).toHaveBeenCalledWith({ survey })
    expect(columns).toEqual([
      { id: 'extra', enableSorting: false, enableColumnFilter: false },
    ])
  })

  test('returns no columns when the registry entry fails', () => {
    pluginManager.getPlugin.mockReturnValue(() => {
      throw new Error('broken plugin')
    })

    expect(getExtraColumns(survey)).toEqual([])
  })

  test('skips entries that are no column with a string id, so they cannot break the table', () => {
    pluginManager.getPlugin.mockReturnValue(() => [
      null,
      'column',
      { header: 'No id' },
      { id: 3 },
      { id: 'valid' },
    ])

    expect(getExtraColumns(survey).map(({ id }) => id)).toEqual(['valid'])
  })

  test('returns no columns when the registry entry returns no list', () => {
    pluginManager.getPlugin.mockReturnValue(() => null)

    expect(getExtraColumns(survey)).toEqual([])
  })
})
