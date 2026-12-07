import React from 'react'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'

import surveyData from 'helpers/data/survey-detail.json'
import pluginManager from 'plugins/PluginManager'
import { PLUGIN_SLOTS } from 'plugins/slots'

import { PublicSurveyAlias } from './PublicSurveyAlias'

global.t = (key) => key

describe('PublicSurveyAlias - alias card actions slot', () => {
  const survey = surveyData.survey
  const PluginAction = jest.fn(() => <button>Plugin action</button>)

  // The alias is survey text: It follows the texts permission, not the
  // survey content permission
  const renderComponent = (
    props = {},
    hasTextsPermission = true,
    hasContentPermission = true
  ) => {
    const client = new QueryClient()
    client.setQueryData(
      ['appState', 'has_survey_locale_update_permission'],
      hasTextsPermission
    )
    client.setQueryData(
      ['appState', 'has_survey_update_permission'],
      hasContentPermission
    )
    return render(
      <QueryClientProvider client={client}>
        <PublicSurveyAlias
          survey={survey}
          update={jest.fn()}
          language="en"
          setLink={jest.fn()}
          currentSurveyAccessMode={survey.access_mode}
          createBufferOperation={jest.fn()}
          addToBuffer={jest.fn()}
          {...props}
        />
      </QueryClientProvider>
    )
  }

  beforeEach(() => {
    PluginAction.mockClear()
    jest.spyOn(pluginManager, 'hasPlugin').mockReturnValue(true)
    jest.spyOn(pluginManager, 'getPlugin').mockReturnValue(PluginAction)
  })

  afterEach(() => {
    jest.restoreAllMocks()
  })

  it('passes the documented props to the plugin', () => {
    renderComponent({ showPluginActions: true })

    expect(pluginManager.hasPlugin).toHaveBeenCalledWith(
      PLUGIN_SLOTS.SHARING_OVERVIEW_ALIAS_CARD_ACTIONS
    )
    expect(screen.getByText('Plugin action')).toBeInTheDocument()
    const props = PluginAction.mock.calls[0][0]
    expect(Object.keys(props).sort()).toEqual([
      'alias',
      'hasUpdatePermission',
      'link',
      'selectedLanguage',
      'surveyId',
    ])
    expect(props).toMatchObject({
      surveyId: survey.sid,
      selectedLanguage: 'en',
    })
    expect(typeof props.link).toBe('string')
    expect(typeof props.alias).toBe('string')
  })

  it('does not render the slot without showPluginActions', () => {
    renderComponent()

    expect(screen.queryByText('Plugin action')).not.toBeInTheDocument()
  })

  it('does not render the slot when the card is not editable', () => {
    renderComponent({ showPluginActions: true, editable: false })

    expect(screen.queryByText('Plugin action')).not.toBeInTheDocument()
  })

  it('renders only the customize button when no plugin is registered', () => {
    pluginManager.hasPlugin.mockReturnValue(false)
    renderComponent({ showPluginActions: true })

    expect(screen.getByText('Customize link')).toBeInTheDocument()
    expect(screen.queryByText('Plugin action')).not.toBeInTheDocument()
  })

  it('lets the plugin edit the alias with the texts permission only', () => {
    renderComponent({ showPluginActions: true }, true)

    expect(PluginAction.mock.calls[0][0].hasUpdatePermission).toBe(true)
  })

  it('does not let the plugin edit the alias without the texts permission', () => {
    renderComponent({ showPluginActions: true }, false)

    expect(PluginAction.mock.calls[0][0].hasUpdatePermission).toBe(false)
  })

  it('hides the customize button without the texts permission', () => {
    pluginManager.hasPlugin.mockReturnValue(false)
    renderComponent({ showPluginActions: true }, false)

    expect(screen.queryByText('Customize link')).not.toBeInTheDocument()
  })

  it('shows the link read-only with a tooltip without the texts permission', async () => {
    pluginManager.hasPlugin.mockReturnValue(false)
    renderComponent({}, false)

    const link = screen.getByPlaceholderText('Enter survey alias')
    expect(link).toHaveAttribute('readonly')
    expect(link).toBeEnabled()

    await userEvent.hover(link)
    expect(await screen.findByText('No permission.')).toBeInTheDocument()
  })

  it('shows the link read-only with a tooltip to a user who may only change the survey content', async () => {
    pluginManager.hasPlugin.mockReturnValue(false)
    renderComponent({}, false, true)

    const link = screen.getByPlaceholderText('Enter survey alias')
    expect(link).toHaveAttribute('readonly')

    await userEvent.hover(link)
    expect(await screen.findByText('No permission.')).toBeInTheDocument()
  })

  it('keeps the link locked without a tooltip with the texts permission', () => {
    pluginManager.hasPlugin.mockReturnValue(false)
    renderComponent({}, true)

    expect(screen.getByPlaceholderText('Enter survey alias')).toBeDisabled()
  })
})
