import {
  getOwnerOptions,
  getSurveyGroupOptions,
  getThemeOptions,
} from './getGeneralSettingsBlocks'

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
