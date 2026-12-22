import { STATES } from 'helpers'

import {
  getGeneralSettingsBlocks,
  getOwnerOptions,
  getSurveyGroupOptions,
  getThemeOptions,
} from './getGeneralSettingsBlocks'

describe('Survey group setting', () => {
  const getDisableCondition = () =>
    getGeneralSettingsBlocks().GENERAL.settings.GSID.disableCondition

  const globalStatesWithCanChangeSurveyGroup = (canChangeSurveyGroup) => ({
    [STATES.SURVEY]: { survey: { canChangeSurveyGroup } },
  })

  it('is disabled when the user may not change the survey group', () => {
    expect(
      getDisableCondition().check(globalStatesWithCanChangeSurveyGroup(false))
    ).toBe(true)
  })

  it('is enabled when the user may change the survey group', () => {
    expect(
      getDisableCondition().check(globalStatesWithCanChangeSurveyGroup(true))
    ).toBe(false)
  })
})

// Without the survey settings read permission, the server sends no lists of
// owners, survey groups and themes: The page shows the survey's own ones
describe('General settings options', () => {
  const survey = {
    owner: { uid: 1, name: 'admin', fullName: 'Administrator' },
    surveyGroup: { gsid: 1, name: 'default', title: 'Default' },
    template: 'fruity_twentythree',
    templatePreview: '/preview.png',
  }

  test('Should list all owners when the server sends them', () => {
    expect(
      getOwnerOptions({
        ...survey,
        ownersList: [{ value: '2', label: 'other - Other' }],
      })
    ).toEqual([{ value: 2, label: 'other - Other' }])
  })

  test("Should show the survey's owner without the list", () => {
    expect(getOwnerOptions(survey)).toEqual([
      { value: 1, label: 'admin - Administrator' },
    ])
  })

  test("Should show the survey's group without the list", () => {
    expect(getSurveyGroupOptions(survey)).toEqual([
      { value: 1, label: 'Default' },
    ])
    expect(
      getSurveyGroupOptions({ ...survey, groupsList: { 1: 'A', 2: 'B' } })
    ).toEqual([
      { value: 1, label: 'A' },
      { value: 2, label: 'B' },
    ])
  })

  test("Should show the survey's theme without the list", () => {
    expect(getThemeOptions(survey)).toEqual([
      {
        value: 'fruity_twentythree',
        label: 'fruity_twentythree',
        preview: '/preview.png',
      },
    ])
  })

  test('Should offer nothing for a survey that is not loaded', () => {
    expect(getOwnerOptions({})).toEqual([])
    expect(getSurveyGroupOptions({})).toEqual([])
    expect(getThemeOptions({})).toEqual([])
  })
})

// As the server and the classic editor: Only the owner or a superadmin
describe('Survey owner lock', () => {
  const statesFor = (userDetail, ownerId = 1) => ({
    [STATES.USER_DETAIL]: userDetail,
    [STATES.SURVEY]: { survey: { ownerId } },
  })
  const isOwnerLocked = (states) =>
    getGeneralSettingsBlocks().GENERAL.settings.OWNER_ID.noAccessCondition(
      states
    )

  test.each([
    ['the owner', { uid: 1, isSuperAdmin: false }, false],
    ['a superadmin', { uid: 2, isSuperAdmin: true }, false],
    ['another user', { uid: 2, isSuperAdmin: false }, true],
    ['a user not loaded yet', undefined, true],
  ])('Should lock the owner for %s', (_, userDetail, isLocked) => {
    expect(isOwnerLocked(statesFor(userDetail))).toBe(isLocked)
  })
})
