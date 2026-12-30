// Import shared mocks
import 'tests/mocks'

import { renderWithProviders, setAppState } from 'tests/testUtils'
import { STATES } from 'helpers'
import { EndScreenSettings } from './EndScreenSettings'
import { screen, waitFor } from '@testing-library/react'

describe('EndScreenSettings', () => {
  test('Should render EndScreenSettings correctly', async () => {
    await renderWithProviders(<EndScreenSettings />)

    const container = await waitFor(() =>
      screen.getByTestId('end-screen-settings')
    )

    expect(container).toBeInTheDocument()
  })

  describe('texts permission', () => {
    afterEach(async () => {
      await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, true)
      await setAppState(STATES.HAS_SURVEY_LOCALE_UPDATE_PERMISSION, true)
    })

    test('Should be editable with the texts permission only', async () => {
      await renderWithProviders(<EndScreenSettings />)
      await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, false)
      await setAppState(STATES.HAS_SURVEY_LOCALE_UPDATE_PERMISSION, true)

      expect(
        screen.getByTestId('end-screen-forwarding-button-url')
      ).not.toHaveAttribute('readonly')
    })

    test('Should be read-only without the texts permission', async () => {
      await renderWithProviders(<EndScreenSettings />)
      await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, true)
      await setAppState(STATES.HAS_SURVEY_LOCALE_UPDATE_PERMISSION, false)

      expect(
        screen.getByTestId('end-screen-forwarding-button-url')
      ).toHaveAttribute('readonly')
    })
  })
})
