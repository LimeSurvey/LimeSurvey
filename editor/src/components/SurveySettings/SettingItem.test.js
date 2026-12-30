import React from 'react'
import { render, screen } from '@testing-library/react'

import 'tests/mocks'
import { renderWithProviders, setAppState } from 'tests/testUtils'
import { Entities, STATES } from 'helpers'
import { Input } from 'components/UIComponents/Input/Input'
import pluginManager from 'plugins/PluginManager'
import { PLUGIN_SLOTS } from 'plugins/slots'

import { SettingItem } from './SettingItem'

// Contract of the SURVEY_SETTING_ITEM plugin slot
describe('SettingItem - survey setting item slot', () => {
  const MockSetting = jest.fn(() => <div>Setting control</div>)
  const updateSurveySetting = jest.fn()
  let plugins = {}

  const setting = {
    keyPath: 'themesettings.brandlogo',
    props: { mainText: 'Logo', noPermissionDisabled: true },
    disabled: false,
  }

  const renderItem = () =>
    render(
      <SettingItem
        setting={setting}
        formattedValue="off"
        previewUrl={null}
        component={MockSetting}
        active={false}
        sid={123}
        updateSurveySetting={updateSurveySetting}
        rerenderSettings={{}}
        setRerenderSettings={jest.fn()}
        globalStates={{}}
      />
    )

  const lastSettingProps = () => MockSetting.mock.calls.at(-1)[0]

  beforeEach(() => {
    plugins = {}
    MockSetting.mockClear()
    updateSurveySetting.mockClear()
    jest
      .spyOn(pluginManager, 'hasPlugin')
      .mockImplementation((slotName) => slotName in plugins)
    jest
      .spyOn(pluginManager, 'getPlugin')
      .mockImplementation((slotName) => plugins[slotName])
  })

  afterEach(() => {
    jest.restoreAllMocks()
  })

  it('renders the setting when no plugin is registered', () => {
    renderItem()

    expect(pluginManager.hasPlugin).toHaveBeenCalledWith(
      PLUGIN_SLOTS.SURVEY_SETTING_ITEM
    )
    expect(screen.getByText('Setting control')).toBeInTheDocument()
    expect(lastSettingProps()).toMatchObject({
      value: 'off',
      disabled: false,
      setting,
      surveyId: 123,
    })
  })

  it('passes only the setting and renderSetting to the plugin', () => {
    const Plugin = jest.fn(() => null)
    plugins[PLUGIN_SLOTS.SURVEY_SETTING_ITEM] = Plugin

    renderItem()

    const props = Plugin.mock.calls[0][0]
    expect(Object.keys(props).sort()).toEqual(['renderSetting', 'setting'])
    expect(props.setting).toBe(setting)
    expect(props.setting.keyPath).toBe('themesettings.brandlogo')
    expect(typeof props.renderSetting).toBe('function')
    // The setting itself is only rendered by the plugin
    expect(MockSetting).not.toHaveBeenCalled()
  })

  it('renders the setting unchanged with renderSetting()', () => {
    plugins[PLUGIN_SLOTS.SURVEY_SETTING_ITEM] = ({ renderSetting }) => (
      <div data-testid="plugin-wrapper">{renderSetting()}</div>
    )

    renderItem()

    expect(screen.getByTestId('plugin-wrapper')).toHaveTextContent(
      'Setting control'
    )
    expect(lastSettingProps()).toMatchObject({
      value: 'off',
      disabled: false,
      noPermissionDisabled: true,
      setting,
    })
  })

  it('passes the extra props of renderSetting() to the setting component', () => {
    plugins[PLUGIN_SLOTS.SURVEY_SETTING_ITEM] = ({ renderSetting }) =>
      renderSetting({ disabled: true, overlayMessage: 'Upgrade' })

    renderItem()
    lastSettingProps().update('on')

    expect(lastSettingProps()).toMatchObject({
      disabled: true,
      overlayMessage: 'Upgrade',
      value: 'off',
      mainText: 'Logo',
      setting,
    })
    expect(updateSurveySetting).toHaveBeenCalledWith(setting, 'on')
  })
})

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
