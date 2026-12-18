// Import shared mocks
import 'tests/mocks'

import { renderWithProviders, setAppState } from 'tests/testUtils'
import { STATES } from 'helpers'
import { QuestionTypeSelector } from './'
import { getQuestionItemsList, hasOtherQuestionTheme } from './constants'
import { act, screen } from '@testing-library/react'
import { useState } from 'react'
import userEvent from '@testing-library/user-event'
import questionTypesData from 'helpers/data/question-types.json'

// Lets a test simulate that the question types of the installation are still loading, or failed to load,
// or that a new list of question types arrived
let mockIsLoaded = true
let mockIsError = false
let mockQuestionTypes = null
const mockRefetch = jest.fn()
jest.mock('hooks/useQuestionTypes', () => {
  const actual = jest.requireActual('hooks/useQuestionTypes')
  return {
    useQuestionTypes: () => {
      const result = actual.useQuestionTypes()
      return {
        ...result,
        questionTypes: mockQuestionTypes ?? result.questionTypes,
        isLoaded: mockIsLoaded,
        isError: mockIsError,
        refetch: mockRefetch,
      }
    },
  }
})

// The editor entries of plugin question types, set by the tests that need them
let mockPluginQuestionTypes = {}
jest.mock('plugins/PluginManager', () => ({
  __esModule: true,
  default: {
    getPlugin: (slot) =>
      slot === 'questiontypes:components' ? mockPluginQuestionTypes : undefined,
  },
}))

// Tests run in demo mode, where useQuestionTypes returns this fixture
const offeredItems = getQuestionItemsList(
  questionTypesData.categories,
  questionTypesData.questionTypes
).flatMap((category) => category.items)

describe('getQuestionItemsList', () => {
  const categories = [
    { name: 'first', title: 'First', icon: 'TableIcon' },
    { name: 'second', title: 'Second', icon: 'UnknownIcon' },
  ]
  const makeType = (name, props) => ({
    name,
    type: 'L',
    title: name,
    category: 'first',
    sortOrder: 0,
    devOnly: false,
    visible: true,
    ...props,
  })

  test('Should group the themes by category in their order', () => {
    const list = getQuestionItemsList(categories, {
      bootstrap_buttons: makeType('bootstrap_buttons', { sortOrder: 1 }),
      listradio: makeType('listradio', { title: 'List' }),
      yesno: makeType('yesno', { type: 'Y', category: 'second' }),
    })

    expect(list.map((category) => category.title)).toEqual(['First', 'Second'])
    expect(list[0].icon).not.toBeNull()
    expect(list[1].icon).toBeNull()
    expect(list[0].items).toEqual([
      { value: 'L', label: 'List', theme: 'listradio' },
      { value: 'L', label: 'bootstrap_buttons', theme: 'bootstrap_buttons' },
    ])
    expect(list[1].items.map((item) => item.theme)).toEqual(['yesno'])
  })

  test('Should leave out hidden, unlisted and not renderable themes', () => {
    const list = getQuestionItemsList(categories, {
      listradio: makeType('listradio', { visible: false }),
      hugefreetext: makeType('hugefreetext', { type: 'U', category: null }),
      my_custom_theme: makeType('my_custom_theme'),
      // A custom theme reusing a core theme name for another question type
      bootstrap_buttons: makeType('bootstrap_buttons', { type: 'M' }),
      yesno: makeType('yesno', { type: 'Y' }),
    })

    expect(list[0].items.map((item) => item.theme)).toEqual(['yesno'])
  })

  test('Should offer a plugin question type with a view component in the category the backend sends', () => {
    const PluginView = () => null
    mockPluginQuestionTypes = {
      demo_text: { view: PluginView },
      no_category: { view: PluginView },
      no_view: { cell: PluginView },
      // A core question theme the editor doesn't support: A plugin can't make it supported
      hugefreetext: { view: PluginView },
    }

    try {
      // The backend takes the category and sort order of a plugin type from its definition
      const list = getQuestionItemsList(categories, {
        demo_text: makeType('demo_text', {
          type: 'demo_text',
          category: 'second',
          sortOrder: 1000,
        }),
        no_category: makeType('no_category', {
          type: 'no_category',
          category: null,
          sortOrder: null,
        }),
        no_view: makeType('no_view', { type: 'no_view' }),
        hugefreetext: makeType('hugefreetext', { type: 'U' }),
        yesno: makeType('yesno', { type: 'Y', category: 'second' }),
      })

      expect(list[0].items).toEqual([])
      expect(list[1].items).toEqual([
        { value: 'Y', label: 'yesno', theme: 'yesno' },
        { value: 'demo_text', label: 'demo_text', theme: 'demo_text' },
      ])
    } finally {
      mockPluginQuestionTypes = {}
    }
  })

  test('Should offer the dev-only themes only in dev mode', () => {
    const devMode = process.env.REACT_APP_DEV_MODE
    const questionTypes = {
      ranking: makeType('ranking', { type: 'R', devOnly: true }),
    }

    try {
      delete process.env.REACT_APP_DEV_MODE
      expect(getQuestionItemsList(categories, questionTypes)[0].items).toEqual(
        []
      )

      process.env.REACT_APP_DEV_MODE = 'true'
      expect(
        getQuestionItemsList(categories, questionTypes)[0].items.map(
          (item) => item.theme
        )
      ).toEqual(['ranking'])
    } finally {
      if (devMode === undefined) {
        delete process.env.REACT_APP_DEV_MODE
      } else {
        process.env.REACT_APP_DEV_MODE = devMode
      }
    }
  })
})

