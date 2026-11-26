import 'tests/mocks'

import { getGeneralSettingsBlocks } from './getGeneralSettingsBlocks'
import { getNotificationsDataSettingsBlocks } from './getNotificationsDataSettingsBlocks'
import { getParticipantsSettingsBlocks } from './getParticipantsSettingsBlocks'
import { getPresentationSettingsBlocks } from './getPresentationSettingsBlocks'
import { getPrivacyPolicySettingsBlocks } from './getPrivacyPolicySettingsBlocks'

// Every survey setting saves to the survey, so each one must be locked for
// users without survey update permission
const getEditableSettings = (blocks) =>
  Object.values(blocks).flatMap((block) =>
    Object.entries(block.settings || {})
      .filter(([, setting]) => setting.props?.childComponent)
      .map(([key, setting]) => [key, setting])
  )

describe.each([
  ['general', getGeneralSettingsBlocks],
  ['notifications and data', getNotificationsDataSettingsBlocks],
  ['participants', getParticipantsSettingsBlocks],
  ['presentation', getPresentationSettingsBlocks],
  ['privacy policy', getPrivacyPolicySettingsBlocks],
])('The %s settings', (_name, getBlocks) => {
  test('are locked without survey update permission', () => {
    const settings = getEditableSettings(getBlocks())
    expect(settings.length).toBeGreaterThan(0)

    const unlocked = settings
      .filter(([, setting]) => setting.props.noPermissionDisabled !== true)
      .map(([key]) => key)

    expect(unlocked).toEqual([])
  })
})
