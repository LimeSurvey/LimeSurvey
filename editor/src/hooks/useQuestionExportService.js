import { useMemo } from 'react'

import { getApiUrl } from 'helpers'
import { QuestionExportService } from 'services'
import useAuth from './useAuth'

export const useQuestionExportService = () => {
  const auth = useAuth()

  return useMemo(
    () => new QuestionExportService(auth, getApiUrl()),
    [auth.token]
  )
}
