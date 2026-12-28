import { useCallback, useMemo } from 'react'

import { getApiUrl, isTempId } from 'helpers'
import { ExpressionScriptValidationService } from 'services'

import useAuth from './useAuth'

export const useExpressionScriptValidation = (surveyId, questionId) => {
  const auth = useAuth()
  const service = useMemo(
    () => new ExpressionScriptValidationService(auth, surveyId, getApiUrl()),
    [auth, surveyId]
  )

  return useCallback(
    async (expression, signal, options) => {
      if (
        !surveyId ||
        !questionId ||
        isTempId(questionId) ||
        !String(expression).trim()
      ) {
        return { valid: true, diagnostics: [] }
      }

      return await service.validate(expression, questionId, signal, options)
    },
    [questionId, service, surveyId]
  )
}
