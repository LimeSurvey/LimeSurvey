import React from 'react'
import { renderHook, waitFor } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'

import { STATES } from 'helpers'

import { useQuestionComments } from './useQuestionComments'
import { useQuestionResponses } from './useQuestionResponses'

const mockGetQuestionResponses = jest.fn()
const mockGetQuestionComments = jest.fn()

jest.mock('./useAuth', () => ({
  __esModule: true,
  default: () => ({ restHeaders: {} }),
}))

jest.mock('./useAppState', () => ({
  useAppState: () => ['en'],
}))

jest.mock('services', () => ({
  StatisticsService: class {
    getQuestionResponses = (...args) => mockGetQuestionResponses(...args)
    getQuestionComments = (...args) => mockGetQuestionComments(...args)
  },
}))

const pagination = { currentPage: 0, totalPages: 1, totalItems: 1 }

const responsesPage = (label) => ({
  columns: [{ field: 'Q1_SQ001', label }],
  rows: [{ Q1_SQ001: 'answer' }],
  pagination,
})

const commentsPage = (label) => ({
  comments: [{ answer: label, comment: 'comment' }],
  pagination,
})

describe('question answer tables after the editor saved', () => {
  let client

  const wrapper = ({ children }) => (
    <QueryClientProvider client={client}>{children}</QueryClientProvider>
  )

  const options = { fields: ['Q1_SQ001'] }

  beforeEach(() => {
    mockGetQuestionResponses.mockReset()
    mockGetQuestionComments.mockReset()
    client = new QueryClient({
      defaultOptions: { queries: { retry: false, staleTime: Infinity } },
    })
  })

  it('shows the edited column labels in the responses table', async () => {
    const visit = () =>
      renderHook(() => useQuestionResponses('100', 'Q1', options), {
        wrapper,
      })

    mockGetQuestionResponses.mockResolvedValue(responsesPage('Black'))
    const first = visit()
    await waitFor(() =>
      expect(first.result.current.columns[0]?.label).toBe('Black')
    )
    first.unmount()

    client.invalidateQueries({
      queryKey: [STATES.SURVEY_RESPONSE_ANSWERS, '100'],
    })
    mockGetQuestionResponses.mockResolvedValue(responsesPage('Red'))
    const second = visit()

    await waitFor(() =>
      expect(second.result.current.columns[0]?.label).toBe('Red')
    )
    expect(mockGetQuestionResponses).toHaveBeenCalledTimes(2)
  })

  it('shows the edited answer labels in the comments view', async () => {
    const visit = () =>
      renderHook(() => useQuestionComments('100', 'Q1', options), {
        wrapper,
      })

    mockGetQuestionComments.mockResolvedValue(commentsPage('Black'))
    const first = visit()
    await waitFor(() =>
      expect(first.result.current.comments[0]?.answer).toBe('Black')
    )
    first.unmount()

    client.invalidateQueries({
      queryKey: [STATES.SURVEY_RESPONSE_COMMENTS, '100'],
    })
    mockGetQuestionComments.mockResolvedValue(commentsPage('Red'))
    const second = visit()

    await waitFor(() =>
      expect(second.result.current.comments[0]?.answer).toBe('Red')
    )
    expect(mockGetQuestionComments).toHaveBeenCalledTimes(2)
  })
})
