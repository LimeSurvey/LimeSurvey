// Import shared mocks
import 'tests/mocks'

import { renderWithProviders, setAppState } from 'tests/testUtils'
import { STATES } from 'helpers'
import { QuestionTypeSelector } from './'
import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { getQuestionTypeInfo } from 'components/QuestionTypes/getQuestionTypeInfo'

describe('QuestionTypeSelector', () => {
  let selectedType

  beforeEach(async () => {
    await renderWithProviders(
      <QuestionTypeSelector
        callBack={(value) => {
          selectedType = value.type
        }}
      />
    )
  })

  test('Should use the labels exactly one time', async () => {
    for (const key of Object.keys(getQuestionTypeInfo())) {
      if (!getQuestionTypeInfo()[key].isQuestionType) {
        continue
      }

      const questionTypeInputs = screen.getAllByTestId(
        `question-type-${getQuestionTypeInfo()[key].theme}`
      )

      expect(questionTypeInputs.length).toBe(1)
    }
  })

  test('Should be mapping the labels to the correct values', async () => {
    for (const key of Object.keys(getQuestionTypeInfo())) {
      if (!getQuestionTypeInfo()[key].isQuestionType) {
        continue
      }

      const questionTypeInput = screen.getByTestId(
        `question-type-${getQuestionTypeInfo()[key].theme}`
      )
      await userEvent.click(questionTypeInput)
      expect(selectedType).toBe(getQuestionTypeInfo()[key].type)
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

  test('Should focus the search field when opened', () => {
    expect(screen.getByTestId('question-type-search')).toHaveFocus()
  })

  test('Should move the focus with the up/down arrow keys', async () => {
    const items = screen.getAllByRole('button')

    await userEvent.keyboard('[ArrowDown]')
    expect(items[0]).toHaveFocus()

    await userEvent.keyboard('[ArrowDown]')
    expect(items[1]).toHaveFocus()

    await userEvent.keyboard('[ArrowUp]')
    expect(items[0]).toHaveFocus()

    await userEvent.keyboard('[ArrowUp]')
    expect(screen.getByTestId('question-type-search')).toHaveFocus()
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
    Array.from(document.querySelectorAll('.question-type-item'))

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

  test('Should focus each question type once, in all categories', async () => {
    const items = getItems()
    expect(items.length).toBeGreaterThan(15)

    for (let index = 0; index < items.length; index++) {
      await userEvent.keyboard('[ArrowDown]')
      expect(items[index]).toHaveFocus()
    }

    // Stays on the last one
    await userEvent.keyboard('[ArrowDown]')
    expect(items[items.length - 1]).toHaveFocus()
  })

  test('Should add the focused question type on Enter', async () => {
    // Go to the first entry of the second category
    const firstCategoryCount = document.querySelectorAll(
      '.question-type-category:first-child .question-type-item'
    ).length
    for (let index = 0; index <= firstCategoryCount; index++) {
      await userEvent.keyboard('[ArrowDown]')
    }
    const focused = document.activeElement

    await userEvent.keyboard('[Enter]')

    expect(`question-type-${selected?.questionThemeName}`).toBe(
      focused.getAttribute('data-testid')
    )
  })

  test('Should not offer the hidden question types', async () => {
    expect(screen.queryByTestId('question-type-ranking')).toBeNull()
    expect(screen.queryByTestId('question-type-rating')).toBeNull()
  })

  test('Should hide the categories without a match', async () => {
    await userEvent.type(screen.getByTestId('question-type-search'), 'array')

    expect(
      screen.getAllByRole('heading', { level: 3 }).map((h) => h.textContent)
    ).toEqual(['Array'])
  })
})

describe('QuestionTypeSelector actions', () => {
  test('are shown next to the search field', async () => {
    await renderWithProviders(
      <QuestionTypeSelector
        callBack={jest.fn()}
        actions={<button type="button">Extra action</button>}
      />
    )

    expect(
      screen
        .getByText('Extra action')
        .closest('.question-type-selector__toolbar')
    ).toContainElement(screen.getByTestId('question-type-search'))
  })
})

describe('QuestionTypeSelector question types', () => {
  beforeEach(async () => {
    await setAppState(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION, true)
  })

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
  })

  test('stay listed when the selector shows the question type setting', async () => {
    await renderWithProviders(
      <QuestionTypeSelector callBack={jest.fn()} attributeTypeSelector={true} />
    )
    await setAppState(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION, false)

    expect(getQuestionTypes().length).toBeGreaterThan(0)
  })
})
