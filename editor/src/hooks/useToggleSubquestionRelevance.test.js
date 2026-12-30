import { QueryClientProvider } from '@tanstack/react-query'
import { act, renderHook, waitFor } from '@testing-library/react'
import { queryClient } from 'queryClient'
import { STATES } from 'helpers'

import { useToggleSubquestionRelevance } from './useToggleSubquestionRelevance'

const queryKey = ['appState', STATES.SHOW_SUBQUESTION_RELEVANCE_IN_EDITOR]

const wrapper = ({ children }) => (
  <QueryClientProvider client={queryClient}>{children}</QueryClientProvider>
)

describe('useToggleSubquestionRelevance', () => {
  afterEach(() => {
    queryClient.removeQueries({ queryKey, exact: true })
  })

  test('hides the relevance field by default', () => {
    const { result } = renderHook(() => useToggleSubquestionRelevance(), {
      wrapper,
    })

    expect(result.current.isRelevanceVisible).toBe(false)
  })

  test('toggles the relevance field on and off', async () => {
    queryClient.setQueryData(queryKey, false)
    const { result } = renderHook(() => useToggleSubquestionRelevance(), {
      wrapper,
    })

    act(() => result.current.toggleSubquestionRelevance())
    await waitFor(() => expect(result.current.isRelevanceVisible).toBe(true))

    act(() => result.current.toggleSubquestionRelevance())
    await waitFor(() => expect(result.current.isRelevanceVisible).toBe(false))
  })

  test('does not change the question codes setting', () => {
    queryClient.setQueryData(
      ['appState', STATES.SHOW_QUESTION_CODES_IN_EDITOR],
      false
    )
    const { result } = renderHook(() => useToggleSubquestionRelevance(), {
      wrapper,
    })

    act(() => result.current.toggleSubquestionRelevance())

    expect(
      queryClient.getQueryData([
        'appState',
        STATES.SHOW_QUESTION_CODES_IN_EDITOR,
      ])
    ).toBe(false)
    queryClient.removeQueries({
      queryKey: ['appState', STATES.SHOW_QUESTION_CODES_IN_EDITOR],
      exact: true,
    })
  })
})
