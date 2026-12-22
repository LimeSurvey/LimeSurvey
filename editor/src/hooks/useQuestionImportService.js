import { useMemo } from 'react'

import { getApiUrl } from 'helpers'
import { QuestionImportService } from 'services'
import useAuth from './useAuth'

export const useQuestionImportService = () => {
  const auth = useAuth()

  return useMemo(
    () => new QuestionImportService(auth, getApiUrl()),
    [auth.token]
  )
}
