import { screen } from '@testing-library/react'

import 'tests/mocks'
import { renderWithProviders, setAppState } from 'tests/testUtils'
import { STATES } from 'helpers'

import { WelcomeSettings } from './WelcomeSettings'

const getToggles = () =>
  screen.getByTestId('welcome-settings').querySelectorAll('input[type="radio"]')

describe('WelcomeSettings settings permission', () => {
  afterEach(async () => {
    await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, true)
    await setAppState(STATES.HAS_SURVEY_SETTINGS_UPDATE_PERMISSION, true)
  })

  test('Should be editable with the settings permission only', async () => {
    await renderWithProviders(<WelcomeSettings surveyId={1} />)
    await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, false)
    await setAppState(STATES.HAS_SURVEY_SETTINGS_UPDATE_PERMISSION, true)

    expect(getToggles().length).toBeGreaterThan(0)
    getToggles().forEach((toggle) => expect(toggle).toBeEnabled())
  })

  test('Should be locked without the settings permission', async () => {
    await renderWithProviders(<WelcomeSettings surveyId={1} />)
    await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, true)
    await setAppState(STATES.HAS_SURVEY_SETTINGS_UPDATE_PERMISSION, false)

    getToggles().forEach((toggle) => expect(toggle).toBeDisabled())
  })
})
