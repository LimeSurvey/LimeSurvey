import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

import 'tests/mocks'

import { TextArea } from './TextArea'

global.t = (key) => key

describe('TextArea', () => {
  test('Should be named by its label', () => {
    render(<TextArea labelText="Description" value="Some text" />)

    expect(screen.getByLabelText('Description')).toHaveValue('Some text')
  })

  test('Should give each text area its own id', () => {
    render(
      <>
        <TextArea labelText="Title" value="" />
        <TextArea labelText="Description" value="" />
      </>
    )

    expect(screen.getByLabelText('Title').id).not.toBe(
      screen.getByLabelText('Description').id
    )
  })

  // E.g. a text that is only shown, but should stay selectable to copy it
  test('Should be read-only, not disabled', () => {
    render(<TextArea labelText="Title" value="Some text" readOnly={true} />)

    expect(screen.getByLabelText('Title')).toHaveAttribute('readonly')
    expect(screen.getByLabelText('Title')).toBeEnabled()
  })

  // Faded and without mouse events, the text could neither be read well,
  // nor selected, nor show the tooltip
  test('Should not fade a read-only text area', () => {
    render(<TextArea labelText="Title" value="Some text" readOnly={true} />)

    expect(screen.getByLabelText('Title')).not.toHaveClass('disabled')
  })

  test('Should explain why a read-only text area is locked', async () => {
    render(<TextArea labelText="Title" value="Some text" readOnly={true} />)

    await userEvent.hover(screen.getByLabelText('Title'))

    expect(await screen.findByText('No permission.')).toBeInTheDocument()
  })

  test('Should be disabled when disabled is set', () => {
    render(<TextArea labelText="Title" value="" disabled={true} />)

    expect(screen.getByLabelText('Title')).toBeDisabled()
  })
})
