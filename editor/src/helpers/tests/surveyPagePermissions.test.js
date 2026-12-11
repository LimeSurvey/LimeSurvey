import { SURVEY_MENU_TITLES } from 'helpers/constants/constants'
import {
  canSeeEditorContent,
  canSeeSurveyPage,
  getSurveyMenuEntries,
  getSurveyPanelTarget,
  getVisibleSurveyPanelOptions,
  hasSurveyPermission,
  isSurveyPanelVisible,
} from 'helpers/surveyPagePermissions'

const effectiveWith = (surveyPermissions, flags = {}) => ({
  ...flags,
  surveyPermissions,
})

// The server sends only the menu entries the classic editor shows the user
const entriesOf = (...menus) =>
  Object.fromEntries(menus.map((menu) => [menu, { menuTitle: menu }]))

describe('hasSurveyPermission', () => {
  test('Should follow the survey permission by action', () => {
    const effective = effectiveWith({ translations: { read: true } })

    expect(hasSurveyPermission(effective, 'translations', 'read')).toBe(true)
    expect(hasSurveyPermission(effective, 'translations', 'update')).toBe(false)
    expect(hasSurveyPermission(effective, 'surveylocale', 'read')).toBe(false)
  })

  // E.g. a server without them: Nothing is hidden for permissions it can't tell
  test('Should allow everything without the permissions by action', () => {
    expect(hasSurveyPermission({}, 'translations', 'read')).toBe(true)
    expect(hasSurveyPermission(undefined, 'translations', 'read')).toBe(true)
  })
})

describe('canSeeSurveyPage', () => {
  test('Should show a classic menu entry only when the server sent it, as the classic editor', () => {
    const menuEntries = entriesOf(SURVEY_MENU_TITLES.dataSecurity)

    expect(
      canSeeSurveyPage(SURVEY_MENU_TITLES.dataSecurity, menuEntries, {})
    ).toBe(true)
    expect(
      canSeeSurveyPage(SURVEY_MENU_TITLES.notification, menuEntries, {})
    ).toBe(false)
  })

  // The classic survey overview shows the owner, administrator and theme, and
  // the publication dates, to everyone who may read the survey: Read-only,
  // as the settings are locked without the update permission
  test('Should show the pages of the classic survey overview without their menu entries', () => {
    expect(canSeeSurveyPage(SURVEY_MENU_TITLES.generalSettings, {}, {})).toBe(
      true
    )
    expect(canSeeSurveyPage(SURVEY_MENU_TITLES.publication, {}, {})).toBe(true)
  })

  // Nothing to decide on yet: The survey's pages wait for it anyway
  test('Should allow the classic menu entries until the survey is loaded', () => {
    expect(canSeeSurveyPage(SURVEY_MENU_TITLES.generalSettings, null, {})).toBe(
      true
    )
  })

  test('Should need the translations permission for the quick translations', () => {
    expect(
      canSeeSurveyPage(
        SURVEY_MENU_TITLES.quickTranslations,
        {},
        effectiveWith({ translations: { read: true } })
      )
    ).toBe(true)
    expect(
      canSeeSurveyPage(
        SURVEY_MENU_TITLES.quickTranslations,
        {},
        effectiveWith({ translations: { read: false } })
      )
    ).toBe(false)
  })

  // The server sends the entry also for the theme options permission
  // (global theme update), as the classic theme options page accepts it
  test('Should list the theme options as the server sent their entry', () => {
    expect(
      canSeeSurveyPage(
        SURVEY_MENU_TITLES.themeOptions,
        entriesOf(SURVEY_MENU_TITLES.themeOptions),
        {}
      )
    ).toBe(true)
    expect(canSeeSurveyPage(SURVEY_MENU_TITLES.themeOptions, {}, {})).toBe(
      false
    )
  })

  test('Should allow pages without a classic menu entry', () => {
    expect(canSeeSurveyPage('advancedOptions', {}, {})).toBe(true)
  })
})

describe('getVisibleSurveyPanelOptions', () => {
  test('Should keep only the entries the user may see', () => {
    const options = [
      { menu: SURVEY_MENU_TITLES.notification },
      { menu: SURVEY_MENU_TITLES.dataSecurity },
    ]

    expect(
      getVisibleSurveyPanelOptions(
        options,
        entriesOf(SURVEY_MENU_TITLES.dataSecurity),
        {}
      ).map((o) => o.menu)
    ).toEqual([SURVEY_MENU_TITLES.dataSecurity])
  })
})

