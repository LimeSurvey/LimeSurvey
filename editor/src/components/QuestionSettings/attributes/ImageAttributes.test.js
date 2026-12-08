import { screen } from '@testing-library/react'

import 'tests/mocks'
import { renderWithProviders, setSurveyUpdatePermission } from 'tests/testUtils'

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
