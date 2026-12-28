import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

import { STATES } from 'helpers/constants/constants'
import { ImportQuestion } from './ImportQuestion'

const mockSurvey = {
  sid: 123456,
  questionGroups: [
    { gid: 5, l10ns: { en: { groupName: 'Demographics' } } },
    { gid: 'temp__42', l10ns: { en: { groupName: 'Not saved yet' } } },
    { gid: '6', l10ns: { en: { groupName: 'Feedback' } } },
  ],
}
let mockAppStateValues = {}
let mockAppStateConfigs = {}
const mockSetAppState = jest.fn()
let mockOperations = []
const mockImportQuestion = jest.fn()
const mockFetchSurvey = jest.fn()
const mockSetFocused = jest.fn()
const mockClearSurveyRequestTimestamp = jest.fn()
const mockShowSuccess = jest.fn()
const mockShowWarnings = jest.fn()

jest.mock('hooks/useAppState', () => ({
  useAppState: (key, initValue, config) => {
    mockAppStateConfigs[key] = config
    return [
      mockAppStateValues[key] ?? initValue,
      (value) => mockSetAppState(key, value),
    ]
  },
}))
jest.mock('hooks/useSurvey', () => ({
  useSurvey: () => ({
    survey: mockSurvey,
    language: 'en',
    fetchSurvey: mockFetchSurvey,
  }),
}))
jest.mock('hooks/useSurveyRequestTimestamp', () => ({
  useSurveyRequestTimestamp: () => ({
    clearSurveyRequestTimestamp: mockClearSurveyRequestTimestamp,
  }),
}))
jest.mock('./importQuestionNotifications', () => ({
  showQuestionImportSuccess: () => mockShowSuccess(),
  showQuestionImportWarnings: (warnings) => mockShowWarnings(warnings),
}))
jest.mock('hooks/useBuffer', () => ({
  useBuffer: () => ({
    operationsBuffer: { isEmpty: () => mockOperations.length === 0 },
  }),
}))
jest.mock('hooks/useFocused', () => ({
  useFocused: () => ({ groupIndex: undefined, setFocused: mockSetFocused }),
}))
jest.mock('hooks/useQuestionImportService', () => ({
  useQuestionImportService: () => ({ importQuestion: mockImportQuestion }),
}))

