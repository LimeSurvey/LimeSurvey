import { useParams } from 'react-router-dom'

import { createBufferOperation } from 'helpers'

import { useBuffer } from './useBuffer'
import { useSurvey } from './useSurvey'

/**
 * Shows or hides question codes, stored in the survey's showQNumCode.showCode.
 * showNumber is sent unchanged, because the API needs both values.
 */
export const useToggleQuestionCodes = () => {
  const { surveyId } = useParams()
  const { survey, update } = useSurvey(surveyId)
  const { addToBuffer } = useBuffer()
  const areCodesVisible = !!survey?.showQNumCode?.showCode
  const isNumberVisible = !!survey?.showQNumCode?.showNumber

  const toggleQuestionCodes = () => {
    const operationAttr = {
      showQNumCode: {
        showCode: !areCodesVisible,
        showNumber: isNumberVisible,
      },
    }
    update(operationAttr)
    addToBuffer(createBufferOperation(surveyId).survey().update(operationAttr))
  }

  return { areCodesVisible, toggleQuestionCodes }
}
