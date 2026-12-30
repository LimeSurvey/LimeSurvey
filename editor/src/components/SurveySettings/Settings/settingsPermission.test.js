import 'tests/mocks'

import { getGeneralSettingsBlocks } from './getGeneralSettingsBlocks'
import { getNotificationsDataSettingsBlocks } from './getNotificationsDataSettingsBlocks'
import { getParticipantsSettingsBlocks } from './getParticipantsSettingsBlocks'
import { getPresentationSettingsBlocks } from './getPresentationSettingsBlocks'
import { getPrivacyPolicySettingsBlocks } from './getPrivacyPolicySettingsBlocks'

// Every survey setting saves to the survey, so each one must be locked for
// users without survey update permission. The language selectors only choose
// which language the texts below them show, and save nothing.
const LANGUAGE_SELECTORS = ['LANGUAGE_HELPER']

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
      .filter(([key]) => !LANGUAGE_SELECTORS.includes(key))
      .filter(([, setting]) => setting.props.noPermissionDisabled !== true)
      .map(([key]) => key)

    expect(unlocked).toEqual([])
  })
})

describe.each([
  ['presentation', getPresentationSettingsBlocks],
  ['privacy policy', getPrivacyPolicySettingsBlocks],
])('The %s language selector', (_name, getBlocks) => {
  test('is never locked, so translators can choose the language they edit', () => {
    const selectors = getEditableSettings(getBlocks()).filter(([key]) =>
      LANGUAGE_SELECTORS.includes(key)
    )
    expect(selectors).toHaveLength(1)

    selectors.forEach(([, setting]) =>
      expect(setting.props.noPermissionDisabled).not.toBe(true)
    )
  })
})
