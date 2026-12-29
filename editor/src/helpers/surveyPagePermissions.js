import { SURVEY_MENU_TITLES } from 'helpers/constants/constants'

// The editor pages that are entries of the classic survey menu. The server
// sends only the entries the classic editor shows the user: It checks each
// entry's permission, as set in the menu settings.
const CLASSIC_MENU_ENTRIES = new Set([
  SURVEY_MENU_TITLES.generalSettings,
  SURVEY_MENU_TITLES.surveyTexts,
  SURVEY_MENU_TITLES.dataSecurity,
  SURVEY_MENU_TITLES.themeOptions,
  SURVEY_MENU_TITLES.presentation,
  SURVEY_MENU_TITLES.tokens,
  SURVEY_MENU_TITLES.notification,
  SURVEY_MENU_TITLES.publication,
  SURVEY_MENU_TITLES.surveyPermissions,
  SURVEY_MENU_TITLES.participants,
  SURVEY_MENU_TITLES.emailTemplates,
  SURVEY_MENU_TITLES.failedEmail,
  SURVEY_MENU_TITLES.quotas,
  SURVEY_MENU_TITLES.assessments,
  SURVEY_MENU_TITLES.panelIntegration,
  SURVEY_MENU_TITLES.responses,
  SURVEY_MENU_TITLES.statistics,
  SURVEY_MENU_TITLES.resources,
  SURVEY_MENU_TITLES.plugins,
])

/**
 * Returns whether the user has a survey permission, as the server resolved it.
 * @param {Object} effective The effective permissions from the permissions endpoint.
 * @param {string} permission The survey permission, e.g. translations.
 * @param {string} [action] The action, e.g. read or update.
 * @returns {boolean} Whether the user has it. Without the permissions by
 *   action, e.g. from a server that doesn't send them, nothing is refused.
 */
export const hasSurveyPermission = (effective, permission, action = 'read') => {
  const surveyPermissions = effective?.surveyPermissions
  if (!surveyPermissions) {
    return true
  }
  return !!surveyPermissions[permission]?.[action]
}

/**
 * Returns whether the user may see an editor page or menu entry, as in the
 * classic editor: An entry of the classic survey menu only when the server
 * sent it, the quick translations with the translations read permission, the
 * questions with the survey content read permission, and the pages of the
 * classic survey overview to everyone who may read the survey.
 * @param {string} menu The page's menu name, e.g. generalsettings.
 * @param {?Object} menuEntries The survey's menu entries by name, as the
 *   server sent them; null while the survey isn't loaded.
 * @param {Object} effective The effective permissions from the permissions endpoint.
 * @returns {boolean} Whether the user may see it.
 */
export const canSeeSurveyPage = (menu, menuEntries, effective) => {
  if (menu === SURVEY_MENU_TITLES.quickTranslations) {
    return hasSurveyPermission(effective, 'translations', 'read')
  }
  // The questions are the editor's main page, not only a classic menu entry:
  // The classic editor also shows them without the entry, e.g. when an admin
  // turned it off, so they need only the permission the entry checks
  if (menu === SURVEY_MENU_TITLES.listQuestions) {
    return hasSurveyPermission(effective, 'surveycontent', 'read')
  }
  if (SURVEY_OVERVIEW_PAGES.has(menu)) {
    return true
  }
  if (!CLASSIC_MENU_ENTRIES.has(menu) || !menuEntries) {
    return true
  }
  return Object.hasOwn(menuEntries, menu)
}

// Settings pages the classic survey overview shows a part of to everyone
// who may read the survey, read-only: The owner, administrator and theme,
// and the publication dates. Without the update permission, their settings
// are locked, as everywhere.
const SURVEY_OVERVIEW_PAGES = new Set([
  SURVEY_MENU_TITLES.generalSettings,
  SURVEY_MENU_TITLES.publication,
])

// Side panels that show one page instead of a list of entries
const PANEL_PAGES = {
  structure: SURVEY_MENU_TITLES.listQuestions,
  permissions: SURVEY_MENU_TITLES.surveyPermissions,
}

/**
 * Returns the entries of a side panel the user may see.
 * @param {Object[]} options The panel's entries, each with its menu name.
 * @param {?Object} menuEntries The survey's menu entries by name, as the
 *   server sent them; null while the survey isn't loaded.
 * @param {Object} effective The effective permissions from the permissions endpoint.
 * @returns {Object[]} The entries the user may see.
 */