describe('hasOtherQuestionTheme', () => {
  const categories = [{ name: 'first', title: 'First', icon: 'TableIcon' }]
  const makeType = (name, props) => ({
    name,
    type: 'L',
    title: name,
    category: 'first',
    sortOrder: 0,
    devOnly: false,
    visible: true,
    ...props,
  })

  test('Should be false when the current theme is the only one of its type', () => {
    expect(
      hasOtherQuestionTheme('L', 'listradio', categories, {
        listradio: makeType('listradio'),
        yesno: makeType('yesno', { type: 'Y' }),
      })
    ).toBe(false)
  })

  test('Should be true when another theme of the type is offered', () => {
    expect(
      hasOtherQuestionTheme('L', 'listradio', categories, {
        listradio: makeType('listradio'),
        bootstrap_buttons: makeType('bootstrap_buttons'),
      })
    ).toBe(true)
  })

  test('Should be true when the current theme is hidden and one other theme is offered', () => {
    expect(
      hasOtherQuestionTheme('L', 'bootstrap_buttons', categories, {
        'listradio': makeType('listradio'),
        'bootstrap_buttons': makeType('bootstrap_buttons', { visible: false }),
        'image_select-listradio': makeType('image_select-listradio', {
          visible: false,
        }),
      })
    ).toBe(true)
  })

  test('Should be false when the other themes of the type are hidden', () => {
    expect(
      hasOtherQuestionTheme('L', 'listradio', categories, {
        listradio: makeType('listradio'),
        bootstrap_buttons: makeType('bootstrap_buttons', { visible: false }),
      })
    ).toBe(false)
  })
})

describe('QuestionTypeSelector', () => {
  let selectedType

  beforeEach(async () => {
    selectedType = undefined
    await renderWithProviders(
      <QuestionTypeSelector
        callBack={(value) => {
          selectedType = value.type
        }}
      />
    )
  })

  test('Should use the labels exactly one time', async () => {
    expect(offeredItems.length).toBeGreaterThan(0)
    for (const item of offeredItems) {
      const questionTypeInputs = screen.getAllByTestId(
        `question-type-${item.theme}`
      )

      expect(questionTypeInputs.length).toBe(1)
    }
  })

  test('Should be mapping the labels to the correct values', async () => {
    for (const item of offeredItems) {
      const questionTypeInput = screen.getByTestId(
        `question-type-${item.theme}`
      )
      await userEvent.click(questionTypeInput)
      expect(selectedType).toBe(item.value)
    }
  })

  test('should be able to search for the text questions', async () => {
    const questionTypeSearchInput = screen.getByTestId('question-type-search')
    await userEvent.type(questionTypeSearchInput, 'text')

    const questionTypeInputs = screen.getAllByTestId(
      `question-type-selector-label`,
      {
        exact: false,
      }
    )
    expect(questionTypeInputs.length).toBe(5)
    questionTypeInputs.forEach((questionInput) => {
      expect(questionInput.innerHTML.toLocaleLowerCase().includes('text')).toBe(
        true
      )
    })
  })

  test('should be able to search with capital letters', async () => {
    const questionTypeSearchInput = screen.getByTestId('question-type-search')
    await userEvent.clear(questionTypeSearchInput)

    await userEvent.type(questionTypeSearchInput, 'TEXT')
    const questionTypeInputs = screen.getAllByTestId(
      `question-type-selector-label`,
      {
        exact: false,
      }
    )

    expect(questionTypeInputs.length).toBe(5)
    questionTypeInputs.forEach((questionInput) => {
      expect(questionInput.innerHTML.toLocaleLowerCase().includes('text')).toBe(
        true
      )
    })
  })

  test('Should focus the labels when using the up/down arrow keys', async () => {
    const questionTypeInputs = screen.getAllByTestId(
      `question-type-selector-label`,
      {
        exact: false,
      }
    )

    questionTypeInputs.forEach((input) => {
      expect(input.parentElement.classList.contains('focus-element')).toBe(
        false
      )
    })

    await userEvent.keyboard('[ArrowDown]')
    expect(
      questionTypeInputs[0].parentElement.classList.contains('focus-element')
    ).toBe(true)

    await userEvent.keyboard('[ArrowDown]')
    expect(
      questionTypeInputs[1].parentElement.classList.contains('focus-element')
    ).toBe(true)
    expect(
      questionTypeInputs[0].parentElement.classList.contains('focus-element')
    ).toBe(false)
  })
})