describe('isSurveyPanelVisible', () => {
  test('Should show the structure with the survey content read permission, with or without the menu entry', () => {
    const canRead = effectiveWith({ surveycontent: { read: true } })
    const cannotRead = effectiveWith({ surveycontent: { read: false } })

    // E.g. an admin turned the classic question list entry off
    expect(isSurveyPanelVisible('structure', undefined, {}, canRead)).toBe(true)
    expect(
      isSurveyPanelVisible(
        'structure',
        undefined,
        entriesOf(SURVEY_MENU_TITLES.listQuestions),
        cannotRead
      )
    ).toBe(false)
  })

  test('Should show the permissions with their menu entry only', () => {
    expect(isSurveyPanelVisible('permissions', undefined, {}, {})).toBe(false)
  })

  test('Should hide a panel whose entries are all hidden', () => {
    expect(isSurveyPanelVisible('settings', [], {}, {})).toBe(false)
    expect(isSurveyPanelVisible('settings', [{ menu: 'x' }], {}, {})).toBe(true)
  })

  test('Should show other panels without entries', () => {
    expect(isSurveyPanelVisible('other', undefined, {}, {})).toBe(true)
  })
})

describe('getSurveyMenuEntries', () => {
  test('Should list the menu entries by name', () => {
    const surveyMenus = {
      settings: {
        entries: {
          generalsettings: { menuTitle: 'General settings', id: 2 },
        },
      },
    }

    expect(getSurveyMenuEntries(surveyMenus)).toEqual({
      generalsettings: { menuTitle: 'General settings' },
    })
    expect(getSurveyMenuEntries({})).toEqual({})
  })

  test("Should tell a survey that isn't loaded yet", () => {
    expect(getSurveyMenuEntries(undefined)).toBeNull()
  })
})

describe('getSurveyPanelTarget', () => {
  const redirectPanel = { getRedirectUrl: (id) => `/tokens/${id}` }

  test('Should open the default page when the user may see it', () => {
    expect(
      getSurveyPanelTarget(
        { defaultMenu: 'a' },
        [{ menu: 'a' }, { menu: 'b' }],
        1
      )
    ).toEqual({ menu: 'a' })
    expect(
      getSurveyPanelTarget(redirectPanel, [{ redirect: '/tokens/1' }], 1)
    ).toEqual({ redirect: '/tokens/1' })
  })

  test('Should open the first visible entry instead of a hidden default page', () => {
    expect(
      getSurveyPanelTarget({ defaultMenu: 'a' }, [{ menu: 'b' }], 1)
    ).toEqual({ menu: 'b' })
  })

  test('Should open the panel itself when the first visible entry is a link', () => {
    expect(
      getSurveyPanelTarget(
        { defaultMenu: 'a' },
        [{ menu: 'b', redirect: '/b' }],
        1
      )
    ).toEqual({ menu: '' })
    expect(
      getSurveyPanelTarget(redirectPanel, [{ menu: 'b', redirect: '/b' }], 1)
    ).toEqual({ menu: '' })
  })

  test('Should open panels without entries as before', () => {
    expect(getSurveyPanelTarget(redirectPanel, undefined, 1)).toEqual({
      redirect: '/tokens/1',
    })
    expect(getSurveyPanelTarget({}, undefined, 1)).toEqual({ menu: '' })
  })
})

describe('canSeeEditorContent', () => {
  test('Should need the survey content read permission for the questions, not the menu entry', () => {
    expect(
      canSeeEditorContent(
        'survey',
        undefined,
        {},
        effectiveWith({ surveycontent: { read: true } })
      )
    ).toBe(true)
    expect(
      canSeeEditorContent(
        'survey',
        undefined,
        entriesOf(SURVEY_MENU_TITLES.listQuestions),
        effectiveWith({ surveycontent: { read: false } })
      )
    ).toBe(false)
  })

  // The welcome and end screens are on the questions page: The classic editor
  // shows them on its text elements page, with the texts read permission
  test('Should show the questions page with the texts read permission alone', () => {
    expect(
      canSeeEditorContent(
        'survey',
        undefined,
        {},
        effectiveWith({
          surveycontent: { read: false },
          surveylocale: { read: true },
        })
      )
    ).toBe(true)
    expect(
      canSeeEditorContent(
        'survey',
        undefined,
        {},
        effectiveWith({
          surveycontent: { read: false },
          surveylocale: { read: false },
        })
      )
    ).toBe(false)
  })

  test('Should need the opened settings page to be visible', () => {
    expect(
      canSeeEditorContent('settings', SURVEY_MENU_TITLES.notification, {}, {})
    ).toBe(false)
    expect(canSeeEditorContent('settings', 'advancedOptions', {}, {})).toBe(
      true
    )
  })

  test('Should need the permission of the opened translations page', () => {
    expect(
      canSeeEditorContent(
        'translations',
        SURVEY_MENU_TITLES.quickTranslations,
        {},
        effectiveWith({ translations: { read: false } })
      )
    ).toBe(false)
  })
})
