import { screen } from '@testing-library/react'

import 'tests/mocks'
import { renderWithProviders, setAppState } from 'tests/testUtils'
import { STATES } from 'helpers'

import { PublishSettings } from './PublishSettings'

jest.mock('hooks/useSurveyArchive', () => ({
  useSurveyArchive: () => ({ surveyArchives: [] }),
}))

const renderPublishSettings = async ({
  update,
  activation,
  active = false,
}) => {
  await renderWithProviders(<PublishSettings triggerPublish={jest.fn()} />)
  await setAppState(STATES.NUMBER_OF_QUESTIONS, 1)
  await setAppState(STATES.IS_SURVEY_ACTIVE, active)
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

  // As the classic editor, which hides its stop button without the permission
  test('Should hide the deactivate button without the activation permission', async () => {
    await renderPublishSettings({
      update: true,
      activation: false,
      active: true,
    })

    expect(screen.queryByRole('button', { name: 'Deactivate' })).toBeNull()
  })

  test('Should let a user with the activation permission deactivate', async () => {
    await renderPublishSettings({
      update: false,
      activation: true,
      active: true,
    })

    expect(screen.getByRole('button', { name: 'Deactivate' })).toBeEnabled()
  })
})
