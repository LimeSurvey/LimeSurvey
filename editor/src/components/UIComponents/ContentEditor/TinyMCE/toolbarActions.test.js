import { toolbarActions } from './toolbarActions'

globalThis.t = (text) => text

// Builds the "⋮" menu like TinyMCE does and returns its items
const getMenuItems = (openScriptEditorRef) => {
  let menuButton
  const editor = {
    ui: {
      registry: {
        addMenuButton: (name, config) => (menuButton = config),
      },
    },
  }

  toolbarActions(
    editor,
    { current: jest.fn() },
    { current: {} },
    { current: {} },
    1,
    'en',
    false,
    openScriptEditorRef
  )

  let items = []
  menuButton.fetch((menuItems) => (items = menuItems))
  return items
}

describe('toolbarActions', () => {
  test('offers "Edit as JavaScript" right after "Edit as HTML" when a script editor is given', () => {
    const openScriptEditor = jest.fn()
    const items = getMenuItems({ current: openScriptEditor })
    const texts = items.map((item) => item.text)

    const scriptIndex = texts.indexOf('Edit as JavaScript')
    expect(scriptIndex).toBe(texts.indexOf('Edit as HTML') + 1)

    items[scriptIndex].onAction()
    expect(openScriptEditor).toHaveBeenCalled()
  })

  test('has no "Edit as JavaScript" without a script editor', () => {
    expect(
      getMenuItems({ current: undefined }).map((i) => i.text)
    ).not.toContain('Edit as JavaScript')
    expect(getMenuItems().map((i) => i.text)).not.toContain(
      'Edit as JavaScript'
    )
  })
})
