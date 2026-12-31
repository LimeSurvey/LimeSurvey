import 'tests/mocks'

import { screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { DragDropContext } from '@hello-pangea/dnd'
import { renderWithProviders, setAppState } from 'tests/testUtils'
import { queryClient } from 'queryClient'
import { createBufferOperation, STATES } from 'helpers'
import { errorToast } from 'helpers/Alert'

import { RowQuestionsList } from './RowQuestionsList'

const mockExportQuestion = jest.fn()

jest.mock('hooks/useQuestionExportService', () => ({
  useQuestionExportService: () => ({ exportQuestion: mockExportQuestion }),
}))

jest.mock('helpers/Alert', () => ({
  ...jest.requireActual('helpers/Alert'),
  errorToast: jest.fn(),
}))

const APP_STATE_KEY = ['appState', STATES.SHOW_QUESTION_CODES_IN_EDITOR]

const questions = [
  { qid: 1, title: 'Q1', l10ns: { en: { question: 'One' } }, answers: [] },
]

const openMenuAndToggle = async () => {
  await renderWithProviders(
    <DragDropContext onDragEnd={() => {}}>
      <RowQuestionsList
        questions={questions}
        language="en"
        groupIndex={0}
        handleUpdate={() => {}}
      />
    </DragDropContext>
  )
  await userEvent.click(
    await screen.findByRole('button', { name: 'Question menu' })
  )
  await userEvent.click(screen.getByTestId('toggle-question-codes-button'))
}

describe('RowQuestionsList question codes toggle', () => {
  afterEach(() => {
    queryClient.removeQueries({ queryKey: APP_STATE_KEY, exact: true })
  })

  test('shows question codes in the editor', async () => {
    queryClient.setQueryData(APP_STATE_KEY, false)
    await openMenuAndToggle()
    expect(queryClient.getQueryData(APP_STATE_KEY)).toBe(true)
  })

  test('hides question codes in the editor', async () => {
    queryClient.setQueryData(APP_STATE_KEY, true)
    await openMenuAndToggle()
    expect(queryClient.getQueryData(APP_STATE_KEY)).toBe(false)
  })
})

describe('RowQuestionsList question delete', () => {
  afterEach(() =>
    setAppState(STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION, true)
  )

  /**
   * Opens the delete confirmation of the question and confirms it.
   * @param {boolean} hasDeletePermission The delete permission when confirming.
   * @returns {Promise<jest.Mock>} The list's update callback.
   */
  const deleteTheQuestion = async (hasDeletePermission) => {
    const handleUpdate = jest.fn()
    await renderWithProviders(
      <DragDropContext onDragEnd={() => {}}>
        <RowQuestionsList
          questions={questions}
          language="en"
          groupIndex={0}
          handleUpdate={handleUpdate}
        />
      </DragDropContext>
    )
    await userEvent.click(
      await screen.findByRole('button', { name: 'Question menu' })
    )
    await userEvent.click(
      screen.getByText('Delete question', { selector: '*:not(.modal-title)' })
    )
    // E.g. taken back by a permission reload while the confirmation is open
    await setAppState(
      STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION,
      hasDeletePermission
    )
    await userEvent.click(screen.getByRole('button', { name: 'Delete' }))

    return handleUpdate
  }

  test('removes the question once its deletion is queued', async () => {
    const handleUpdate = await deleteTheQuestion(true)

    expect(handleUpdate).toHaveBeenCalledWith([])
  })

  test('keeps the question and closes the confirmation when its deletion is refused', async () => {
    const handleUpdate = await deleteTheQuestion(false)

    expect(handleUpdate).not.toHaveBeenCalled()
    await waitFor(() =>
      expect(screen.queryByRole('button', { name: 'Delete' })).toBeNull()
    )
  })
})

describe('RowQuestionsList question export', () => {
  const renderAndExport = async () => {
    await renderWithProviders(
      <DragDropContext onDragEnd={() => {}}>
        <RowQuestionsList
          questions={questions}
          language="en"
          groupIndex={0}
          handleUpdate={() => {}}
        />
      </DragDropContext>
    )
    await userEvent.click(
      await screen.findByRole('button', { name: 'Question menu' })
    )
    await userEvent.click(screen.getByTestId('export-button'))
  }

  beforeEach(() => {
    queryClient.setQueryData([STATES.BUFFER], [])
    mockExportQuestion.mockReset()
    errorToast.mockClear()
  })

  test('downloads the question', async () => {
    mockExportQuestion.mockResolvedValue()
    await renderAndExport()

    expect(mockExportQuestion).toHaveBeenCalledWith(1)
    expect(errorToast).not.toHaveBeenCalled()
  })

  test('shows the error when the download fails', async () => {
    mockExportQuestion.mockRejectedValue(new Error('Access denied!'))
    await renderAndExport()

    await waitFor(() =>
      expect(errorToast).toHaveBeenCalledWith('Access denied!')
    )
  })

  test('waits while changes are being saved', async () => {
    queryClient.setQueryData(
      [STATES.BUFFER],
      [createBufferOperation(1).question().update({ title: 'Q2' })]
    )
    await renderAndExport()

    expect(screen.getByTestId('export-button')).toHaveClass('disabled')
    expect(mockExportQuestion).not.toHaveBeenCalled()
  })
})
