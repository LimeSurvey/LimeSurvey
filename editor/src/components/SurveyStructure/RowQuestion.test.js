import 'tests/mocks'

import { screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import {
  renderWithProviders,
  setAppState,
  setSurveyUpdatePermission,
} from 'tests/testUtils'
import { STATES } from 'helpers'

import { RowQuestion } from './RowQuestion'

const question = {
  qid: 1,
  title: 'Q1',
  l10ns: { en: { question: 'Title' } },
  answers: [{ aid: 1, code: 'AO01', sortOrder: 0 }],
}

const setup = async (props = {}) => {
  const handlers = {
    onSelect: jest.fn(),
    duplicateQuestion: jest.fn(),
    deleteQuestion: jest.fn(),
    toggleQuestionCodes: jest.fn(),
  }
  await renderWithProviders(
    <RowQuestion
      question={question}
      language="en"
      questionIndex={0}
      areCodesVisible
      {...handlers}
      {...props}
    />
  )
  const toggle = await screen.findByRole('button', { name: 'Question menu' })
  await userEvent.click(toggle)
  return { toggle, ...handlers }
}

describe('RowQuestion menu', () => {
  test('renders heading, items in order, and separator', async () => {
    await setup()
    expect(screen.getByText('Question actions')).toBeInTheDocument()
    const items = Array.from(document.querySelectorAll('.dropdown-item'))
    const labels = items
      .map((i) => i.textContent)
      .filter((t) =>
        [
          'Duplicate question',
          'Delete question',
          'Check logic',
          'Hide question codes',
        ].includes(t)
      )
    expect(labels).toEqual([
      'Duplicate question',
      'Delete question',
      'Check logic',
      'Hide question codes',
    ])
    expect(document.querySelectorAll('.dropdown-divider')).toHaveLength(1)
    expect(screen.getByTestId('delete-button')).toHaveClass('text-danger')
  })

  test('trailing icon is crossed out when codes are shown', async () => {
    await setup()
    expect(
      screen.getByTestId('toggle-question-codes-button-trailing-icon')
    ).toHaveClass('ri-eye-off-line')
  })

  test('trailing icon is an open eye when codes are hidden', async () => {
    await setup({ areCodesVisible: false })
    expect(screen.getByText('Show question codes')).toBeInTheDocument()
    expect(
      screen.getByTestId('toggle-question-codes-button-trailing-icon')
    ).toHaveClass('ri-eye-line')
  })

  test('toggle calls the handler and menu clicks do not activate the row', async () => {
    const { toggleQuestionCodes, onSelect } = await setup()
    await userEvent.click(screen.getByTestId('toggle-question-codes-button'))
    expect(toggleQuestionCodes).toHaveBeenCalledTimes(1)
    expect(onSelect).not.toHaveBeenCalled()
  })

  test('Escape closes the menu and focuses the toggle', async () => {
    const { toggle } = await setup()
    await userEvent.keyboard('{Escape}')
    await waitFor(() =>
      expect(toggle).toHaveAttribute('aria-expanded', 'false')
    )
    expect(toggle).toHaveFocus()
  })

  test('opening a second menu closes the first', async () => {
    await renderWithProviders(
      <>
        <RowQuestion question={question} language="en" />
        <RowQuestion question={{ ...question, qid: 2 }} language="en" />
      </>
    )
    const [a, b] = await screen.findAllByRole('button', {
      name: 'Question menu',
    })
    await userEvent.click(a)
    expect(a).toHaveAttribute('aria-expanded', 'true')
    await userEvent.click(b)
    expect(b).toHaveAttribute('aria-expanded', 'true')
    await waitFor(() => expect(a).toHaveAttribute('aria-expanded', 'false'))
    expect(document.querySelectorAll('.dropdown-menu.show')).toHaveLength(1)
  })
})

describe('RowQuestion subquestion relevance item', () => {
  const multipleChoice = { ...question, type: 'M', answers: [] }

  test('is not shown for questions without subquestions', async () => {
    await setup({ question: { ...question, type: 'L' } })
    expect(
      screen.queryByTestId('toggle-subquestion-relevance-button')
    ).not.toBeInTheDocument()
  })

  test('follows the question codes item for questions with subquestions', async () => {
    await setup({ question: multipleChoice })
    const labels = Array.from(document.querySelectorAll('.dropdown-item'))
      .map((i) => i.textContent)
      .filter((t) => t.includes('question codes') || t.includes('relevance'))
    expect(labels).toEqual([
      'Hide question codes',
      'Show subquestion relevance',
    ])
    expect(
      screen.getByTestId('toggle-subquestion-relevance-button-trailing-icon')
    ).toHaveClass('ri-eye-line')
  })

  test('offers to hide the relevance when it is shown', async () => {
    await setup({ question: multipleChoice, isRelevanceVisible: true })
    expect(screen.getByText('Hide subquestion relevance')).toBeInTheDocument()
    expect(
      screen.getByTestId('toggle-subquestion-relevance-button-trailing-icon')
    ).toHaveClass('ri-eye-off-line')
  })

  test('calls the handler without activating the row', async () => {
    const toggleSubquestionRelevance = jest.fn()
    const { onSelect } = await setup({
      question: multipleChoice,
      toggleSubquestionRelevance,
    })
    await userEvent.click(
      screen.getByTestId('toggle-subquestion-relevance-button')
    )
    expect(toggleSubquestionRelevance).toHaveBeenCalledTimes(1)
    expect(onSelect).not.toHaveBeenCalled()
  })
})

describe('RowQuestion menu without survey update permission', () => {
  afterEach(async () => {
    await setSurveyUpdatePermission(true)
    await setAppState(STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION, true)
  })

  const renderMenu = async ({ canDelete }) => {
    await renderWithProviders(
      <RowQuestion
        question={question}
        language="en"
        duplicateQuestion={jest.fn()}
        deleteQuestion={jest.fn()}
        toggleQuestionCodes={jest.fn()}
      />
    )
    const toggle = await screen.findByRole('button', { name: 'Question menu' })
    await setSurveyUpdatePermission(false)
    await setAppState(STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION, canDelete)
    await setAppState(STATES.HAS_SURVEY_EXPORT_PERMISSION, false)
    await userEvent.click(toggle)
  }

  test('hides the question actions and keeps the read-only items', async () => {
    await renderMenu({ canDelete: false })

    expect(screen.queryByText('Question actions')).toBeNull()
    expect(screen.queryByText('Duplicate question')).toBeNull()
    expect(screen.queryByText('Delete question')).toBeNull()
    expect(screen.getByText('Check logic')).toBeInTheDocument()
  })

  // Deleting a question only needs the content delete permission
  test('keeps deleting with content delete permission', async () => {
    await renderMenu({ canDelete: true })

    expect(screen.getByText('Question actions')).toBeInTheDocument()
    expect(screen.getByText('Delete question')).toBeInTheDocument()
    expect(screen.queryByText('Duplicate question')).toBeNull()
  })
})

describe('RowQuestion menu without content delete permission', () => {
  afterEach(async () => {
    await setAppState(STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION, true)
  })

  test('hides deleting and keeps duplicating', async () => {
    await renderWithProviders(
      <RowQuestion
        question={question}
        language="en"
        duplicateQuestion={jest.fn()}
        deleteQuestion={jest.fn()}
        toggleQuestionCodes={jest.fn()}
      />
    )
    const toggle = await screen.findByRole('button', { name: 'Question menu' })
    await setAppState(STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION, false)
    await userEvent.click(toggle)

    expect(screen.queryByText('Delete question')).toBeNull()
    expect(screen.getByText('Duplicate question')).toBeInTheDocument()
  })
})

describe('RowQuestion menu without content create permission', () => {
  afterEach(async () => {
    await setAppState(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION, true)
  })

  // A copy is a new question
  test('hides duplicating and keeps deleting', async () => {
    await renderWithProviders(
      <RowQuestion
        question={question}
        language="en"
        duplicateQuestion={jest.fn()}
        deleteQuestion={jest.fn()}
        toggleQuestionCodes={jest.fn()}
      />
    )
    const toggle = await screen.findByRole('button', { name: 'Question menu' })
    await setAppState(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION, false)
    await userEvent.click(toggle)

    expect(screen.queryByText('Duplicate question')).toBeNull()
    expect(screen.getByText('Delete question')).toBeInTheDocument()
  })
})

describe('RowQuestion handlers', () => {
  test('pass the question and its index, so the list can share them between rows', async () => {
    const { toggle, onSelect, duplicateQuestion, deleteQuestion } = await setup(
      { questionIndex: 3 }
    )

    await userEvent.click(screen.getByTestId('duplicate-button'))
    expect(duplicateQuestion).toHaveBeenCalledWith(question, 3)

    await userEvent.click(toggle)
    await userEvent.click(screen.getByTestId('delete-button'))
    expect(deleteQuestion).toHaveBeenCalledWith(3)

    await userEvent.click(screen.getByTestId('sidebar-row-question'))
    expect(onSelect).toHaveBeenCalledWith(question, 3)
  })
})

describe('RowQuestion export', () => {
  const renderMenu = async (props = {}, canExport = true, states = {}) => {
    const exportQuestion = jest.fn()
    await renderWithProviders(
      <RowQuestion
        question={question}
        language="en"
        duplicateQuestion={jest.fn()}
        deleteQuestion={jest.fn()}
        exportQuestion={exportQuestion}
        toggleQuestionCodes={jest.fn()}
        {...props}
      />
    )
    const toggle = await screen.findByRole('button', { name: 'Question menu' })
    await setAppState(STATES.HAS_SURVEY_EXPORT_PERMISSION, canExport)
    for (const [state, value] of Object.entries(states)) {
      await setAppState(state, value)
    }
    await userEvent.click(toggle)
    return { exportQuestion }
  }

  test('is hidden without the export permission', async () => {
    await renderMenu({}, false)

    expect(screen.queryByText('Export question')).toBeNull()
  })

  test('downloads the question, also in an active survey', async () => {
    const { exportQuestion } = await renderMenu({ isSurveyActive: true })

    await userEvent.click(screen.getByTestId('export-button'))

    expect(exportQuestion).toHaveBeenCalledWith(question)
  })

  test('keeps the question actions with only the export permission', async () => {
    await renderMenu({}, true, {
      [STATES.HAS_SURVEY_UPDATE_PERMISSION]: false,
      [STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION]: false,
    })

    expect(screen.getByText('Question actions')).toBeInTheDocument()
    expect(screen.getByText('Export question')).toBeInTheDocument()
    expect(screen.queryByText('Duplicate question')).toBeNull()
    expect(screen.queryByText('Delete question')).toBeNull()
  })

  test('waits until the changes are saved', async () => {
    const { exportQuestion } = await renderMenu({ isWaitingForSave: true })

    expect(screen.getByTestId('export-button')).toHaveClass('disabled')
    await userEvent.click(screen.getByTestId('export-button'))
    expect(exportQuestion).not.toHaveBeenCalled()
  })

  test('is disabled for a question that was not saved yet', async () => {
    await renderMenu({ question: { ...question, qid: 'temp__1' } })

    expect(screen.getByTestId('export-button')).toHaveClass('disabled')
  })
})
