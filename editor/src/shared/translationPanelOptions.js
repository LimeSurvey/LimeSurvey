import { getSiteUrl, SURVEY_MENU_TITLES } from 'helpers'

/**
 * Returns the menu entries of the translations panel.
 * @param {number|string} surveyId The survey's id, for the redirect links.
 * @param {Object} survey The survey. No entry here needs it: It is for
 *   overrides with entries that depend on the survey.
 * @param {Object} effectivePermissions The user's effective permissions on the
 *   survey. No entry here needs them: They are for overrides with entries
 *   that need their own permission.
 * @returns {Object[]} The menu entries.
 */
export const translationsPanelOptions = (
  surveyId,
  survey, // eslint-disable-line no-unused-vars
  effectivePermissions // eslint-disable-line no-unused-vars
) => [
  {
    labelEditor: t('Quick translations'),
    menu: SURVEY_MENU_TITLES.quickTranslations,
    redirect: getSiteUrl(`/quickTranslation/index?surveyid=${surveyId}`),
  },
]
