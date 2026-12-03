import pluginManager from 'plugins/PluginManager'
import { PLUGIN_SLOTS } from 'plugins/slots'
import { getNotSupportedQuestionTypeInfo } from './getNotSupportedQuestionTypeInfo'
import { getQuestionTypeInfo } from './getQuestionTypeInfo'

/**
 * Returns the question types added by plugins (PLUGIN_SLOTS.QUESTION_TYPES), keyed by question theme name.
 *
 * They are read when they are needed, not when this module is loaded: A plugin registry may import
 * components that import this module.
 *
 * @returns {Object<string, {view: ?Function, edit: ?Function, preview: ?Function, cell: ?Function, category: ?string, sortOrder: ?number}>}
 *   The editor entries of the plugin question types
 */
export const getPluginQuestionTypes = () =>
  pluginManager.getPlugin(PLUGIN_SLOTS.QUESTION_TYPES) || {}

/**
 * Returns the component that shows a question theme in the given mode: The core component, or else the
 * component of a question type added by a plugin. A plugin can't replace or add the component of a core
 * question theme, also not for a mode core has no component for.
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

  // The plugin entry first: This runs for every question
  const pluginComponent = getPluginQuestionTypes()[questionThemeName]?.[mode]
  if (!pluginComponent || isCoreQuestionTheme(questionThemeName)) {
    return undefined
  }

  return pluginComponent
}

/**
 * Returns whether a question theme is one of the core question themes the editor knows: the ones it renders
 * and the ones it only previews.
 *
 * @param {string} questionThemeName The question theme name
 * @returns {boolean} True for a core question theme
 */
const isCoreQuestionTheme = (questionThemeName) =>
  [
    ...Object.values(getQuestionTypeInfo()),
    ...Object.values(getNotSupportedQuestionTypeInfo()),
  ].some(({ theme }) => theme === questionThemeName)

/**
 * Returns whether a question theme belongs to a question type added by a plugin that the editor can show:
 * The plugin registered a 'view' component, which shows the question in the editor ('edit', for the focused
 * question, is optional). The editor supports such a question like a core question: The question type selector
 * offers it, the question isn't greyed out and its settings can be changed. A plugin can't make a core question
 * theme supported.
 *
 * @param {string} questionThemeName The question theme name
 * @returns {boolean} True if a plugin shows the question theme in the editor
 */
export const isPluginQuestionTheme = (questionThemeName) =>
  // The plugin entry first: Without one, the core themes don't need to be checked
  !!getPluginQuestionTypes()[questionThemeName]?.view &&
  !isCoreQuestionTheme(questionThemeName)

/**
 * Returns the component a question type added by a plugin shows its answers with in the responses table
 * ('cell'), e.g. a signature as image. It gets the values of the cell, like the preview component. Without
 * it, the answers are shown as text. A plugin can't replace the cell of a core question theme.
 *
 * @param {string} questionThemeName The question theme name
 * @returns {Function|undefined} The component, or undefined to show the answers as text
 */
export const getPluginCellComponent = (questionThemeName) => {
  // The plugin entry first: This runs for every cell of the responses table
  const cell = getPluginQuestionTypes()[questionThemeName]?.cell
  if (!cell || isCoreQuestionTheme(questionThemeName)) {
    return undefined
  }

  return cell
}
