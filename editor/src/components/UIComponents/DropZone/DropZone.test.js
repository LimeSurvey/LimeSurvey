// Import shared mocks
import 'tests/mocks'

import { renderWithProviders } from 'tests/testUtils'
import { DropZone } from './DropZone'
import { act, fireEvent, screen } from '@testing-library/react'
import { useState } from 'react'
import userEvent from '@testing-library/user-event'
import { getNoAnswerLabel } from 'helpers'

// jsdom does not implement URL.createObjectURL / revokeObjectURL
beforeAll(() => {
  global.URL.createObjectURL = jest.fn(() => 'blob:mock-url')
  global.URL.revokeObjectURL = jest.fn()
})

// Locks the drop zone while it is shown, e.g. when the permissions reload
let mockDisable
const LockableDropZone = ({ onDelete }) => {
  const [disabled, setDisabled] = useState(false)
  mockDisable = () => setDisabled(true)
  return (
    <DropZone
      previewUrlInit="/upload/image.png"
      disabled={disabled}
      onDelete={onDelete}
    />
  )
}

describe('DropZone', () => {
  test('Should render DropZone with a label', async () => {
    await renderWithProviders(
      <DropZone
        labelText="Drop zone label"
        image={getNoAnswerLabel(true)}
        onReaderResult={() => {}}
      />
    )

    const dropzone = screen.getByTestId('dropzone')
    const input = dropzone.querySelector('input')
    const label = dropzone.querySelector('label')

    expect(dropzone).toBeInTheDocument()
    expect(input).toBeInTheDocument()
    expect(label).toHaveTextContent('Drop zone label')
  })

  test('Should handle upload', async () => {
    await renderWithProviders(
      <DropZone
        labelText="Drop zone label"
        image={getNoAnswerLabel(true)}
        onReaderResult={() => {}}
      />
    )

    const dropzone = screen.getByTestId('dropzone')
    const input = dropzone.querySelector('input')

    const file = new File(['image'], 'image.png', { type: 'image/png' })
    await userEvent.upload(input, file)
    expect(input.files[0]).toStrictEqual(file)
    expect(input.files.item(0)).toStrictEqual(file)
    expect(input.files).toHaveLength(1)
  })

  test('Should not offer to delete the image while disabled', async () => {
    await renderWithProviders(
      <DropZone previewUrlInit="/upload/image.png" disabled={true} />
    )

    await userEvent.hover(screen.getByRole('img'))

    expect(document.querySelector('.image-handle-btn-wrapper')).toHaveClass(
      'd-none'
    )
  })

  test('Should offer to delete the image on hover while enabled', async () => {
    await renderWithProviders(<DropZone previewUrlInit="/upload/image.png" />)

    await userEvent.hover(screen.getByRole('img'))

    expect(document.querySelector('.image-handle-btn-wrapper')).not.toHaveClass(
      'd-none'
    )
  })

  test('Should stop offering to delete the image once it is disabled on hover', async () => {
    const onDelete = jest.fn()
    await renderWithProviders(<LockableDropZone onDelete={onDelete} />)
    await userEvent.hover(screen.getByRole('img'))

    await act(async () => mockDisable())

    expect(document.querySelector('.image-handle-btn-wrapper')).toHaveClass(
      'd-none'
    )
    // Hidden, but still in the page: A click must not delete either
    fireEvent.click(screen.getByRole('button', { name: 'Delete image' }))
    expect(onDelete).not.toHaveBeenCalled()
    expect(screen.getByRole('img')).toBeInTheDocument()
  })
})
