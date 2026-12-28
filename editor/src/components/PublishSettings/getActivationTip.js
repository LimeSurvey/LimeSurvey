import { getTooltipMessages } from 'helpers/options'

/**
 * Returns the tooltip of the activate or deactivate button: why it is disabled,
 * or what activating or deactivating does.
 * @param {Object} params The state of the survey and the user.
 * @param {boolean} params.isSurveyActive Whether the survey is active.
 * @param {number} params.numberOfQuestions The number of questions of the survey.
 * @param {boolean} params.hasOperations Whether changes are still waiting to be saved.
 * @param {boolean} params.hasSurveyActivationPermission Whether the user may activate and deactivate the survey.
 * @param {boolean} params.surveyHasArchivedResponses Whether reactivating can restore archived responses.
 * @returns {string} The tooltip.
 */
export const getActivationTip = ({
  isSurveyActive,
  numberOfQuestions,
  hasOperations,
  hasSurveyActivationPermission,
  surveyHasArchivedResponses,
}) => {
  // Checked first: Without it, activating is disabled. Deactivating is hidden then,
  // as in the classic editor
  if (!hasSurveyActivationPermission) {
    return getTooltipMessages().NO_PERMISSION
  }

  // The button waits for the save, also on an active survey
  if (hasOperations) {
    return t('Waiting for changes to be saved...')
  }

  if (isSurveyActive) {
    return t(
      'When deactivated, responses will be archived. You will then be able to add or delete questions, question groups, and settings again.'
    )
  }

  if (numberOfQuestions === 0) {
    return t('You must have at least one question.')
  }

  return surveyHasArchivedResponses
    ? t(
        'When reactivated, you will not be able to add or delete questions, question groups, or sub-questions. However, you can still edit text.'
      )
    : t(
        'When activated, you will not be able to add or delete questions, question groups, or sub-questions. However, you can still edit text.'
      )
}
