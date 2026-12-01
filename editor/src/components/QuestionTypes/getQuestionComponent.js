import pluginManager from 'plugins/PluginManager'
import { PLUGIN_SLOTS } from 'plugins/slots'

/**
 * Returns the question types added by plugins (PLUGIN_SLOTS.QUESTION_TYPES), keyed by question theme name.
 *
 * They are read when they are needed, not when this module is loaded: A plugin registry may import
 * components that import this module.
 *
 * @returns {Object<string, {view: ?Function, edit: ?Function, preview: ?Function, category: ?string, sortOrder: ?number}>}
 *   The editor entries of the plugin question types
 */
export const getPluginQuestionTypes = () =>
  pluginManager.getPlugin(PLUGIN_SLOTS.QUESTION_TYPES) || {}

/**
 * Returns the component that shows a question theme in the given mode: The core component, or else the
 * component of a question type added by a plugin. A plugin can't replace the component of a core question
 * theme.
 *
 * @param {Object<string, Function>} coreComponents The core components of the mode, keyed by question theme name
 * @param {string} questionThemeName The question theme name
 * @param {'view'|'edit'|'preview'} mode The mode: 'view' and 'edit' in the editor, 'preview' in the responses
 * @returns {Function|undefined} The component, or undefined if neither core nor a plugin has one
 */
export const getQuestionComponent = (
  coreComponents,
  questionThemeName,
  mode
) => {
  if (Object.prototype.hasOwnProperty.call(coreComponents, questionThemeName)) {
    return coreComponents[questionThemeName]
  }

  return getPluginQuestionTypes()[questionThemeName]?.[mode]
}
