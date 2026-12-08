import {
  createBufferOperation,
  QUESTION_RELEVANCE_DEFAULT_VALUE,
} from 'helpers'

import {
  getApiOperationActions,
  getCurrentQuestionInfo,
  replaceQuestionInSurvey,
  showSuccessMessage,
} from '../utils'

/**
 * Applies an ExpressionScript condition to a question.
 *
 * The question is resolved by its ID against the current survey, not against
 * a survey passed in by the caller: this runs from popups that can stay open
 * while the survey is refreshed, so a survey or indices captured when the popup
 * opened can be outdated, and the question can be gone. Nothing is applied
 * when the question no longer exists, or when the change is refused, e.g.
 * without the permission: The popup then stays open with the draft.
 * @param {string} script The new condition script.
 * @param {number|string} qid ID of the question to update.
 * @param {Function} addToBuffer Adds the operation to the buffer.
 * @param {Function} update Updates the survey.
 * @param {Function} onNavigateBack Called after the script was applied.
 * @returns {boolean} Whether the script was applied.
 */
export const handleConditionScriptUpdate = (
  script,
  qid,
  addToBuffer,
  update,
  onNavigateBack = () => {}
) => {
  const { question } = getCurrentQuestionInfo(qid)

  if (!question) return false

  // Nothing to do for an unchanged script, unless it replaces visual
  // scenarios (e.g. a refresh added them while the editor was open)
  if (
    !question.scenarios?.length &&
    QUESTION_RELEVANCE_DEFAULT_VALUE !== script.trim() &&
    script.trim() === (question.relevance ?? '').trim()
  )
    return false

  const props = {
    qid: question.qid,
    action: getApiOperationActions().CONDITION_SCRIPT.UPDATE,
    script: script.trim(),
  }

  const operation = createBufferOperation(question.qid)
    .questionCondition()
    .update()

  operation.qid = question.qid
  operation.props = props
  if (!addToBuffer(operation)) {
    return false
  }

  // A copy: the cached survey must only change through `update`
  replaceQuestionInSurvey(
    { ...question, relevance: script, scenarios: [] },
    update
  )

  onNavigateBack()

  // prevent notification when resting the expression script
  if (script.trim() !== QUESTION_RELEVANCE_DEFAULT_VALUE) showSuccessMessage()

  return true
}
