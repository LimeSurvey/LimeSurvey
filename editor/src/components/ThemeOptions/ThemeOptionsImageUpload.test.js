import { screen } from '@testing-library/react'

import 'tests/mocks'
import { renderWithProviders, setSurveyUpdatePermission } from 'tests/testUtils'

import ThemeOptionsImageUpload from './ThemeOptionsImageUpload'

const getDropZone = () =>
  screen.getByText('Drop image here or click here to select a file')
    .parentElement

describe('ThemeOptionsImageUpload', () => {
  afterEach(async () => {
    await setSurveyUpdatePermission(true)
  })

  test('Should hide the empty upload without survey update permission', async () => {
    await renderWithProviders(
      <ThemeOptionsImageUpload noPermissionDisabled={true} />
    )
    await setSurveyUpdatePermission(false)

    expect(
      screen.queryByText('Drop image here or click here to select a file')
    ).toBeNull()
  })

  test('Should hide the empty upload without permission also when it is disabled', async () => {
    await renderWithProviders(
      <ThemeOptionsImageUpload
        noPermissionDisabled={true}
        activeDisabled={true}
      />
    )
    await setSurveyUpdatePermission(false)

    expect(
      screen.queryByText('Drop image here or click here to select a file')
    ).toBeNull()
  })

  test('Should keep the empty upload visible but disabled for other reasons', async () => {
    await renderWithProviders(<ThemeOptionsImageUpload disabled={true} />)

    expect(getDropZone()).toHaveClass('disabled')
  })

  test('Should allow the upload with survey update permission', async () => {
    await renderWithProviders(
      <ThemeOptionsImageUpload noPermissionDisabled={true} />
    )
    await setSurveyUpdatePermission(true)

    expect(getDropZone()).not.toHaveClass('disabled')
  })
})
