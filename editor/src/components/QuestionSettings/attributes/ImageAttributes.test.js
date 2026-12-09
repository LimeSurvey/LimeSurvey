import { fireEvent, screen } from '@testing-library/react'

import 'tests/mocks'
import {
  renderWithProviders,
  setAppState,
  setSurveyUpdatePermission,
} from 'tests/testUtils'
import { STATES } from 'helpers'
import { PermissionArea } from 'providers/PermissionArea'

import { ImageAttributes } from './ImageAttributes'

const getDropZone = () =>
  screen.getByTestId('add-image-or-video').querySelector('.dropzone')

describe('ImageAttributes', () => {
  afterEach(async () => {
    await setSurveyUpdatePermission(true)
  })

  test('Should hide the empty image upload without survey update permission', async () => {
    await renderWithProviders(<ImageAttributes noPermissionDisabled={true} />)
    await setSurveyUpdatePermission(false)

    expect(screen.queryByTestId('add-image-or-video')).toBeNull()
  })

  test('Should leave no divider behind when the empty image upload is hidden', async () => {
    await renderWithProviders(
      <ImageAttributes noPermissionDisabled={true} isSimpleSettings={true} />
    )
    await setSurveyUpdatePermission(false)

    expect(document.querySelector('hr')).toBeNull()
  })

  test('Should hide the empty image upload without permission also when it is disabled', async () => {
    await renderWithProviders(
      <ImageAttributes noPermissionDisabled={true} activeDisabled={true} />
    )
    await setSurveyUpdatePermission(false)

    expect(screen.queryByTestId('add-image-or-video')).toBeNull()
  })

  test('Should keep the empty image upload visible but disabled for other reasons', async () => {
    await renderWithProviders(<ImageAttributes disabled={true} />)

    expect(getDropZone()).toHaveClass('disabled')
  })

  test('Should allow the image upload with survey update permission', async () => {
    await renderWithProviders(<ImageAttributes noPermissionDisabled={true} />)
    await setSurveyUpdatePermission(true)

    expect(getDropZone()).not.toHaveClass('disabled')
  })

  test('Should hide the image actions without survey update permission', async () => {
    await renderWithProviders(
      <ImageAttributes
        value={JSON.stringify({ image_path: '/upload/image.png' })}
        noPermissionDisabled={true}
      />
    )
    await setSurveyUpdatePermission(true)
    expect(
      screen.getByRole('button', { name: 'Replace image' })
    ).toBeInTheDocument()

    await setSurveyUpdatePermission(false)

    expect(screen.queryByRole('button', { name: 'Replace image' })).toBeNull()
    expect(screen.queryByTestId('image-or-video-edit-delete')).toBeNull()
  })

  test('Should show the image settings disabled without survey update permission', async () => {
    await renderWithProviders(
      <ImageAttributes
        value={JSON.stringify({
          image_path: '/upload/image.png',
          image_alt_text: 'A lime',
        })}
        noPermissionDisabled={true}
      />
    )
    await setSurveyUpdatePermission(false)

    // Read-only keeps the alt text selectable, so it can be copied
    expect(screen.getByTestId('alt-text')).toHaveAttribute('readonly')
    expect(screen.getByTestId('alt-text')).toBeEnabled()
    expect(screen.getByText('Opacity')).toBeInTheDocument()
    expect(screen.getByText('Alt text')).toBeInTheDocument()
    screen
      .getAllByRole('slider')
      .forEach((slider) =>
        expect(slider).toHaveAttribute('aria-disabled', 'true')
      )
    screen
      .getAllByRole('radio')
      .forEach((radio) => expect(radio).toBeDisabled())
  })
})

// E.g. the welcome image: The settings lock by the survey settings permission,
// but uploading adds a file to the survey, which needs the survey content
// permission, as the server checks
describe('ImageAttributes in the survey settings', () => {
  afterEach(async () => {
    await setSurveyUpdatePermission(true)
    await setAppState(STATES.HAS_SURVEY_SETTINGS_UPDATE_PERMISSION, true)
  })

  const image = JSON.stringify({
    image_path: '/upload/image.png',
    image_alt_text: 'A lime',
  })
  const renderInSettings = (value, update = jest.fn()) =>
    renderWithProviders(
      <div>
        <PermissionArea
          permission={STATES.HAS_SURVEY_SETTINGS_UPDATE_PERMISSION}
        >
          <ImageAttributes
            value={value}
            update={update}
            noPermissionDisabled={true}
          />
        </PermissionArea>
      </div>
    )

  test('Should allow the upload with both permissions', async () => {
    await renderInSettings()

    expect(getDropZone()).not.toHaveClass('disabled')
  })

  test('Should hide the empty upload without the survey content permission', async () => {
    await renderInSettings()
    await setSurveyUpdatePermission(false)

    expect(screen.queryByTestId('add-image-or-video')).toBeNull()
  })

  test('Should not offer to replace a set image without the survey content permission', async () => {
    await renderInSettings(image)
    await setSurveyUpdatePermission(false)

    expect(screen.queryByRole('button', { name: 'Replace image' })).toBeNull()
  })

  // Removing and the other image options only change the survey setting
  test('Should let a set image be removed and changed without the survey content permission', async () => {
    const update = jest.fn()
    await renderInSettings(image, update)
    await setSurveyUpdatePermission(false)

    expect(screen.getByTestId('alt-text')).not.toHaveAttribute('readonly')
    fireEvent.click(screen.getByRole('button', { name: 'Delete image' }))

    expect(update).toHaveBeenCalled()
  })

  test('Should lock a set image without the survey settings permission', async () => {
    await renderInSettings(image)
    await setAppState(STATES.HAS_SURVEY_SETTINGS_UPDATE_PERMISSION, false)

    expect(screen.queryByRole('button', { name: 'Delete image' })).toBeNull()
    expect(screen.getByTestId('alt-text')).toHaveAttribute('readonly')
  })
})