describe('ImportQuestion', () => {
  const originalT = global.t
  let opener

  beforeEach(() => {
    global.t = (text) => text
    mockAppStateValues = {
      [STATES.IS_IMPORTING_QUESTION]: true,
      [STATES.QUESTION_INSERTER_OPENER]: ':r5:',
    }
    mockOperations = []
    mockSetAppState.mockReset()
    mockImportQuestion.mockReset()
    mockFetchSurvey.mockReset()
    mockSetFocused.mockReset()
    mockClearSurveyRequestTimestamp.mockReset()
    mockShowSuccess.mockReset()
    mockShowWarnings.mockReset()
    opener = document.createElement('button')
    opener.dataset.inserterOpener = ':r5:'
    document.body.appendChild(opener)
  })

  afterEach(() => {
    global.t = originalT
    opener.remove()
  })

  test('does not keep the dialog open or its opener after a reload', () => {
    render(<ImportQuestion surveyId={123456} />)

    expect(mockAppStateConfigs[STATES.IS_IMPORTING_QUESTION]).toEqual({
      meta: { persist: false },
    })
    expect(mockAppStateConfigs[STATES.QUESTION_INSERTER_OPENER]).toEqual({
      meta: { persist: false },
    })
  })

  test('stays closed until the inserter asks to import', () => {
    mockAppStateValues[STATES.IS_IMPORTING_QUESTION] = false
    render(<ImportQuestion surveyId={123456} />)

    expect(screen.queryByRole('dialog')).toBeNull()
  })

  test('offers the saved groups and preselects the clicked group', async () => {
    mockAppStateValues[STATES.CLICKED_QUESTION_GROUP_INDEX] = 2
    render(<ImportQuestion surveyId={123456} />)

    expect(await screen.findByText('Feedback')).toBeInTheDocument()

    await userEvent.click(screen.getByRole('combobox'))

    expect(screen.getByText('Demographics')).toBeInTheDocument()
    expect(screen.queryByText('Not saved yet')).toBeNull()
  })

  const reloadedQuestion = { qid: 77, title: 'Q77' }
  const reloadedSurvey = {
    ...mockSurvey,
    questionGroups: [
      { gid: 5, questions: [{ qid: 70 }] },
      { gid: '6', questions: [{ qid: 71 }, reloadedQuestion] },
    ],
  }

  const importFile = async () => {
    const file = new File(['question'], 'question.lsq')
    await userEvent.upload(await screen.findByLabelText('Select file'), file)
    await userEvent.click(
      screen.getByRole('button', { name: 'Import question' })
    )
    return file
  }

  test('imports into the survey, reloads it, selects the question and closes', async () => {
    mockImportQuestion.mockResolvedValue({ newqid: 77, importwarnings: [] })
    mockFetchSurvey.mockResolvedValue({ survey: reloadedSurvey })
    render(<ImportQuestion surveyId={123456} />)

    const file = await importFile()

    expect(mockImportQuestion).toHaveBeenCalledWith({
      autoRename: true,
      convertResourceLinks: true,
      file,
      gid: 5,
      surveyId: 123456,
    })
    await waitFor(() =>
      expect(mockSetAppState).toHaveBeenCalledWith(
        STATES.IS_IMPORTING_QUESTION,
        false
      )
    )
    expect(mockClearSurveyRequestTimestamp).toHaveBeenCalledWith(123456)
    expect(mockFetchSurvey).toHaveBeenCalledWith(123456)
    expect(mockSetFocused).toHaveBeenCalledWith(reloadedQuestion, 1, 1)
    expect(mockShowSuccess).toHaveBeenCalledTimes(1)
    expect(mockShowWarnings).not.toHaveBeenCalled()
  })

  test('shows the import warnings', async () => {
    const warnings = ['Question code Q1 was updated to Q2.']
    mockImportQuestion.mockResolvedValue({
      newqid: 77,
      importwarnings: warnings,
    })
    mockFetchSurvey.mockResolvedValue({ survey: reloadedSurvey })
    render(<ImportQuestion surveyId={123456} />)

    await importFile()

    await waitFor(() => expect(mockShowWarnings).toHaveBeenCalledWith(warnings))
    expect(mockShowSuccess).toHaveBeenCalledTimes(1)
    expect(mockFetchSurvey.mock.invocationCallOrder[0]).toBeLessThan(
      mockShowSuccess.mock.invocationCallOrder[0]
    )
  })

  test('focuses the imported question once closed', async () => {
    mockImportQuestion.mockResolvedValue({ newqid: 77 })
    mockFetchSurvey.mockResolvedValue({ survey: reloadedSurvey })
    const questionElement = document.createElement('div')
    questionElement.id = '77-question'
    document.body.appendChild(questionElement)
    const { rerender } = render(<ImportQuestion surveyId={123456} />)

    await importFile()
    await waitFor(() =>
      expect(mockSetAppState).toHaveBeenCalledWith(
        STATES.IS_IMPORTING_QUESTION,
        false
      )
    )
    mockAppStateValues[STATES.IS_IMPORTING_QUESTION] = false
    rerender(<ImportQuestion surveyId={123456} />)

    await waitFor(() => expect(questionElement).toHaveFocus())
    expect(opener).not.toHaveFocus()

    questionElement.blur()
    expect(questionElement).not.toHaveAttribute('tabindex')
    questionElement.remove()
  })

  test('closes and focuses the add button when the survey reload fails', async () => {
    mockImportQuestion.mockResolvedValue({ newqid: 77 })
    mockFetchSurvey.mockRejectedValue(new Error('Network Error'))
    const { rerender } = render(<ImportQuestion surveyId={123456} />)

    await importFile()
    await waitFor(() =>
      expect(mockSetAppState).toHaveBeenCalledWith(
        STATES.IS_IMPORTING_QUESTION,
        false
      )
    )
    expect(mockSetFocused).not.toHaveBeenCalled()
    expect(mockShowSuccess).toHaveBeenCalledTimes(1)

    mockAppStateValues[STATES.IS_IMPORTING_QUESTION] = false
    rerender(<ImportQuestion surveyId={123456} />)

    await waitFor(() => expect(opener).toHaveFocus())
  })

  test('closes with Cancel and focuses the add button that opened the inserter', async () => {
    const { rerender } = render(<ImportQuestion surveyId={123456} />)

    await userEvent.click(await screen.findByRole('button', { name: 'Cancel' }))

    expect(mockSetAppState).toHaveBeenCalledWith(
      STATES.IS_IMPORTING_QUESTION,
      false
    )

    mockAppStateValues[STATES.IS_IMPORTING_QUESTION] = false
    rerender(<ImportQuestion surveyId={123456} />)

    await waitFor(() => expect(opener).toHaveFocus())
    expect(mockSetAppState).toHaveBeenCalledWith(
      STATES.QUESTION_INSERTER_OPENER,
      null
    )
  })

  test('waits while changes are being saved', async () => {
    mockOperations = [{ id: 1 }]
    render(<ImportQuestion surveyId={123456} />)

    expect(
      await screen.findByText('Waiting for changes to be saved...')
    ).toBeInTheDocument()
  })
})