describe('QuestionTypeSelector keyboard navigation', () => {
  const devMode = process.env.REACT_APP_DEV_MODE
  let selected

  /**
   * Returns the question type entries in the order of the keyboard navigation (the DOM order).
   * @returns {HTMLElement[]}
   */
  const getItems = () =>
    Array.from(
      document.querySelectorAll('.question-type-selector .list-group-item')
    ).filter((item) =>
      item.getAttribute('data-testid')?.startsWith('question-type-')
    )

  beforeAll(() => {
    // Like a production build, where the dev-only question types are hidden
    delete process.env.REACT_APP_DEV_MODE
  })

  afterAll(() => {
    if (devMode !== undefined) {
      process.env.REACT_APP_DEV_MODE = devMode
    }
  })

  beforeEach(async () => {
    selected = undefined
    await renderWithProviders(
      <QuestionTypeSelector
        callBack={(value) => {
          selected = value
        }}
      />
    )
  })

  test('Should highlight exactly one question type in all rows', async () => {
    const items = getItems()
    expect(items.length).toBeGreaterThan(15)

    for (let index = 0; index < items.length; index++) {
      await userEvent.keyboard('[ArrowDown]')
      const highlighted = items.filter((item) =>
        item.classList.contains('focus-element')
      )
      expect(highlighted).toEqual([items[index]])
    }
  })

  test('Should add the highlighted question type on Enter', async () => {
    // Go to the first entry of the second row of categories
    const firstRowCount = document.querySelectorAll(
      '.question-type-selector .row:first-child .list-group-item'
    ).length
    for (let index = 0; index <= firstRowCount; index++) {
      await userEvent.keyboard('[ArrowDown]')
    }
    const highlighted = getItems().filter((item) =>
      item.classList.contains('focus-element')
    )
    expect(highlighted.length).toBe(1)

    await userEvent.keyboard('[Enter]')

    expect(`question-type-${selected?.questionThemeName}`).toBe(
      highlighted[0].getAttribute('data-testid')
    )
  })

  test('Should not offer the hidden question types', async () => {
    expect(screen.queryByTestId('question-type-ranking')).toBeNull()
    expect(screen.queryByTestId('question-type-rating')).toBeNull()
    expect(
      getItems().filter((item) => item.classList.contains('d-none'))
    ).toEqual([])
  })
})

describe('QuestionTypeSelector while the question types of the installation load', () => {
  let selected

  beforeEach(async () => {
    // The default question types are shown, but may contain themes an administrator hid
    mockIsLoaded = false
    selected = undefined
    await renderWithProviders(
      <QuestionTypeSelector
        callBack={(value) => {
          selected = value
        }}
      />
    )
  })

  afterEach(() => {
    mockIsLoaded = true
  })

  test('Should show the question types disabled', () => {
    const item = screen.getByTestId('question-type-listradio')

    expect(item).toHaveClass('disabled')
    expect(item).toHaveAttribute('aria-disabled', 'true')
  })

  test('Should not add a question type on click', async () => {
    await userEvent.click(screen.getByTestId('question-type-listradio'))

    expect(selected).toBeUndefined()
  })

  test('Should not add a question type on Enter', async () => {
    await userEvent.keyboard('[ArrowDown]')
    await userEvent.keyboard('[Enter]')

    expect(selected).toBeUndefined()
  })

  test('Should announce that the question types are loading', () => {
    const status = screen.getByText('Loading...')

    expect(status.closest('[aria-live="polite"]')).not.toBeNull()
    expect(screen.queryByRole('alert')).toBeNull()
  })
})

