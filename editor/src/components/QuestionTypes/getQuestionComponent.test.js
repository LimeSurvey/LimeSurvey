import pluginManager from 'plugins/PluginManager'
import { PLUGIN_SLOTS } from 'plugins/slots'

import { getQuestionComponent } from './getQuestionComponent'

jest.mock('plugins/PluginManager', () => ({
  __esModule: true,
  default: { getPlugin: jest.fn() },
}))

const CoreText = () => null
const PluginView = () => null
const PluginEdit = () => null
const PluginPreview = () => null

const coreComponents = { shortfreetext: CoreText }

/**
 * Lets the plugin registry return the given question types for the QUESTION_TYPES slot.
 *
 * @param {Object|undefined} questionTypes The question types of the plugins, keyed by question theme name
 * @returns {void}
 */
const registerPluginQuestionTypes = (questionTypes) => {
  pluginManager.getPlugin.mockImplementation((slot) =>
    slot === PLUGIN_SLOTS.QUESTION_TYPES ? questionTypes : undefined
  )
}

describe('getQuestionComponent', () => {
  afterEach(() => {
    pluginManager.getPlugin.mockReset()
  })

  it('returns the core component of a core question theme', () => {
    registerPluginQuestionTypes({})

    expect(getQuestionComponent(coreComponents, 'shortfreetext', 'view')).toBe(
      CoreText
    )
  })

  it('returns the component a plugin registered for its question theme and mode', () => {
    registerPluginQuestionTypes({
      demo_text: { view: PluginView, edit: PluginEdit, preview: PluginPreview },
    })

    expect(getQuestionComponent(coreComponents, 'demo_text', 'view')).toBe(
      PluginView
    )
    expect(getQuestionComponent(coreComponents, 'demo_text', 'edit')).toBe(
      PluginEdit
    )
    expect(getQuestionComponent(coreComponents, 'demo_text', 'preview')).toBe(
      PluginPreview
    )
  })

  it('returns no component for a mode the plugin did not register', () => {
    registerPluginQuestionTypes({ demo_text: { view: PluginView } })

    expect(
      getQuestionComponent(coreComponents, 'demo_text', 'edit')
    ).toBeUndefined()
  })

  it("doesn't let a plugin replace a core question theme", () => {
    registerPluginQuestionTypes({ shortfreetext: { view: PluginView } })

    expect(getQuestionComponent(coreComponents, 'shortfreetext', 'view')).toBe(
      CoreText
    )
  })

  it('returns no component for an unknown question theme, also without plugin question types', () => {
    registerPluginQuestionTypes(undefined)

    expect(
      getQuestionComponent(coreComponents, 'unknown_theme', 'view')
    ).toBeUndefined()
  })
})
