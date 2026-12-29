import { useCallback } from 'react'
import { useQuery } from '@tanstack/react-query'

import { queryClient } from 'queryClient'
import { STATES } from 'helpers'

export const useOperationCallback = () => {
  // eslint-disable-next-line no-unused-vars
  const { data: subscriptionMap } = useQuery({
    queryKey: [STATES.OPERATION_FINISH_SUBSCRIPTIONS],
    initialData: new Map(),
    queryFn: () => [],
    staleTime: Infinity,
  })

  /**
   * Calls back once a saved change of the entity and operation finishes.
   * @param {Object} params The entity, operation and optional id or match of
   *   the change, the callback, the onError callback and whether to call
   *   back only once.
   * @returns {Function} Removes the subscription again.
   */
  const subscribe = useCallback(
    ({ entity, operation, id, match, callback, onError, once = true }) => {
      const key = `${entity}_${operation}`
      const subscription = { callback, onError, once, id, match }

      const currentSubscriptions = queryClient.getQueryData([
        STATES.OPERATION_FINISH_SUBSCRIPTIONS,
      ])

      if (currentSubscriptions.has(key)) {
        currentSubscriptions.get(key).push(subscription)
      } else {
        currentSubscriptions.set(key, [subscription])
      }

      queryClient.setQueryData(
        [STATES.OPERATION_FINISH_SUBSCRIPTIONS],
        currentSubscriptions
      )

      // E.g. when the change it waits for is discarded before it is saved
      return () => {
        const subscriptions = queryClient.getQueryData([
          STATES.OPERATION_FINISH_SUBSCRIPTIONS,
        ])
        const remaining = (subscriptions.get(key) || []).filter(
          (item) => item !== subscription
        )
        if (remaining.length > 0) {
          subscriptions.set(key, remaining)
        } else {
          subscriptions.delete(key)
        }
        queryClient.setQueryData(
          [STATES.OPERATION_FINISH_SUBSCRIPTIONS],
          subscriptions
        )
      }
    },
    []
  )

  const triggerCallbacks = useCallback((operations, results) => {
    if (!operations || operations.length === 0) return

    const currentSubscriptions = queryClient.getQueryData([
      STATES.OPERATION_FINISH_SUBSCRIPTIONS,
    ])

    // Operations rejected by the server get onError instead of callback
    const failedOperations = [
      ...(results?.validationErrors || []),
      ...(results?.exceptionErrors || []),
    ]

    const requestFailed = typeof results?.operationsApplied !== 'number'

    operations.forEach((operation) => {
      const key = `${operation.entity}_${operation.op}`

      if (currentSubscriptions.has(key)) {
        const matchingSubscriptions = currentSubscriptions.get(key)
        // A failed request (e.g. a PHP error in a plugin) resolves with the
        // normalized axios error instead of a patch result: All operations failed
        const failedOperation = requestFailed
          ? { ...operation, error: results?.message }
          : failedOperations.find(
              (failed) =>
                String(failed.id) === String(operation.id) &&
                failed.entity === operation.entity &&
                failed.op === operation.op
            )

        const applicableSubscriptions = matchingSubscriptions.filter(
          (subscription) =>
            (subscription.id === undefined ||
              String(subscription.id) === String(operation.id)) &&
            (!subscription.match || subscription.match(operation))
        )

        applicableSubscriptions.forEach((subscription) => {
          if (!failedOperation) {
            subscription.callback(results.extras)
          } else if (subscription.onError) {
            subscription.onError(failedOperation)
          }
        })

        // From the current list: A callback may have removed subscriptions,
        // which must not come back, or added new ones
        const remainingSubscriptions = (
          currentSubscriptions.get(key) || []
        ).filter(
          (subscription) =>
            !subscription.once ||
            !applicableSubscriptions.includes(subscription)
        )

        if (remainingSubscriptions.length > 0) {
          currentSubscriptions.set(key, remainingSubscriptions)
        } else {
          currentSubscriptions.delete(key)
        }

        queryClient.setQueryData(
          [STATES.OPERATION_FINISH_SUBSCRIPTIONS],
          currentSubscriptions
        )
      }
    })
  }, [])

  return {
    subscribeToOperationFinish: subscribe,
    triggerCallbacks,
  }
}
