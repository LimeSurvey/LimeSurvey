import { SurveyStructureIcon } from 'components/icons'
import { TAB_KEYS } from '../utils'

export const getResponsesPanels = () => {
  return {
    results: {
      label: t('Results'),
      panel: 'results',
      icon: SurveyStructureIcon,
      defaultMenu: panelItemsKeys.overview,
    },
  }
}

export const panelItemsKeys = {
  overview: TAB_KEYS.OVERVIEW,
  list: TAB_KEYS.RESPONSES,
  statistics: TAB_KEYS.STATISTICS,
}

// The menu entries that show statistics, which need the statistics permission
const STATISTICS_MENUS = [panelItemsKeys.overview, panelItemsKeys.statistics]

/**
 * Returns the menu entry of the results panel that opens first.
 * @param {boolean} canViewStatistics Whether the user may see the statistics.
 * @returns {string} The menu key: The overview, or the responses list without the statistics permission.
 */
export const getDefaultResultsMenu = (canViewStatistics) =>
  canViewStatistics ? panelItemsKeys.overview : panelItemsKeys.list

/**
 * Returns whether the user may open a menu entry of the results panel.
 * @param {string} menu The menu key.
 * @param {boolean} canViewStatistics Whether the user may see the statistics.
 * @param {boolean} canViewResponses Whether the user may list the responses.
 * @returns {boolean} Whether the menu entry may be opened.
 */
export const isResultsMenuAllowed = (
  menu,
  canViewStatistics,
  canViewResponses
) =>
  STATISTICS_MENUS.includes(menu)
    ? canViewStatistics
    : menu !== panelItemsKeys.list || canViewResponses

/**
 * Returns the menu entries of the results panels.
 * @param {boolean} [canViewStatistics=true] Whether the user may see the
 *   statistics: The overview and the statistics need that permission, so they
 *   are hidden without it.
 * @param {boolean} [canViewResponses=true] Whether the user may list the
 *   responses: The responses list is hidden without it.
 * @returns {Object} The menu entries per panel.
 */
export const panelOptions = (
  canViewStatistics = true,
  canViewResponses = true
) => {
  const entries = [
    {
      label: t('Results overview'),
      labelEditor: t('Results overview'),
      menu: panelItemsKeys.overview,
    },
    {
      label: t('Responses list'),
      labelEditor: t('Responses list'),
      menu: TAB_KEYS.RESPONSES,
    },
    {
      label: t('Statistics'),
      labelEditor: t('Statistics'),
      menu: panelItemsKeys.statistics,
    },
  ]

  return {
    [getResponsesPanels().results.panel]: entries.filter((entry) =>
      isResultsMenuAllowed(entry.menu, canViewStatistics, canViewResponses)
    ),
  }
}
