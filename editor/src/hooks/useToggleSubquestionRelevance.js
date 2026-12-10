import { useCallback } from 'react'

import { STATES } from 'helpers'

import { useAppState } from './useAppState'

export const useToggleSubquestionRelevance = () => {
  const [isRelevanceVisible = false, setIsRelevanceVisible] = useAppState(
    STATES.SHOW_SUBQUESTION_RELEVANCE_IN_EDITOR,
    false
  )

  const toggleSubquestionRelevance = useCallback(() => {
    setIsRelevanceVisible(!isRelevanceVisible)
  }, [isRelevanceVisible, setIsRelevanceVisible])

  return {
    isRelevanceVisible: !!isRelevanceVisible,
    toggleSubquestionRelevance,
  }
}
