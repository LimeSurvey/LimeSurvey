import pluginManager from 'plugins/PluginManager'
import { PLUGIN_SLOTS } from 'plugins/slots'

/** No extra actions for a response. */
const noActions = () => []

/** Used without a plugin, so the table always calls one hook. */
const useNoPluginActions = () => noActions

/**
 * Get the extra "Response actions" of plugins, once per table.
 *
 * The registry entry is a React hook ({ survey, table }) => (response) => menu items. The table calls it
 * once per render; each row's menu calls the returned function with its response. The registry doesn't
 * change while the app runs, so every render calls the same hook.
 *
 * @param {object} options
 * @param {object} options.survey The survey of the table
 * @param {object} options.table The TanStack table, e.g. for the responses of the current page
 * @returns {function(object): object[]} Menu items of a response
 */
export const useExtraResponseActions = ({ survey, table }) => {
  const hook = pluginManager.getPlugin(
    PLUGIN_SLOTS.RESPONSE_ACTIONS_EXTRA_ITEMS
  )
  const usePluginActions =
    typeof hook === 'function' ? hook : useNoPluginActions
  const getActions = usePluginActions({ survey, table })
  return typeof getActions === 'function' ? getActions : noActions
}
