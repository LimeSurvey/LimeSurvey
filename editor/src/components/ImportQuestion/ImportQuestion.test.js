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
const mockSetAppState = jest.fn()
let mockOperations = []
const mockImportQuestion = jest.fn()

jest.mock('hooks/useAppState', () => ({
  useAppState: (key, initValue) => [
    mockAppStateValues[key] ?? initValue,
    (value) => mockSetAppState(key, value),
  ],
}))
jest.mock('hooks/useSurvey', () => ({
  useSurvey: () => ({ survey: mockSurvey, language: 'en' }),
}))
jest.mock('hooks/useBuffer', () => ({
  useBuffer: () => ({
    operationsBuffer: { isEmpty: () => mockOperations.length === 0 },
  }),
}))
jest.mock('hooks/useFocused', () => ({
  useFocused: () => ({ groupIndex: undefined }),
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
    opener = document.createElement('button')
    opener.dataset.inserterOpener = ':r5:'
    document.body.appendChild(opener)
  })

  afterEach(() => {
    global.t = originalT
    opener.remove()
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

  test('imports into the survey and closes', async () => {
    mockImportQuestion.mockResolvedValue({ newqid: 77 })
    render(<ImportQuestion surveyId={123456} />)

    const file = new File(['question'], 'question.lsq')
    await userEvent.upload(await screen.findByLabelText('Select file'), file)
    await userEvent.click(
      screen.getByRole('button', { name: 'Import question' })
    )

    expect(mockImportQuestion).toHaveBeenCalledWith({
      autoRename: true,
      convertResourceLinks: true,
      file,
      gid: 5,
      surveyId: 123456,
    })
    expect(mockSetAppState).toHaveBeenCalledWith(
      STATES.IS_IMPORTING_QUESTION,
      false
    )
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
