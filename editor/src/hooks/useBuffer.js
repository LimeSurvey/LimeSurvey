import { useCallback } from 'react'
import { useQuery } from '@tanstack/react-query'

import { queryClient } from 'queryClient'
import { Entities, errorToast, OperationsBuffer, STATES } from 'helpers'
import { getOperationPermissionStates } from 'helpers/Buffer/getOperationPermissionState'

import { useErrors } from './useErrors'
import { getCachedHasArchivedParticipants } from './useSurveyArchive'

export const useBuffer = () => {
  let { data } = useQuery({
    queryKey: [STATES.BUFFER],
    queryFn: () => [],
    cacheTime: Infinity,
    staleTime: Infinity,
  })

  let { data: hash = '' } = useQuery({
    queryKey: [STATES.BUFFER_HASH],
    queryFn: () => '',
    cacheTime: Infinity,
    staleTime: Infinity,
  })

  const { removeError } = useErrors()

  const setBuffer = (data, hash) => {
    queryClient.setQueryData([STATES.BUFFER], data)
    if (hash) {
      queryClient.setQueryData([STATES.BUFFER_HASH], hash)
    }
  }

  const clearBuffer = useCallback(({ ready } = {}) => {
    const operationBuffer = new OperationsBuffer(
      queryClient.getQueryData([STATES.BUFFER])
    )
    const newOperations =
      ready === undefined
        ? []
        : operationBuffer.getOperations({
            ready: !ready,
          })
    queryClient.setQueryData([STATES.BUFFER], newOperations)
  }, [])

  /**
   * Checks whether the save queue would take a change, without queueing it:
   * Changes saved together, e.g. an activation and its response restore, are
   * checked before either is queued.
   * @param {Object} operation The change to check.
   * @returns {boolean} Whether there is a survey and the user has the
   *   permissions the change needs. Always true in Storybook.
   */
  const canAddToBuffer = (operation) => {
    const survey = queryClient.getQueryData([STATES.SURVEY])?.survey

    if (!survey) {
      return false
    }
    if (process.env.STORYBOOK_DEV === 'true') {
      return true
    }

    // An entry with several states needs any one of them
    const hasPermission = (state) =>
      Array.isArray(state)
        ? state.some(hasPermission)
        : queryClient.getQueryData(['appState', state]) === true

    return getOperationPermissionStates(operation, survey, {
      hasArchivedParticipants: getCachedHasArchivedParticipants(survey.sid),
    }).every(hasPermission)
  }

  /**
   * Queues a change to be saved, if the user has the permissions it needs.
   * @param {Object} operation The change to queue.
   * @param {boolean} [updateCurrentOperation=true] Whether to merge it into a
   *   queued change of the same entity.
   * @returns {boolean} Whether the change is queued: Callers that show a
   *   change only once it is queued must not show a refused one.
   */
  const addToBuffer = (operation, updateCurrentOperation = true) => {
    const survey = queryClient.getQueryData([STATES.SURVEY])?.survey

    if (!survey) {
      return false
    }

    // Nothing is saved in Storybook, but the change is shown as usual
    if (process.env.STORYBOOK_DEV === 'true') {
      return true
    }

    // Safety net behind the locked fields: Without the permission the server
    // rejects the change, so it isn't queued or sent
    if (!canAddToBuffer(operation)) {
      // Shown on screen already: Tell the user that it isn't saved
      errorToast(t("Not saved: You don't have permission for this change."))
      return false
    }

    const operationBuffer = new OperationsBuffer(
      queryClient.getQueryData([STATES.BUFFER])
    )
    operationBuffer.addOperation(operation, updateCurrentOperation)
    operationBuffer.setBufferHash(Math.random())

    setBuffer(operationBuffer.getOperations(), operationBuffer.bufferHash)
    removeError(operation.id, operation.entity)
    return true
  }

  // Discards all queued answer changes of a question
  const removeAnswersFromBuffer = (qid) => {
    const operationBuffer = new OperationsBuffer(
      queryClient.getQueryData([STATES.BUFFER])
    )
    operationBuffer.removeAnswers(qid)
    setBuffer(operationBuffer.getOperations())
    removeError(qid, Entities.answer)
  }

  /**
   * Discards a queued change that wasn't sent yet. Changes being saved already
   * left the queue, so they can't be discarded.
   * @param {string|number} id The id of the changed entity.
   * @param {string} op The operation of the change, e.g. update.
   * @param {string} entity The entity of the change.
   * @returns {boolean} Whether the change was still queued and is discarded.
   */
  const removeOperationFromBuffer = (id, op, entity) => {
    const operationBuffer = new OperationsBuffer(
      queryClient.getQueryData([STATES.BUFFER])
    )
    if (!operationBuffer.removeOperation(id, op, entity)) {
      return false
    }
    // A new hash, so the save and the components that follow the queue see
    // that the change left it
    operationBuffer.setBufferHash(Math.random())
    setBuffer(operationBuffer.getOperations(), operationBuffer.bufferHash)
    removeError(id, entity)

    return true
  }

  return {
    operationsBuffer: new OperationsBuffer(data, hash),
    addToBuffer,
    canAddToBuffer,
    removeAnswersFromBuffer,
    removeOperationFromBuffer,
    clearBuffer,
    setBuffer,
  }
}
