import { screen } from '@testing-library/react'

import 'tests/mocks'
import { renderWithProviders, setAppState } from 'tests/testUtils'
import { Entities, STATES } from 'helpers'
import { Input } from 'components/UIComponents/Input/Input'

import { SettingItem } from './SettingItem'

const renderSetting = (entity) =>
  renderWithProviders(
    <SettingItem
      setting={{
        keyPath: 'test',
        entity,
        props: { noPermissionDisabled: true, dataTestId: 'setting-input' },
      }}
      component={Input}
      updateSurveySetting={jest.fn()}
      globalStates={{}}
    />
  )

const setPermissions = async ({ content, settings, locale }) => {
  await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, content)
  await setAppState(STATES.HAS_SURVEY_SETTINGS_UPDATE_PERMISSION, settings)
  await setAppState(STATES.HAS_SURVEY_LOCALE_UPDATE_PERMISSION, locale)
}

describe('SettingItem permission area', () => {
  afterEach(async () => {
    await setPermissions({ content: true, settings: true, locale: true })
  })

  test('Should let a user with only the settings permission edit a survey setting', async () => {
    await renderSetting(undefined)
    await setPermissions({ content: false, settings: true, locale: false })

    expect(screen.getByTestId('setting-input')).not.toHaveAttribute('readonly')
  })

  test('Should lock a survey setting without the settings permission', async () => {
    await renderSetting(undefined)
    await setPermissions({ content: true, settings: false, locale: true })

    expect(screen.getByTestId('setting-input')).toHaveAttribute('readonly')
  })

  test('Should lock a survey text setting by the texts permission', async () => {
    await renderSetting(Entities.languageSetting)
    await setPermissions({ content: true, settings: true, locale: false })

    expect(screen.getByTestId('setting-input')).toHaveAttribute('readonly')
  })
})
