import { getSiteUrl, SURVEY_MENU_TITLES } from 'helpers'

import { getSharingPanels } from './getSharingPanels'

/**
 * Returns the menu entries of the sharing panel.
 * @param {number|string} surveyId The survey's id, for the redirect links.
 * @param {boolean} hasParticipantsAccess Whether the user may open the
 *   survey's participant list; without it, its entry is hidden.
 * @returns {Object[]} The menu entries.
 */
export const sharingOptions = (surveyId, hasParticipantsAccess = true) => [
  {
    labelEditor: t('Sharing overview'),
    menu: SURVEY_MENU_TITLES.sharingOverview,
  },
  ...(hasParticipantsAccess
    ? [
        {
          labelEditor: t('Participant lists'),
          menu: SURVEY_MENU_TITLES.participantsList,
          redirect: getSiteUrl(`/admin/tokens/sa/index/surveyid/${surveyId}`),
        },
      ]
    : []),
]

/**
 * Returns the menu entries of the sharing page's panels, by panel.
 * @param {number|string} surveyId The survey's id, for the redirect links.
 * @param {boolean} hasParticipantsAccess Whether the user may open the
 *   survey's participant list.
 * @param {boolean} hasSurveyUpdatePermission Whether the user may change the
 *   survey content. No entry here needs it: It is for overrides with entries
 *   that change the survey.
 * @returns {Object} The menu entries, keyed by panel.
 */
export const getSharingPanelOptions = (
  surveyId,
  hasParticipantsAccess = true,
  hasSurveyUpdatePermission = true // eslint-disable-line no-unused-vars
) => {
  const sharingPanels = getSharingPanels()
  return {
    [sharingPanels.sharing?.panel]: sharingOptions(
      surveyId,
      hasParticipantsAccess
    ),
  }
}
