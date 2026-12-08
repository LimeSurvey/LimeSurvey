import { screen } from '@testing-library/react'

import 'tests/mocks'
import { renderWithProviders, setAppState } from 'tests/testUtils'
import { STATES } from 'helpers'

import { PublishSettings } from './PublishSettings'

jest.mock('hooks/useSurveyArchive', () => ({
  useSurveyArchive: () => ({ surveyArchives: [] }),
}))

const renderPublishSettings = async ({ update, activation }) => {
  await renderWithProviders(<PublishSettings triggerPublish={jest.fn()} />)
  await setAppState(STATES.NUMBER_OF_QUESTIONS, 1)
  await setAppState(STATES.IS_SURVEY_ACTIVE, false)
  await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, update)
  await setAppState(STATES.HAS_SURVEY_ACTIVATION_PERMISSION, activation)
}

describe('PublishSettings activation permission', () => {
  afterEach(async () => {
    await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, true)
    await setAppState(STATES.HAS_SURVEY_ACTIVATION_PERMISSION, true)
  })

  test('Should let a user with only the activation permission activate', async () => {
    await renderPublishSettings({ update: false, activation: true })

    expect(screen.getByRole('button', { name: 'Activate' })).toBeEnabled()
  })

  test('Should not let a user without the activation permission activate', async () => {
    await renderPublishSettings({ update: true, activation: false })

    expect(screen.getByRole('button', { name: 'Activate' })).toBeDisabled()
  })
})
