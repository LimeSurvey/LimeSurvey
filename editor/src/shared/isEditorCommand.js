/**
 * Whether text typed into a content editor is a command for an editor plugin (e.g. a menu opened by "/")
 * rather than content. A command isn't saved: the field keeps its saved text until the command replaces it.
 *
 * The core editor has no commands. Override this file to add some.
 *
 * @param {string} value The text of the field, possibly HTML.
 * @returns {boolean} True if the text must not be saved.
 */
// eslint-disable-next-line no-unused-vars
export const isEditorCommand = (value) => false