describe('QuestionTypeSelector when the question types of the installation could not be loaded', () => {
  let selected

  beforeEach(async () => {
    mockIsLoaded = false
    mockIsError = true
    mockRefetch.mockClear()
    selected = undefined
    await renderWithProviders(
      <QuestionTypeSelector
        callBack={(value) => {
          selected = value
        }}
      />
    )
  })

  afterEach(() => {
    mockIsLoaded = true
    mockIsError = false
  })

  test('Should show the error instead of the loading text', () => {
    expect(screen.getByRole('alert')).toHaveTextContent(
      'The question types could not be loaded.'
    )
    expect(screen.queryByText('Loading...')).toBeNull()
  })

  test('Should offer the default question types, so that questions can still be added', async () => {
    const item = screen.getByTestId('question-type-listradio')
    expect(item).not.toHaveClass('disabled')

    await userEvent.click(item)

    expect(selected).toBeDefined()
  })

  test('Should load the question types again on Try again', async () => {
    await userEvent.click(screen.getByRole('button', { name: 'Try again' }))

    expect(mockRefetch).toHaveBeenCalledTimes(1)
  })
})

describe('QuestionTypeSelector when the question types of the installation arrive', () => {
  afterEach(() => {
    mockIsLoaded = true
  })

  test('Should clear the keyboard selection', async () => {
    // Re-renders the selector, which then reads the mocked loading state again
    let rerenderSelector
    const Harness = () => {
      const [, setRenderCount] = useState(0)
      rerenderSelector = () => setRenderCount((count) => count + 1)
      return <QuestionTypeSelector callBack={() => {}} />
    }
    mockIsLoaded = false
    await renderWithProviders(<Harness />)
    await userEvent.keyboard('[ArrowDown][ArrowDown]')
    expect(document.querySelectorAll('.focus-element')).toHaveLength(1)

    mockIsLoaded = true
    await act(async () => rerenderSelector())

    expect(document.querySelectorAll('.focus-element')).toHaveLength(0)
    expect(screen.queryByText('Loading...')).toBeNull()
  })
})

describe('QuestionTypeSelector when a new list of question types arrives', () => {
  afterEach(() => {
    mockQuestionTypes = null
  })

  test('Should clear the keyboard selection, so that Enter does not add another question type', async () => {
    let selected
    let rerenderSelector
    const Harness = () => {
      const [, setRenderCount] = useState(0)
      rerenderSelector = () => setRenderCount((count) => count + 1)
      return (
        <QuestionTypeSelector
          callBack={(value) => {
            selected = value
          }}
        />
      )
    }
    await renderWithProviders(<Harness />)
    await userEvent.keyboard('[ArrowDown]')
    expect(document.querySelectorAll('.focus-element')).toHaveLength(1)

    // The first offered theme is hidden in the new list, e.g. after a language change: The position of the
    // selection would now point to the next theme
    const firstItem = offeredItems[0]
    mockQuestionTypes = {
      ...questionTypesData.questionTypes,
      [firstItem.theme]: {
        ...questionTypesData.questionTypes[firstItem.theme],
        visible: false,
      },
    }
    await act(async () => rerenderSelector())
    await userEvent.keyboard('[Enter]')

    expect(document.querySelectorAll('.focus-element')).toHaveLength(0)
    expect(selected).toBeUndefined()
  })
})

describe('QuestionTypeSelector add question group', () => {
  afterEach(async () => {
    await setAppState(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION, true)
  })

  test('is hidden without the content create permission', async () => {
    await renderWithProviders(<QuestionTypeSelector callBack={jest.fn()} />)
    await setAppState(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION, false)

    expect(screen.queryByText('Add question group')).toBeNull()
  })

  test('is shown with the content create permission', async () => {
    await renderWithProviders(<QuestionTypeSelector callBack={jest.fn()} />)
    await setAppState(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION, true)

    expect(screen.getByText('Add question group')).toBeInTheDocument()
  })
})

describe('QuestionTypeSelector question types', () => {
  afterEach(async () => {
    await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, true)
    await setAppState(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION, true)
  })

  const getQuestionTypes = () =>
    screen.queryAllByTestId('question-type-selector-label')

  test('are hidden in the inserter without the content create permission', async () => {
    await renderWithProviders(<QuestionTypeSelector callBack={jest.fn()} />)
    await setAppState(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION, false)

    expect(getQuestionTypes()).toHaveLength(0)
    expect(screen.queryByTestId('question-type-search')).toBeNull()
  })

  test('are listed in the inserter with the content create permission only', async () => {
    await renderWithProviders(<QuestionTypeSelector callBack={jest.fn()} />)
    await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, false)
    await setAppState(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION, true)

    expect(getQuestionTypes().length).toBeGreaterThan(0)
    expect(screen.getByText('Add question group')).toBeInTheDocument()
  })

  test('stay listed when the selector shows the question type setting', async () => {
    await renderWithProviders(
      <QuestionTypeSelector callBack={jest.fn()} attributeTypeSelector={true} />
    )
    await setAppState(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION, false)

    expect(getQuestionTypes().length).toBeGreaterThan(0)
  })
})
