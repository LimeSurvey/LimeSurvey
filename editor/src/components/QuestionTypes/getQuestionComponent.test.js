import pluginManager from 'plugins/PluginManager'
import { PLUGIN_SLOTS } from 'plugins/slots'

import {
  getPluginCellComponent,
  getQuestionComponent,
  isPluginQuestionTheme,
} from './getQuestionComponent'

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

  it("doesn't let a plugin add a component to a core question theme core has none for", () => {
    registerPluginQuestionTypes({ hugefreetext: { view: PluginView } })

    expect(
      getQuestionComponent(coreComponents, 'hugefreetext', 'view')
    ).toBeUndefined()
  })

  it('returns no component for an unknown question theme, also without plugin question types', () => {
    registerPluginQuestionTypes(undefined)

    expect(
      getQuestionComponent(coreComponents, 'unknown_theme', 'view')
    ).toBeUndefined()
  })
})

describe('isPluginQuestionTheme', () => {
  afterEach(() => {
    pluginManager.getPlugin.mockReset()
  })

  it('is true for a plugin question theme with a view component', () => {
    registerPluginQuestionTypes({
      demo_text: { view: PluginView, edit: PluginEdit },
      demo_view_only: { view: PluginView },
    })

    expect(isPluginQuestionTheme('demo_text')).toBe(true)
    expect(isPluginQuestionTheme('demo_view_only')).toBe(true)
  })

  it('is false for a plugin question theme without a view component', () => {
    registerPluginQuestionTypes({
      demo_preview_only: { preview: PluginPreview, category: 'text' },
      // The editor shows a question with its view component, without one it stays empty
      demo_edit_only: { edit: PluginEdit },
    })

    expect(isPluginQuestionTheme('demo_preview_only')).toBe(false)
    expect(isPluginQuestionTheme('demo_edit_only')).toBe(false)
    expect(isPluginQuestionTheme('unknown_theme')).toBe(false)
  })

  it("doesn't let a plugin make a core question theme supported", () => {
    registerPluginQuestionTypes({
      ranking: { view: PluginView, edit: PluginEdit },
      hugefreetext: { view: PluginView, edit: PluginEdit },
    })

    expect(isPluginQuestionTheme('ranking')).toBe(false)
    expect(isPluginQuestionTheme('hugefreetext')).toBe(false)
  })
})

describe('getPluginCellComponent', () => {
  const PluginCell = () => null

  afterEach(() => {
    pluginManager.getPlugin.mockReset()
  })

  it('returns the cell component of a plugin question theme', () => {
    registerPluginQuestionTypes({ demo_text: { cell: PluginCell } })

    expect(getPluginCellComponent('demo_text')).toBe(PluginCell)
  })

  it('returns no cell component when the plugin has none, or for a core question theme', () => {
    registerPluginQuestionTypes({
      demo_text: { view: PluginView },
      longfreetext: { cell: PluginCell },
    })

    expect(getPluginCellComponent('demo_text')).toBeUndefined()
    expect(getPluginCellComponent('longfreetext')).toBeUndefined()
    expect(getPluginCellComponent('unknown_theme')).toBeUndefined()
  })
})