export const getVisibleSurveyPanelOptions = (
  options = [],
  menuEntries,
  effective
) =>
  options.filter((option) =>
    canSeeSurveyPage(option.menu, menuEntries, effective)
  )

/**
 * Returns whether a side panel is shown: A panel of one page needs that
 * page's permission, a panel of entries needs at least one visible entry.
 * @param {string} panelKey The panel's key, e.g. settings or structure.
 * @param {?Object[]} visibleOptions The panel's visible entries, if it has entries.
 * @param {?Object} menuEntries The survey's menu entries by name, as the
 *   server sent them; null while the survey isn't loaded.
 * @param {Object} effective The effective permissions from the permissions endpoint.
 * @returns {boolean} Whether the panel is shown.
 */
export const isSurveyPanelVisible = (
  panelKey,
  visibleOptions,
  menuEntries,
  effective
) => {
  if (PANEL_PAGES[panelKey]) {
    return canSeeSurveyPage(PANEL_PAGES[panelKey], menuEntries, effective)
  }
  return !visibleOptions || visibleOptions.length > 0
}

/**
 * Lists the survey's menu entries by name. The server sends only the entries
 * the classic editor shows the user.
 * @param {Object} [surveyMenus] The survey's menus, each with its entries by name.
 * @returns {?Object} The entries by name, with their title; null while the
 *   survey isn't loaded.
 */
export const getSurveyMenuEntries = (surveyMenus) => {
  if (!surveyMenus) {
    return null
  }
  const menuEntries = {}
  Object.values(surveyMenus).forEach((surveyMenu) => {
    Object.entries(surveyMenu?.entries ?? {}).forEach(([name, entry]) => {
      menuEntries[name] = { menuTitle: entry.menuTitle }
    })
  })
  return menuEntries
}

/**
 * Returns where a side panel's icon leads: Its default page when the user may
 * see it, else the first visible entry, or the panel with its visible entries
 * when that entry leads to a classic page.
 * @param {Object} panelInfo The panel, with its defaultMenu or getRedirectUrl.
 * @param {?Object[]} visibleOptions The panel's visible entries, if it has entries.
 * @param {number|string} surveyId The survey's id, for the redirect link.
 * @returns {{redirect: string}|{menu: string}} The classic page to open, or
 *   the editor menu to open in the panel ('' for none).
 */
export const getSurveyPanelTarget = (panelInfo, visibleOptions, surveyId) => {
  const redirect = panelInfo.getRedirectUrl?.(surveyId)
  if (!visibleOptions) {
    return redirect ? { redirect } : { menu: panelInfo.defaultMenu || '' }
  }
  if (redirect) {
    return visibleOptions.some((option) => option.redirect === redirect)
      ? { redirect }
      : { menu: '' }
  }
  const defaultOption = visibleOptions.find(
    (option) => option.menu === panelInfo.defaultMenu
  )
  const firstOption = defaultOption ?? visibleOptions[0]
  return firstOption && !firstOption.redirect
    ? { menu: firstOption.menu }
    : { menu: '' }
}

/**
 * Returns whether the user may see the welcome and end screens, which the
 * classic editor shows on its text elements page.
 * @param {Object} effective The effective permissions from the permissions endpoint.
 * @returns {boolean} Whether the user may see them.
 */
export const canSeeSurveyTexts = (effective) =>
  hasSurveyPermission(effective, 'surveylocale', 'read')

/**
 * Returns whether the user may see the editor's main content: The questions
 * page needs the survey content read permission for the questions, or the
 * texts read permission for its welcome and end screens, and a settings or
 * translations page must be visible to the user.
 * @param {string} layout The layout, e.g. survey, settings or translations.
 * @param {?string} menu The opened page's menu name, if any.
 * @param {?Object} menuEntries The survey's menu entries by name, as the
 *   server sent them; null while the survey isn't loaded.
 * @param {Object} effective The effective permissions from the permissions endpoint.
 * @returns {boolean} Whether the user may see it.
 */
export const canSeeEditorContent = (layout, menu, menuEntries, effective) => {
  if (layout === 'settings' || layout === 'translations') {
    return !menu || canSeeSurveyPage(menu, menuEntries, effective)
  }
  return (
    canSeeSurveyPage(
      SURVEY_MENU_TITLES.listQuestions,
      menuEntries,
      effective
    ) || canSeeSurveyTexts(effective)
  )
}
