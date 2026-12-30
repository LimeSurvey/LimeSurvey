import 'tests/mocks'

import { screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { renderWithProviders } from 'tests/testUtils'
import { STATES } from 'helpers'
import { queryClient } from 'queryClient'

import { QuestionSettings } from './QuestionSettings'

const question = {
  qid: 10,
  gid: 1,
  type: 'L',
  questionThemeName: 'listradio',
  title: 'Q1',
  attributes: {},
  l10ns: { en: { question: 'Question' } },
  answers: [
    { aid: 1, code: 'A1' },
    { aid: 2, code: 'A2' },
  ],
}

const mockSurvey = {
  sid: 1,
  answerOptionLayouts: { 'L': '1-0', '!': '1-0', 'F': '1-1' },
  subquestionScales: {
    'L': 0,
    '!': 0,
    'S': 0,
    'M': 1,
    'F': 1,
    ':': 2,
    ';': 2,
  },
  questionGroups: [{ gid: 1, questions: [question] }],
}
const mockUpdate = jest.fn()
const mockAddToBuffer = jest.fn()
const mockRemoveAnswersFromBuffer = jest.fn()
let mockOperations = []

jest.mock('hooks/useSurvey', () => ({
  useSurvey: () => ({ survey: mockSurvey, update: mockUpdate, language: 'en' }),
}))
jest.mock('hooks/useFocused', () => ({
  useFocused: () => ({
    focused: mockSurvey.questionGroups[0].questions[0],
    groupIndex: 0,
    questionIndex: 0,
    setFocused: jest.fn(),
    unFocus: jest.fn(),
  }),
}))
jest.mock('hooks/useBuffer', () => ({
  useBuffer: () => ({
    addToBuffer: mockAddToBuffer,
    removeAnswersFromBuffer: mockRemoveAnswersFromBuffer,
    operationsBuffer: {
      getOperation: (id, op, entity) =>
        mockOperations.find(
          (operation) =>
            operation.id === id &&
            operation.op === op &&
            operation.entity === entity
        ),
    },
  }),
}))

const changeTypeTo = async (theme) => {
  await userEvent.click(
    within(screen.getByTestId('question-type')).getByRole('button')
  )
  await userEvent.click(await screen.findByTestId(`question-type-${theme}`))
}

const updatedQuestion = () =>
  mockUpdate.mock.calls.at(-1)[0].questionGroups[0].questions[0]

describe('QuestionSettings type change', () => {
  beforeEach(async () => {
    jest.clearAllMocks()
    mockOperations = []
    mockSurvey.questionGroups[0].questions[0] = { ...question }
    queryClient.setQueryData(
      ['appState', STATES.HAS_SURVEY_UPDATE_PERMISSION],
      true
    )
    queryClient.setQueryData(['appState', STATES.IS_SURVEY_ACTIVE], false)
    queryClient.setQueryData(
      ['appState', STATES.SURVEY_REFRESH_REQUIRED],
      false
    )
    await renderWithProviders(<QuestionSettings surveyId={1} />)
  })

  test('keeps the answer options without asking for a compatible type', async () => {
    await changeTypeTo('bootstrap_dropdown')

    expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
    expect(updatedQuestion().type).toBe('!')
    expect(updatedQuestion().answers).toHaveLength(2)
    expect(mockRemoveAnswersFromBuffer).not.toHaveBeenCalled()
  })

  test('changes the type without asking when there are no answer options', async () => {
    mockSurvey.questionGroups[0].questions[0].answers = []

    await changeTypeTo('shortfreetext')

    expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
    expect(updatedQuestion().type).toBe('S')
    expect(mockRemoveAnswersFromBuffer).not.toHaveBeenCalled()
    expect(
      queryClient.getQueryData(['appState', STATES.SURVEY_REFRESH_REQUIRED])
    ).not.toBe(true)
  })

  test('cancel leaves the question unchanged', async () => {
    await changeTypeTo('shortfreetext')

    const dialog = await screen.findByRole('dialog', {
      name: 'Change question type',
    })
    await userEvent.click(
      within(dialog).getByRole('button', { name: 'Cancel' })
    )

    expect(mockUpdate).not.toHaveBeenCalled()
    expect(mockAddToBuffer).not.toHaveBeenCalled()
  })

  test('confirm clears the answer options and queues the type change', async () => {
    await changeTypeTo('shortfreetext')

    const dialog = await screen.findByRole('dialog', {
      name: 'Change question type',
    })
    await userEvent.click(
      within(dialog).getByRole('button', { name: 'Confirm' })
    )

    expect(updatedQuestion().type).toBe('S')
    expect(updatedQuestion().answers).toEqual([])
    expect(mockRemoveAnswersFromBuffer).toHaveBeenCalledWith(10)
    expect(mockAddToBuffer).toHaveBeenCalledWith(
      expect.objectContaining({
        id: 10,
        props: expect.objectContaining({ type: 'S' }),
      })
    )
  })

  describe('from Array (numbers)', () => {
    const arrayNumbers = {
      type: ':',
      questionThemeName: 'arrays/multiflexi',
      answers: [],
      subquestions: [
        { qid: 11, title: 'SQ001', scaleId: 0 },
        { qid: 12, title: 'SQ002', scaleId: 0 },
        { qid: 13, title: 'SQ003', scaleId: 1 },
      ],
    }

    beforeEach(async () => {
      mockSurvey.questionGroups[0].questions[0] = {
        ...question,
        ...arrayNumbers,
      }
      await renderWithProviders(<QuestionSettings surveyId={1} />)
    })

    const changeLastTypeTo = async (theme) => {
      await userEvent.click(
        within(screen.getAllByTestId('question-type').at(-1)).getByRole(
          'button'
        )
      )
      await userEvent.click(await screen.findByTestId(`question-type-${theme}`))
    }

    test('confirm drops the columns for a type with one scale', async () => {
      await changeLastTypeTo('multiplechoice')

      const dialog = await screen.findByRole('dialog', {
        name: 'Change question type',
      })
      expect(
        within(dialog).getByText(
          'Changing the question type will delete its columns and any conditions on them.'
        )
      ).toBeInTheDocument()
      await userEvent.click(
        within(dialog).getByRole('button', { name: 'Confirm' })
      )

      expect(updatedQuestion().type).toBe('M')
      expect(updatedQuestion().subquestions.map((s) => s.qid)).toEqual([11, 12])
      expect(mockRemoveAnswersFromBuffer).not.toHaveBeenCalled()
      expect(
        queryClient.getQueryData(['appState', STATES.SURVEY_REFRESH_REQUIRED])
      ).toBe(true)
    })

    test('keeps the columns without asking for a type with two scales', async () => {
      await changeLastTypeTo('arrays/texts')

      expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
      expect(updatedQuestion().type).toBe(';')
      expect(updatedQuestion().subquestions).toHaveLength(3)
    })
  })

  describe('to a type without subquestions', () => {
    const subquestions = [
      { qid: 11, title: 'SQ001', scaleId: 0 },
      { qid: 12, title: 'SQ002', scaleId: 0 },
    ]

    const renderQuestion = async (questionData) => {
      mockSurvey.questionGroups[0].questions[0] = {
        ...question,
        subquestions,
        ...questionData,
      }
      await renderWithProviders(<QuestionSettings surveyId={1} />)
    }

    const confirmLastTypeChangeTo = async (theme, description) => {
      await userEvent.click(
        within(screen.getAllByTestId('question-type').at(-1)).getByRole(
          'button'
        )
      )
      await userEvent.click(await screen.findByTestId(`question-type-${theme}`))
      const dialog = await screen.findByRole('dialog', {
        name: 'Change question type',
      })
      expect(within(dialog).getByText(description)).toBeInTheDocument()
      await userEvent.click(
        within(dialog).getByRole('button', { name: 'Confirm' })
      )
    }

    test('confirm drops the subquestions of a Multiple choice', async () => {
      await renderQuestion({
        type: 'M',
        questionThemeName: 'multiplechoice',
        answers: [],
      })

      await confirmLastTypeChangeTo(
        'shortfreetext',
        'Changing the question type will delete its subquestions and any conditions on them.'
      )

      expect(updatedQuestion().type).toBe('S')
      expect(updatedQuestion().subquestions).toEqual([])
      expect(mockRemoveAnswersFromBuffer).not.toHaveBeenCalled()
      expect(
        queryClient.getQueryData(['appState', STATES.SURVEY_REFRESH_REQUIRED])
      ).toBe(true)
    })

    test('confirm drops the subquestions and answer options of an Array', async () => {
      await renderQuestion({ type: 'F', questionThemeName: 'arrays/array' })

      await confirmLastTypeChangeTo(
        'shortfreetext',
        'Changing the question type will delete its subquestions, answer options and any conditions on them.'
      )

      expect(updatedQuestion().type).toBe('S')
      expect(updatedQuestion().subquestions).toEqual([])
      expect(updatedQuestion().answers).toEqual([])
      expect(mockRemoveAnswersFromBuffer).toHaveBeenCalledWith(10)
    })
  })

  test('locks the type while a type change is waiting to be saved', async () => {
    mockOperations = [
      {
        id: 10,
        op: 'update',
        entity: 'question',
        props: { type: 'S', questionThemeName: 'shortfreetext' },
      },
    ]
    await renderWithProviders(<QuestionSettings surveyId={1} />)

    const typeButtons = screen.getAllByTestId('question-type')
    expect(within(typeButtons.at(-1)).getByRole('button')).toBeDisabled()
  })
})

describe('QuestionSettings theme change in an active survey', () => {
  const renderActive = async (questionData) => {
    mockSurvey.questionGroups[0].questions[0] = { ...question, ...questionData }
    await renderWithProviders(<QuestionSettings surveyId={1} />)
  }

  beforeEach(() => {
    jest.clearAllMocks()
    mockOperations = []
    queryClient.setQueryData(
      ['appState', STATES.HAS_SURVEY_UPDATE_PERMISSION],
      true
    )
    queryClient.setQueryData(['appState', STATES.IS_SURVEY_ACTIVE], true)
    queryClient.setQueryData(
      ['appState', STATES.SURVEY_REFRESH_REQUIRED],
      false
    )
  })

  test('lists only the themes of the question type', async () => {
    await renderActive({})

    await userEvent.click(
      within(screen.getByTestId('question-type')).getByRole('button')
    )

    expect(
      await screen.findByTestId('question-type-bootstrap_buttons')
    ).toBeInTheDocument()
    expect(
      screen.getByTestId('question-type-image_select-listradio')
    ).toBeInTheDocument()
    expect(
      screen.queryByTestId('question-type-bootstrap_dropdown')
    ).not.toBeInTheDocument()
    expect(
      screen.queryByTestId('question-type-shortfreetext')
    ).not.toBeInTheDocument()
  })

  test('changes the theme without asking and keeps the answer options', async () => {
    await renderActive({})

    await changeTypeTo('bootstrap_buttons')

    expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
    expect(updatedQuestion().type).toBe('L')
    expect(updatedQuestion().questionThemeName).toBe('bootstrap_buttons')
    expect(updatedQuestion().answers).toHaveLength(2)
    expect(mockRemoveAnswersFromBuffer).not.toHaveBeenCalled()
  })

  test('keeps the selector usable while a theme change is waiting to be saved', async () => {
    mockOperations = [
      {
        id: 10,
        op: 'update',
        entity: 'question',
        props: { type: 'L', questionThemeName: 'bootstrap_buttons' },
      },
    ]
    await renderActive({ questionThemeName: 'bootstrap_buttons' })

    expect(
      within(screen.getByTestId('question-type')).getByRole('button')
    ).toBeEnabled()
  })

  test('disables the selector for a type with a single theme', async () => {
    await renderActive({
      type: 'T',
      questionThemeName: 'longfreetext',
      answers: [],
    })

    expect(
      within(screen.getByTestId('question-type')).getByRole('button')
    ).toBeDisabled()
  })
})
