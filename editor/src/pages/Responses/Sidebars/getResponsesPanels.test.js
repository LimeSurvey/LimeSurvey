import {
  getDefaultResultsMenu,
  getResponsesPanels,
  isResultsMenuAllowed,
  panelItemsKeys,
  panelOptions,
} from './getResponsesPanels'

global.t = (key) => key

const getMenus = (canViewStatistics, canViewResponses = true) =>
  panelOptions(canViewStatistics, canViewResponses)[
    getResponsesPanels().results.panel
  ].map((entry) => entry.menu)

describe('Results menu', () => {
  test('Should offer the overview, the responses and the statistics with the statistics permission', () => {
    expect(getMenus(true)).toEqual([
      panelItemsKeys.overview,
      panelItemsKeys.list,
      panelItemsKeys.statistics,
    ])
    expect(getDefaultResultsMenu(true)).toBe(panelItemsKeys.overview)
  })

  test('Should only offer the responses without the statistics permission', () => {
    expect(getMenus(false)).toEqual([panelItemsKeys.list])
    expect(getDefaultResultsMenu(false)).toBe(panelItemsKeys.list)
  })

  test('Should hide the responses list without the response read permission', () => {
    expect(getMenus(true, false)).toEqual([
      panelItemsKeys.overview,
      panelItemsKeys.statistics,
    ])
    expect(getDefaultResultsMenu(true)).toBe(panelItemsKeys.overview)
  })

  test.each([undefined, 'unknown'])(
    'Should only open the menu %s, which shows the overview, with the statistics permission',
    (menu) => {
      expect(isResultsMenuAllowed(menu, false, true)).toBe(false)
      expect(isResultsMenuAllowed(menu, true, false)).toBe(true)
    }
  )
})
