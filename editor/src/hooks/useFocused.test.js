import { act, renderHook } from '@testing-library/react'
import { QueryClientProvider } from '@tanstack/react-query'
import { MemoryRouter } from 'react-router-dom'

import { queryClient } from 'queryClient'
import { STATES } from 'helpers'

import { useFocused } from './useFocused'

jest.mock('components', () => ({
  getQuestionTypeInfo: () => ({
    WELCOME_SCREEN: { type: 'welcome' },
    END_SCREEN: { type: 'end' },
  }),
}))

const wrapper = ({ children }) => (
  <QueryClientProvider client={queryClient}>
    <MemoryRouter>{children}</MemoryRouter>
  </QueryClientProvider>
)

const focusedState = () => queryClient.getQueryData([STATES.FOCUSED_ENTITY])

describe('useFocused sidebar jumps', () => {
  beforeEach(() => {
    queryClient.setQueryData([STATES.FOCUSED_ENTITY], {})
  })

  test('keeps the jump while the same question is re-focused', () => {
    const { result } = renderHook(() => useFocused(), { wrapper })
    const question = { qid: 5, gid: 1 }

    act(() => result.current.jumpToQuestion(question, 0, 4))
    const jump = focusedState().sidebarQuestionJump
    expect(jump).toBeDefined()

    act(() =>
      result.current.setFocused({ ...question, title: 'Q5' }, 0, 4, false)
    )
    expect(focusedState().sidebarQuestionJump).toBe(jump)
  })

  test('drops the jump when another entity is focused', () => {
    const { result } = renderHook(() => useFocused(), { wrapper })

    act(() => result.current.jumpToQuestion({ qid: 5, gid: 1 }, 0, 4))
    act(() => result.current.setFocused({ qid: 6, gid: 1 }, 0, 5))

    expect(focusedState().sidebarQuestionJump).toBeUndefined()
  })
})
