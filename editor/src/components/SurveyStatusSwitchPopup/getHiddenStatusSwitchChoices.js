import { SURVEY_STATUS_SWITCH_TYPES } from './SurveyStatusSwitchConfig'

/**
 * Returns the survey status choices the user may not use, to hide them.
 * Pausing sets the expiry date, a survey setting. Keeping the archived
 * responses restores them, which needs the response create permission, and
 * restores an archived participant table, which needs the participant create
 * or the survey settings update permission, as in the classic editor.
 * @param {Object} permissions The user's permissions.
 * @param {boolean} permissions.canUpdateSettings Whether the user may update the survey settings.
 * @param {boolean} permissions.canCreateResponses Whether the user may create responses.
 * @param {boolean} permissions.canCreateParticipants Whether the user may create participants.
 * @param {boolean} permissions.hasArchivedParticipants Whether the survey has an archived participant table.
 * @returns {string[]} The hidden choices, from SURVEY_STATUS_SWITCH_TYPES.
 */
export const getHiddenStatusSwitchChoices = ({
  canUpdateSettings,
  canCreateResponses,
  canCreateParticipants,
  hasArchivedParticipants,
}) => {
  const canRestoreParticipants =
    !hasArchivedParticipants || canCreateParticipants || canUpdateSettings

  return [
    ...(canUpdateSettings ? [] : [SURVEY_STATUS_SWITCH_TYPES.PAUSE]),
    ...(canCreateResponses && canRestoreParticipants
      ? []
      : [SURVEY_STATUS_SWITCH_TYPES.KEEP_RESPONSES]),
  ]
}
