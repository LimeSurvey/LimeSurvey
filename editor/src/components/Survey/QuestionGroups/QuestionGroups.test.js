import { act, fireEvent, render, screen, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'

import { useFocused } from 'hooks'
import { getCanvasAnchorId } from 'helpers/canvasPosition'

import { QuestionGroups } from './QuestionGroups'

jest.mock('hooks', () => ({
  useAppState: () => [],
  useBuffer: () => ({}),
  useFocused: jest.fn(),
  useQuestionGroupPermissions: () => ({}),
  useSurveyRequestTimestamp: () => ({}),
}))
jest.mock('helpers', () => ({ STATES: {} }))
jest.mock('helpers/canvasPosition', () => ({ getCanvasAnchorId: jest.fn() }))
jest.mock('components/Modals', () => ({ ConfirmModal: () => null }))
jest.mock('components/QuestionTypes', () => ({
  getQuestionTypeInfo: () => ({
    WELCOME_SCREEN: { type: 'welcome' },
    END_SCREEN: { type: 'end' },
  }),
}))
jest.mock('./QuestionGroup', () => ({
  QuestionGroup: ({
    questionGroup,
    language,
    firstQuestionNumber,
    firstVisibleQuestion,
    endVisibleQuestion,
    update,
    isOpen,
    onOpenChange,
  }) => {
    const { sidebarJump } = require('hooks').useFocused()
    const skipScroll = require('./draggedAwayFocus').useSkipScrollOnRemount(
      `group-${questionGroup.gid}`,
      sidebarJump
    )
    return (
      <div
        data-testid="visible-group"
        data-open={isOpen}
        data-skip-scroll={skipScroll.current}
      >
        {questionGroup.gid} {language}
        {questionGroup.questions
          .slice(firstVisibleQuestion, endVisibleQuestion)
          .map(({ qid }, offset) => (
            <div
              key={qid}
              id={`${qid}-question`}
              data-testid="visible-question"
            >
              {qid} ({firstQuestionNumber + firstVisibleQuestion + offset + 1})
            </div>
          ))}
        <button onClick={() => update({ ...questionGroup, edited: true })}>
          Edit group {questionGroup.gid}
        </button>
        <button onClick={() => onOpenChange(!isOpen)}>
          Toggle group {questionGroup.gid}
        </button>
      </div>
    )
  },
}))

const questionGroups = Array.from({ length: 50 }, (_, index) => ({
  gid: index + 1,
  questions: Array.from({ length: 10 }, (_, question) => ({
    qid: index * 10 + question + 1,
  })),
}))

const observers = new Map()
const originalObserver = globalThis.IntersectionObserver

const reachBoundary = (element, isIntersecting = true) => {
  const observe = observers.get(element)
  expect(observe).toBeDefined()
  act(() => observe([{ target: element, isIntersecting }]))
}

beforeEach(() => {
  useFocused.mockReturnValue({})
  getCanvasAnchorId.mockReturnValue(null)
  jest.spyOn(globalThis, 't').mockImplementation((message) => message)
  globalThis.IntersectionObserver = class {
    constructor(callback) {
      this.callback = callback
    }

    observe(element) {
      observers.set(element, this.callback)
    }

    unobserve(element) {
      observers.delete(element)
    }

    disconnect() {}
  }
})

afterEach(() => {
  globalThis.IntersectionObserver = originalObserver
  observers.clear()
  jest.restoreAllMocks()
})

const visibleQuestions = () => screen.getAllByTestId('visible-question')
const visibleGroup = (gid) =>
  screen.getByRole('button', { name: `Edit group ${gid}` }).parentElement

test('loads ten questions at a time even within one large group', () => {
  const groups = [
    { gid: 1, questions: questionGroups.flatMap((group) => group.questions) },
  ]
  render(<QuestionGroups questionGroups={groups} language="en" />, {
    wrapper: MemoryRouter,
  })

  const firstQuestion = visibleQuestions()[0]
  expect(visibleQuestions()).toHaveLength(10)

  const boundary = visibleGroup(1).parentElement.nextElementSibling
  reachBoundary(boundary, false)
  expect(visibleQuestions()).toHaveLength(10)
  reachBoundary(boundary)

  expect(visibleQuestions()).toHaveLength(20)
  expect(visibleQuestions()[0]).toBe(firstQuestion)
  expect(visibleQuestions()[19]).toHaveTextContent('20 (20)')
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

  useFocused.mockReturnValue({ focused: { gid: 31, qid: 305 } })
  rerender(renderGroups('en'))

  expect(visibleQuestions()).toHaveLength(21)
  const [firstQuestion] = visibleQuestions()
  expect(firstQuestion).toHaveTextContent('295 (295)')
  expect(visibleQuestions()[10]).toHaveTextContent('305 (305)')
  expect(visibleQuestions()[20]).toHaveTextContent('315 (315)')

  jest
    .spyOn(firstQuestion, 'getBoundingClientRect')
    .mockReturnValueOnce({ top: 200 })
    .mockReturnValueOnce({ top: 2400 })
  const scrollBy = jest.spyOn(window, 'scrollBy').mockImplementation(() => {})
  reachBoundary(visibleGroup(30).parentElement.previousElementSibling)

  expect(visibleQuestions()[0]).toHaveTextContent('285 (285)')
  expect(visibleQuestions()[10]).toBe(firstQuestion)
  expect(scrollBy).toHaveBeenCalledWith({ top: 2200, behavior: 'instant' })

  rerender(renderGroups('de'))
  expect(visibleGroup(31)).toHaveTextContent('31 de')
  fireEvent.click(
    within(visibleGroup(31)).getByRole('button', { name: 'Edit group 31' })
  )

  const [updatedGroups] = update.mock.calls[0]
  expect(updatedGroups).toHaveLength(50)
  expect(updatedGroups[29]).toBe(questionGroups[29])
  expect(updatedGroups[30]).toEqual({ ...questionGroups[30], edited: true })
  expect(updatedGroups[31]).toBe(questionGroups[31])
})

test('centers a sidebar jump inside an already loaded range', () => {
  const groups = [
    { gid: 1, questions: questionGroups.flatMap((group) => group.questions) },
  ]
  const editor = <QuestionGroups questionGroups={groups} />
  const { rerender } = render(editor, { wrapper: MemoryRouter })

  reachBoundary(visibleGroup(1).parentElement.nextElementSibling)
  const target = visibleQuestions()[14]
  useFocused.mockReturnValue({
    focused: { gid: 1, qid: 15 },
    sidebarJump: 1,
  })
  rerender(<QuestionGroups questionGroups={groups} />)

  expect(visibleQuestions()).toHaveLength(21)
  expect(visibleQuestions()[0]).toHaveTextContent('5 (5)')
  expect(visibleQuestions()[10]).toBe(target)
  expect(visibleQuestions()[20]).toHaveTextContent('25 (25)')
})

test('loads the batches above and below when both edges are reached together', () => {
  const editor = (focused) => {
    useFocused.mockReturnValue({ focused })
    return <QuestionGroups questionGroups={questionGroups} />
  }
  const { rerender } = render(editor({}), { wrapper: MemoryRouter })
  rerender(editor({ gid: 31, qid: 305 }))
  expect(visibleQuestions()).toHaveLength(21)

  const before = visibleGroup(30).parentElement.previousElementSibling
  const after = visibleGroup(32).parentElement.nextElementSibling
  act(() => {
    observers.get(before)([{ target: before, isIntersecting: true }])
    observers.get(after)([{ target: after, isIntersecting: true }])
  })

  expect(visibleQuestions()).toHaveLength(41)
  expect(visibleQuestions()[0]).toHaveTextContent('285 (285)')
  expect(visibleQuestions()[40]).toHaveTextContent('325 (325)')
})

test('keeps a collapsed group collapsed after it was unloaded', () => {
  const editor = (focused) => {
    useFocused.mockReturnValue({ focused })
    return <QuestionGroups questionGroups={questionGroups} />
  }
  const { rerender } = render(editor({}), { wrapper: MemoryRouter })
  fireEvent.click(screen.getByRole('button', { name: 'Toggle group 1' }))
  expect(visibleGroup(1)).toHaveAttribute('data-open', 'false')

  rerender(editor({ gid: 40, qid: 395 }))
  expect(
    screen.queryByRole('button', { name: 'Toggle group 1' })
  ).not.toBeInTheDocument()

  rerender(editor({ gid: 1 }))
  expect(visibleGroup(1)).toHaveAttribute('data-open', 'false')
  expect(visibleGroup(2)).toHaveAttribute('data-open', 'true')
})

test('loads only the last batch for End and the first one for Welcome', () => {
  const editor = (type, sidebarJump) => {
    useFocused.mockReturnValue({ focused: { info: { type } }, sidebarJump })
    return <QuestionGroups questionGroups={questionGroups} />
  }
  const { rerender } = render(editor(), { wrapper: MemoryRouter })

  rerender(editor('end', 1))
  expect(visibleQuestions()).toHaveLength(10)
  expect(visibleQuestions()[0]).toHaveTextContent('491 (491)')
  expect(visibleQuestions()[9]).toHaveTextContent('500 (500)')

  rerender(editor('welcome', 2))
  expect(visibleQuestions()).toHaveLength(10)
  expect(visibleQuestions()[0]).toHaveTextContent('1 (1)')
})

test('keeps the loaded questions when an end screen is selected on the canvas', () => {
  const editor = (focused) => {
    useFocused.mockReturnValue({ focused })
    return <QuestionGroups questionGroups={questionGroups} />
  }
  const { rerender } = render(editor({}), { wrapper: MemoryRouter })
  reachBoundary(visibleGroup(1).parentElement.nextElementSibling)

  rerender(editor({ info: { type: 'end' } }))

  expect(visibleQuestions()).toHaveLength(20)
})

test.each([
  [
    'the focused group to the end',
    { gid: 1, qid: 1 },
    ([first, ...rest]) => [...rest, first],
  ],
  [
    'a long group above, with nothing focused',
    {},
    (groups) => [
      { gid: 50, questions: groups.slice(40).flatMap((g) => g.questions) },
      ...groups.slice(0, 40),
    ],
  ],
])('keeps the viewed question loaded after dragging %s', (_, focused, move) => {
  useFocused.mockReturnValue({ focused })
  const editor = (groups) => <QuestionGroups questionGroups={groups} />
  const { rerender } = render(editor(questionGroups), { wrapper: MemoryRouter })
  for (const gid of [1, 2, 3]) {
    reachBoundary(visibleGroup(gid).parentElement.nextElementSibling)
  }
  const viewed = document.getElementById('25-question')

  getCanvasAnchorId.mockReturnValue('25-question')
  const reordered = move(questionGroups)
  rerender(editor(reordered))
  expect(document.getElementById('25-question')).toBe(viewed)

  // The drop is over: The moved focus must not pull the canvas to it.
  getCanvasAnchorId.mockReturnValue(null)
  rerender(editor([...reordered]))
  expect(document.getElementById('25-question')).toBe(viewed)
})

test('does not let a focused group scroll to itself when it is dragged back', () => {
  useFocused.mockReturnValue({ focused: { gid: 1 }, sidebarJump: 1 })
  const editor = (groups) => <QuestionGroups questionGroups={groups} />
  const { rerender } = render(editor(questionGroups), { wrapper: MemoryRouter })
  const [first, ...rest] = questionGroups

  getCanvasAnchorId.mockReturnValue('15-question')
  rerender(editor([...rest, first]))
  expect(
    screen.queryByRole('button', { name: 'Edit group 1' })
  ).not.toBeInTheDocument()

  rerender(editor(questionGroups))
  expect(visibleGroup(1)).toHaveAttribute('data-skip-scroll', 'true')
})
