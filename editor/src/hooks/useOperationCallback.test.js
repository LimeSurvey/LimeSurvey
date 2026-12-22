import { renderHook } from '@testing-library/react'
import { QueryClientProvider } from '@tanstack/react-query'

import { queryClient } from 'queryClient'
import { STATES } from 'helpers'

import { useOperationCallback } from './useOperationCallback'

const wrapper = ({ children }) => (
  <QueryClientProvider client={queryClient}>{children}</QueryClientProvider>
)

const operation = { id: 123, entity: 'surveyStatus', op: 'update' }

describe('useOperationCallback', () => {
  beforeEach(() => {
    queryClient.setQueryData([STATES.OPERATION_FINISH_SUBSCRIPTIONS], new Map())
  })

  const subscribeAndTrigger = (results) => {
    const callback = jest.fn()
    const onError = jest.fn()
    const { result } = renderHook(() => useOperationCallback(), { wrapper })

    result.current.subscribeToOperationFinish({
      entity: operation.entity,
      operation: operation.op,
      callback,
      onError,
    })
    result.current.triggerCallbacks([operation], results)

    return { callback, onError }
  }

  test('calls callback for a successful operation', () => {
    const { callback, onError } = subscribeAndTrigger({
      operationsApplied: 1,
      extras: { expire: '2026-10-13' },
    })

    expect(callback).toHaveBeenCalledWith({ expire: '2026-10-13' })
    expect(onError).not.toHaveBeenCalled()
  })

  test('calls onError instead of callback for a failed operation', () => {
    const failed = {
      ...operation,
      id: '123',
      error: 'Can not activate without expiration date.',
    }
    const { callback, onError } = subscribeAndTrigger({
      operationsApplied: 0,
      exceptionErrors: [failed],
    })

    expect(callback).not.toHaveBeenCalled()
    expect(onError).toHaveBeenCalledWith(failed)
    expect(
      queryClient
        .getQueryData([STATES.OPERATION_FINISH_SUBSCRIPTIONS])
        .has(`${operation.entity}_${operation.op}`)
    ).toBe(false)
  })

  test('calls onError for all operations of a failed request', () => {
    // patchSurvey resolves with the normalized axios error on HTTP errors
    const { callback, onError } = subscribeAndTrigger({
      code: 'SERVER_ERROR',
      message: 'Server error',
      httpStatus: 500,
    })

    expect(callback).not.toHaveBeenCalled()
    expect(onError).toHaveBeenCalledWith({
      ...operation,
      error: 'Server error',
    })
  })

  test('a subscription with an id only fires for that entity id', () => {
    const callback = jest.fn()
    const { result } = renderHook(() => useOperationCallback(), { wrapper })

    result.current.subscribeToOperationFinish({
      entity: operation.entity,
      operation: operation.op,
      id: 456,
      callback,
    })
    result.current.triggerCallbacks([operation], { operationsApplied: 1 })
    expect(callback).not.toHaveBeenCalled()

    result.current.triggerCallbacks([{ ...operation, id: 456 }], {
      operationsApplied: 1,
    })
    expect(callback).toHaveBeenCalledTimes(1)
  })

  test('a subscription with match only fires for matching operations', () => {
    const callback = jest.fn()
    const { result } = renderHook(() => useOperationCallback(), { wrapper })

    result.current.subscribeToOperationFinish({
      entity: operation.entity,
      operation: operation.op,
      match: (candidate) => candidate.props?.tag === 'mine',
      callback,
    })
    result.current.triggerCallbacks(
      [{ ...operation, props: { tag: 'earlier' } }],
      { operationsApplied: 1 }
    )
    expect(callback).not.toHaveBeenCalled()

    result.current.triggerCallbacks(
      [{ ...operation, props: { tag: 'mine' } }],
      { operationsApplied: 1 }
    )
    expect(callback).toHaveBeenCalledTimes(1)
  })

  test('an unsubscribed callback no longer fires', () => {
    const callback = jest.fn()
    const otherCallback = jest.fn()
    const { result } = renderHook(() => useOperationCallback(), { wrapper })

    const unsubscribe = result.current.subscribeToOperationFinish({
      entity: operation.entity,
      operation: operation.op,
      callback,
    })
    result.current.subscribeToOperationFinish({
      entity: operation.entity,
      operation: operation.op,
      callback: otherCallback,
    })
    unsubscribe()
    result.current.triggerCallbacks([operation], { operationsApplied: 1 })

    expect(callback).not.toHaveBeenCalled()
    expect(otherCallback).toHaveBeenCalledTimes(1)
  })

  test('a subscription removed by a callback of the same change does not come back', () => {
    const otherCallback = jest.fn()
    const { result } = renderHook(() => useOperationCallback(), { wrapper })

    let unsubscribeOther
    result.current.subscribeToOperationFinish({
      entity: operation.entity,
      operation: operation.op,
      callback: () => unsubscribeOther(),
    })
    unsubscribeOther = result.current.subscribeToOperationFinish({
      entity: operation.entity,
      operation: operation.op,
      id: 'other',
      callback: otherCallback,
      once: false,
    })
    result.current.triggerCallbacks([operation], { operationsApplied: 1 })
    result.current.triggerCallbacks([{ ...operation, id: 'other' }], {
      operationsApplied: 1,
    })

    expect(otherCallback).not.toHaveBeenCalled()
  })
})
