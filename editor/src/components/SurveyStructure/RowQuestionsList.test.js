import 'tests/mocks'

import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { DragDropContext } from '@hello-pangea/dnd'
import { renderWithProviders } from 'tests/testUtils'
import { RowQuestionsList } from './RowQuestionsList'

let mockShowCode = true
let mockShowNumber = true
const mockUpdate = jest.fn()
const mockAddToBuffer = jest.fn()
jest.mock('hooks/useSurvey', () => ({
  useSurvey: () => ({
    survey: {
      ...require('helpers/data/survey-detail.json').survey,
      showQNumCode: { showCode: mockShowCode, showNumber: mockShowNumber },
    },
    update: mockUpdate,
  }),
}))
jest.mock('hooks/useBuffer', () => ({
  useBuffer: () => ({ addToBuffer: mockAddToBuffer }),
}))

const expectToggle = (showQNumCode) => {
  expect(mockUpdate).toHaveBeenCalledWith({ showQNumCode })
  expect(mockAddToBuffer).toHaveBeenCalledWith(
    expect.objectContaining({
      entity: 'survey',
      op: 'update',
      props: { showQNumCode },
    })
  )
}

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
  beforeEach(() => {
    mockShowCode = true
    mockShowNumber = true
    mockUpdate.mockClear()
    mockAddToBuffer.mockClear()
  })

  test('hiding codes sends showCode false and keeps showNumber', async () => {
    await openMenuAndToggle()
    expectToggle({ showCode: false, showNumber: true })
  })

  test('showing codes sends showCode true and keeps showNumber', async () => {
    mockShowCode = false
    mockShowNumber = false
    await openMenuAndToggle()
    expectToggle({ showCode: true, showNumber: false })
  })
})
