import { fireEvent, screen } from '@testing-library/react'

import 'tests/mocks'
import {
  renderWithProviders,
  setAppState,
  setSurveyUpdatePermission,
} from 'tests/testUtils'
import { STATES } from 'helpers'
import { PermissionArea } from 'providers/PermissionArea'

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

// Theme options lock by their own permission, but uploading adds a file to the
// survey, which needs the survey content permission, as the server and the
// classic editor check
describe('ThemeOptionsImageUpload in the theme options', () => {
  afterEach(async () => {
    await setSurveyUpdatePermission(true)
    await setAppState(STATES.HAS_THEME_OPTIONS_UPDATE_PERMISSION, true)
  })

  const renderInThemeOptions = (previewUrl, update = jest.fn()) =>
    renderWithProviders(
      <div>
        <PermissionArea permission={STATES.HAS_THEME_OPTIONS_UPDATE_PERMISSION}>
          <ThemeOptionsImageUpload
            noPermissionDisabled={true}
            previewUrl={previewUrl}
            update={update}
            setting={{ keyPath: 'themesettings.brandlogo' }}
          />
        </PermissionArea>
      </div>
    )

  test('Should allow the upload with both permissions', async () => {
    await renderInThemeOptions()

    expect(getDropZone()).not.toHaveClass('disabled')
  })

  test('Should hide the empty upload without the survey content permission', async () => {
    await renderInThemeOptions()
    await setSurveyUpdatePermission(false)

    expect(
      screen.queryByText('Drop image here or click here to select a file')
    ).toBeNull()
  })

  // A locked dropzone can't be reached or opened: It has no tab stop
  test.each([
    [true, '0'],
    [false, null],
  ])(
    'With a set image and survey content permission %s, the upload tab stop is %s',
    async (hasPermission, tabIndex) => {
      await renderInThemeOptions('/upload/surveys/1/images/logo.png')
      await setSurveyUpdatePermission(hasPermission)

      expect(screen.getByTestId('dropzone').getAttribute('tabindex')).toBe(
        tabIndex
      )
    }
  )

  // Removing only changes the theme option: No file is added to the survey
  test('Should let the image be removed without the survey content permission', async () => {
    const update = jest.fn()
    await renderInThemeOptions('/upload/surveys/1/images/logo.png', update)
    await setSurveyUpdatePermission(false)

    fireEvent.click(screen.getByRole('button', { name: 'Delete image' }))

    expect(update).toHaveBeenCalledWith(null, expect.anything())
  })

  test('Should not let the image be removed without the theme options permission', async () => {
    const update = jest.fn()
    await renderInThemeOptions('/upload/surveys/1/images/logo.png', update)
    await setAppState(STATES.HAS_THEME_OPTIONS_UPDATE_PERMISSION, false)

    fireEvent.click(screen.getByRole('button', { name: 'Delete image' }))

    expect(update).not.toHaveBeenCalled()
  })
})
