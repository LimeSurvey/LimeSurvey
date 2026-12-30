// Contract of the SURVEY_SETTINGS_BLOCK plugin slot
import React, { createContext, useContext } from 'react'
import { render, screen } from '@testing-library/react'

import pluginManager from 'plugins/PluginManager'
import { PLUGIN_SLOTS } from 'plugins/slots'

import { SettingsBlocksRenderer } from './SettingsBlocksRenderer'

describe('SettingsBlocksRenderer - survey settings block slot', () => {
  const MockSetting = jest.fn(() => <div>Logo control</div>)
  let plugins = {}

  const blockSettingsInfo = {
    title: 'Logo',
    settings: {
      brandlogo: {
        keyPath: 'themesettings.brandlogo',
        component: MockSetting,
        props: {},
      },
    },
  }

  const renderBlocks = () =>
    render(
      <SettingsBlocksRenderer
        menu="theme_options"
        settingsBlocksInfo={{ theme_options: [blockSettingsInfo] }}
        panelInfo={{ label: 'Theme options' }}
        globalStates={{}}
        helperSettings={{}}
        survey={{
          sid: 123,
          language: 'en',
          themesettings: { brandlogo: { currentValue: 'off' } },
        }}
        updateSurveySetting={jest.fn()}
        rerenderSettings={{}}
        setRerenderSettings={jest.fn()}
      />
    )

  beforeEach(() => {
    plugins = {}
    MockSetting.mockClear()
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

  it('renders the block when no plugin is registered', () => {
    renderBlocks()

    expect(pluginManager.hasPlugin).toHaveBeenCalledWith(
      PLUGIN_SLOTS.SURVEY_SETTINGS_BLOCK
    )
    expect(screen.getByRole('heading', { name: 'Logo' })).toBeInTheDocument()
    expect(screen.getByText('Logo control')).toBeInTheDocument()
  })

  it('passes only the block info and renderBlock to the plugin', () => {
    const Plugin = jest.fn(() => null)
    plugins[PLUGIN_SLOTS.SURVEY_SETTINGS_BLOCK] = Plugin

    renderBlocks()

    const props = Plugin.mock.calls[0][0]
    expect(Object.keys(props).sort()).toEqual([
      'blockSettingsInfo',
      'renderBlock',
    ])
    expect(props.blockSettingsInfo).toBe(blockSettingsInfo)
    expect(typeof props.renderBlock).toBe('function')
    // The block itself is only rendered by the plugin
    expect(screen.queryByText('Logo control')).not.toBeInTheDocument()
  })

  it('renders the block unchanged with renderBlock()', () => {
    plugins[PLUGIN_SLOTS.SURVEY_SETTINGS_BLOCK] = ({ renderBlock }) => (
      <section data-testid="plugin-wrapper">{renderBlock()}</section>
    )

    renderBlocks()

    const wrapper = screen.getByTestId('plugin-wrapper')
    expect(wrapper).toHaveTextContent('Logo')
    expect(wrapper).toHaveTextContent('Logo control')
  })

  it('renders the block with the block info given to renderBlock()', () => {
    plugins[PLUGIN_SLOTS.SURVEY_SETTINGS_BLOCK] = ({
      blockSettingsInfo: info,
      renderBlock,
    }) =>
      renderBlock({ blockSettingsInfo: { ...info, title: 'Branding options' } })

    renderBlocks()

    expect(
      screen.getByRole('heading', { name: 'Branding options' })
    ).toBeInTheDocument()
    expect(
      screen.queryByRole('heading', { name: 'Logo' })
    ).not.toBeInTheDocument()
    expect(screen.getByText('Logo control')).toBeInTheDocument()
  })

  it('renders children given to renderBlock() as the last item of the block', () => {
    plugins[PLUGIN_SLOTS.SURVEY_SETTINGS_BLOCK] = ({ renderBlock }) =>
      renderBlock({ children: <div>Extra setting</div> })

    renderBlocks()

    const extra = screen.getByText('Extra setting')
    const block = extra.closest('.settings-block')
    expect(block).toHaveTextContent('Logo control')
    expect(block.lastElementChild).toBe(extra)
  })

  it('renders the settings of the block inside the block plugin, through the setting item slot', () => {
    // A block plugin can hand information to the item plugins of its settings via React context
    const BlockContext = createContext('outside')
    const seenByItems = []
    plugins[PLUGIN_SLOTS.SURVEY_SETTINGS_BLOCK] = ({ renderBlock }) => (
      <BlockContext.Provider value="inside">
        {renderBlock()}
      </BlockContext.Provider>
    )
    plugins[PLUGIN_SLOTS.SURVEY_SETTING_ITEM] = ({
      setting,
      renderSetting,
    }) => {
      seenByItems.push([setting.keyPath, useContext(BlockContext)])
      return renderSetting({ disabled: true })
    }

    renderBlocks()

    expect(seenByItems).toContainEqual(['themesettings.brandlogo', 'inside'])
    expect(MockSetting.mock.calls.at(-1)[0]).toMatchObject({ disabled: true })
  })
})
