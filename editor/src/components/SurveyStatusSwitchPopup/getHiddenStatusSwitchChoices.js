import { SURVEY_STATUS_SWITCH_TYPES } from './SurveyStatusSwitchConfig'

/**
 * Returns the survey status choices the user may not use, to hide them.
 * Pausing sets the expiry date, a survey setting; keeping the archived
 * responses imports them, which the server allows with the content update right.
 * @param {Object} permissions The user's permissions.
 * @param {boolean} permissions.canUpdateSettings Whether the user may update the survey settings.
 * @param {boolean} permissions.canUpdateContent Whether the user may update the survey content.
 * @returns {string[]} The hidden choices, from SURVEY_STATUS_SWITCH_TYPES.
 */
export const getHiddenStatusSwitchChoices = ({
  canUpdateSettings,
  canUpdateContent,
}) => [
  ...(canUpdateSettings ? [] : [SURVEY_STATUS_SWITCH_TYPES.PAUSE]),
  ...(canUpdateContent ? [] : [SURVEY_STATUS_SWITCH_TYPES.KEEP_RESPONSES]),
]
