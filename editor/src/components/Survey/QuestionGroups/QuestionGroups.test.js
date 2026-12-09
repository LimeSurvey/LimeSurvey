import { fireEvent, render, screen, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'

import { useFocused } from 'hooks'

import { QuestionGroups } from './QuestionGroups'

jest.mock('hooks', () => ({
  useAppState: () => [],
  useBuffer: () => ({}),
  useFocused: jest.fn(),
  useSurveyRequestTimestamp: () => ({}),
}))
jest.mock('helpers', () => ({ STATES: {} }))
jest.mock('components/Modals', () => ({ ConfirmModal: () => null }))
jest.mock('./QuestionGroup', () => ({
  QuestionGroup: ({ questionGroup, language, firstQuestionNumber, update }) => (
    <div data-testid="visible-group">
      {questionGroup.gid} {language} {firstQuestionNumber + 1}
      <button onClick={() => update({ ...questionGroup, edited: true })}>
        Edit group {questionGroup.gid}
      </button>
    </div>
  ),
}))

const questionGroups = Array.from({ length: 50 }, (_, index) => ({
  gid: index + 1,
  questions: Array.from({ length: 10 }, (_, question) => ({
    qid: index * 10 + question + 1,
  })),
}))

beforeEach(() => {
  useFocused.mockReturnValue({})
  jest.spyOn(globalThis, 't').mockImplementation((message) => message)
})

afterEach(() => jest.restoreAllMocks())

test('mounts the first ten groups and reveals the next ten on demand', () => {
  render(<QuestionGroups questionGroups={questionGroups} language="en" />, {
    wrapper: MemoryRouter,
  })

  const firstGroup = screen.getAllByTestId('visible-group')[0]
  expect(screen.getAllByTestId('visible-group')).toHaveLength(10)

  fireEvent.click(screen.getByRole('button', { name: 'Show next groups' }))

  expect(screen.getAllByTestId('visible-group')).toHaveLength(20)
  expect(screen.getAllByTestId('visible-group')[0]).toBe(firstGroup)
  expect(screen.getAllByTestId('visible-group')[19]).toHaveTextContent(
    '20 en 191'
  )
})

test('jumps to a distant question and edits its group at the original index', () => {
  const update = jest.fn()
  const renderGroups = (language) => (
    <QuestionGroups
      questionGroups={questionGroups}
      language={language}
      update={update}
    />
  )
  const { rerender } = render(renderGroups('en'), { wrapper: MemoryRouter })

  useFocused.mockReturnValue({ focused: { gid: 31, qid: 301 } })
  rerender(renderGroups('en'))

  const visibleGroups = screen.getAllByTestId('visible-group')
  expect(visibleGroups).toHaveLength(21)
  expect(visibleGroups[0]).toHaveTextContent('21 en 201')
  expect(visibleGroups[10]).toHaveTextContent('31 en 301')
  expect(visibleGroups[20]).toHaveTextContent('41 en 401')

  fireEvent.click(screen.getByRole('button', { name: 'Show previous groups' }))
  expect(screen.getAllByTestId('visible-group')[0]).toHaveTextContent(
    '11 en 101'
  )

  rerender(renderGroups('de'))
  expect(visibleGroups[10]).toHaveTextContent('31 de 301')
  fireEvent.click(
    within(visibleGroups[10]).getByRole('button', { name: 'Edit group 31' })
  )

  const [updatedGroups] = update.mock.calls[0]
  expect(updatedGroups).toHaveLength(50)
  expect(updatedGroups[29]).toBe(questionGroups[29])
  expect(updatedGroups[30]).toEqual({ ...questionGroups[30], edited: true })
  expect(updatedGroups[31]).toBe(questionGroups[31])
})
