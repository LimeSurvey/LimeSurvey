import { getPlaceholderItems, toolbarActions } from './toolbarActions'
import { PLACEHOLDER_AREAS } from 'providers/PlaceholderArea'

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

  test('builds the placeholder fields from the ref it is given', () => {
    let menuButton
    const editor = {
      ui: {
        registry: { addMenuButton: (name, config) => (menuButton = config) },
      },
    }
    toolbarActions(
      editor,
      { current: jest.fn() },
      {
        current: { type: PLACEHOLDER_AREAS.SURVEY },
      }
    )
    let items = []
    menuButton.fetch((menuItems) => (items = menuItems))

    const placeholderFields = items.find(
      (item) => item.text === 'Placeholder fields'
    )
    expect(
      placeholderFields.getSubmenuItems().map((item) => item.text)
    ).toContain('Name of the survey administrator')
  })
})

const codeToQuestion = {
  Q1: {
    question: {
      title: 'Q1',
      questionNumber: 1,
      l10ns: { en: { question: 'First' } },
    },
  },
  Q2: {
    question: {
      title: 'Q2',
      questionNumber: 2,
      l10ns: { en: { question: 'Second' } },
    },
  },
}

const attributeDescriptions = { attribute_1: { description: 'Department' } }

const getPlaceholders = (context) => {
  const editor = { insertContent: jest.fn() }
  const items = getPlaceholderItems(editor, {
    codeToQuestion,
    attributeDescriptions,
    language: 'en',
    ...context,
  })
  const insert = (text) => {
    items.find((item) => item.text === text).onAction()
    return editor.insertContent.mock.calls.at(-1)[0]
  }
  return { texts: items.map((item) => item.text), insert }
}

describe('getPlaceholderItems', () => {
  test('offers the survey administrator on the welcome and end screen', () => {
    const { texts, insert } = getPlaceholders({
      type: PLACEHOLDER_AREAS.SURVEY,
    })

    expect(insert('Name of the survey administrator')).toBe('{ADMINNAME} ')
    expect(insert('Email address of the survey administrator')).toBe(
      '{ADMINEMAIL} '
    )
    expect(insert('Participant attribute: Department')).toBe(
      '{TOKEN:ATTRIBUTE_1}'
    )
    expect(texts).not.toContain('Question ID')
    expect(texts).not.toContain('Question group ID')
    expect(texts).not.toContain('Fields based on previous answers')
  })

  test('offers question fields and the answers of earlier questions in a question', () => {
    const { texts, insert } = getPlaceholders({
      type: PLACEHOLDER_AREAS.QUESTION,
      questionNumber: 2,
    })

    expect(insert('Question ID')).toBe('{QID} ')
    expect(insert('Question group ID')).toBe('{GID} ')
    expect(insert('Q1: First')).toBe('{Q1.shown}')
    expect(texts).toContain('Participant attribute: Department')
    expect(texts).toContain('Fields based on previous answers')
    expect(texts).not.toContain('Q2: Second')
    expect(texts).not.toContain('Name of the survey administrator')
  })

  test('has no heading for previous answers when there are none', () => {
    const { texts } = getPlaceholders({
      type: PLACEHOLDER_AREAS.QUESTION,
      questionNumber: 1,
    })

    expect(texts).not.toContain('Fields based on previous answers')
  })

  test('treats a field outside any area as part of a question', () => {
    const { texts } = getPlaceholders({})

    expect(texts).toContain('Question ID')
    expect(texts).not.toContain('Name of the survey administrator')
  })
})
