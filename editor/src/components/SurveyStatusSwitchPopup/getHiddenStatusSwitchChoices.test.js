import { SURVEY_STATUS_SWITCH_TYPES } from './SurveyStatusSwitchConfig'
import { getHiddenStatusSwitchChoices } from './getHiddenStatusSwitchChoices'

describe('getHiddenStatusSwitchChoices', () => {
  test('hides nothing with the settings and content permissions', () => {
    expect(
      getHiddenStatusSwitchChoices({
        canUpdateSettings: true,
        canUpdateContent: true,
      })
    ).toEqual([])
  })

  test('hides pausing without the settings permission', () => {
    expect(
      getHiddenStatusSwitchChoices({
        canUpdateSettings: false,
        canUpdateContent: true,
      })
    ).toEqual([SURVEY_STATUS_SWITCH_TYPES.PAUSE])
  })

  test('hides keeping the archived responses without the content permission', () => {
    expect(
      getHiddenStatusSwitchChoices({
        canUpdateSettings: true,
        canUpdateContent: false,
      })
    ).toEqual([SURVEY_STATUS_SWITCH_TYPES.KEEP_RESPONSES])
  })
})
