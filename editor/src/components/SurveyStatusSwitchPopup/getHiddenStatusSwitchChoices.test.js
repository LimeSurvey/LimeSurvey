import { SURVEY_STATUS_SWITCH_TYPES } from './SurveyStatusSwitchConfig'
import { getHiddenStatusSwitchChoices } from './getHiddenStatusSwitchChoices'

const allRights = {
  canUpdateSettings: true,
  canCreateResponses: true,
  canCreateParticipants: true,
  hasArchivedParticipants: true,
}

describe('getHiddenStatusSwitchChoices', () => {
  test('hides nothing with all permissions', () => {
    expect(getHiddenStatusSwitchChoices(allRights)).toEqual([])
  })

  test('hides pausing without the settings permission', () => {
    expect(
      getHiddenStatusSwitchChoices({ ...allRights, canUpdateSettings: false })
    ).toEqual([SURVEY_STATUS_SWITCH_TYPES.PAUSE])
  })

  test('hides keeping the archived responses without the response create permission', () => {
    expect(
      getHiddenStatusSwitchChoices({ ...allRights, canCreateResponses: false })
    ).toEqual([SURVEY_STATUS_SWITCH_TYPES.KEEP_RESPONSES])
  })

  test('hides keeping the archived responses when archived participants may not be restored', () => {
    expect(
      getHiddenStatusSwitchChoices({
        ...allRights,
        canUpdateSettings: false,
        canCreateParticipants: false,
      })
    ).toEqual([
      SURVEY_STATUS_SWITCH_TYPES.PAUSE,
      SURVEY_STATUS_SWITCH_TYPES.KEEP_RESPONSES,
    ])
  })

  test('restores archived participants with the settings permission instead of the participant one', () => {
    expect(
      getHiddenStatusSwitchChoices({
        ...allRights,
        canCreateParticipants: false,
      })
    ).toEqual([])
  })

  test('needs no participant permission without archived participants', () => {
    expect(
      getHiddenStatusSwitchChoices({
        ...allRights,
        canUpdateSettings: false,
        canCreateParticipants: false,
        hasArchivedParticipants: false,
      })
    ).toEqual([SURVEY_STATUS_SWITCH_TYPES.PAUSE])
  })
})
