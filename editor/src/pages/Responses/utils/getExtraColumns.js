import pluginManager from 'plugins/PluginManager'
import { PLUGIN_SLOTS } from 'plugins/slots'

/**
 * Get the extra response columns that plugins add to the responses table.
 * The registry entry is a function ({ survey }) => column definitions.
 * Extra columns are neither sortable nor filterable: Both run on the server, which doesn't know them.
 * A failing entry or one that returns no list adds no columns, and entries without a string id are
 * skipped, so a plugin can't break the table.
 *
 * @param {object} survey The survey of the table
 * @returns {object[]} TanStack column definitions
 */
export const getExtraColumns = (survey) => {
  const provider = pluginManager.getPlugin(
    PLUGIN_SLOTS.RESPONSES_TABLE_EXTRA_COLUMNS
  )
  if (typeof provider !== 'function') {
    return []
  }
  let columns
  try {
    columns = provider({ survey })
  } catch (error) {
    // eslint-disable-next-line no-console
    console.error('Extra response columns could not be added', error)
    return []
  }
  if (!Array.isArray(columns)) {
    return []
  }
  return columns
    .filter((column) => typeof column?.id === 'string' && column.id !== '')
    .map((column) => ({
      ...column,
      enableSorting: false,
      enableColumnFilter: false,
    }))
}
