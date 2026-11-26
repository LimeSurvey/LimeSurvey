import { useCallback } from 'react'
import { useQuery } from '@tanstack/react-query'

import { queryClient } from 'queryClient'
import { Entities, errorToast, OperationsBuffer, STATES } from 'helpers'
import { getOperationPermissionStates } from 'helpers/Buffer/getOperationPermissionState'

import { useErrors } from './useErrors'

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

  const addToBuffer = (operation, updateCurrentOperation = true) => {
    const operationBuffer = new OperationsBuffer(
      queryClient.getQueryData([STATES.BUFFER])
    )
    const survey = queryClient.getQueryData([STATES.SURVEY])?.survey

    if (!survey) {
      return
    }

    if (process.env.STORYBOOK_DEV === 'true') {
      return
    }

    // Safety net behind the locked fields: Without the permission the server
    // rejects the change, so it isn't queued or sent
    const isAllowed = getOperationPermissionStates(operation, survey).every(
      (state) => queryClient.getQueryData(['appState', state]) === true
    )
    if (!isAllowed) {
      // Shown on screen already: Tell the user that it isn't saved
      errorToast(t("Not saved: You don't have permission for this change."))
      return
    }

    operationBuffer.addOperation(operation, updateCurrentOperation)
    operationBuffer.setBufferHash(Math.random())

    setBuffer(operationBuffer.getOperations(), operationBuffer.bufferHash)
    removeError(operation.id, operation.entity)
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

  return {
    operationsBuffer: new OperationsBuffer(data, hash),
    addToBuffer,
    removeAnswersFromBuffer,
    clearBuffer,
    setBuffer,
  }
}
