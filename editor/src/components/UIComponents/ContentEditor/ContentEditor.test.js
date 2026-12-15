// Import shared mocks
import 'tests/mocks'

import React from 'react'
import { act, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

import { renderWithProviders } from 'tests/testUtils'
import { ContentEditor } from './ContentEditor'

// Whether a text is an editor command; the core default says no.
const mockEditorCommand = { isCommand: () => false }
jest.mock('shared/isEditorCommand', () => ({
  isEditorCommand: (value) => mockEditorCommand.isCommand(value),
}))

// The props of the editor plugin slot.
const mockSlot = {}
jest.mock('plugins/PluginSlot', () => ({
  PluginSlot: (props) => {
    Object.assign(mockSlot, props)
    return null
  },
}))

jest.mock('./TinyMCE/TinyMCE', () => {
  const React = require('react')

  return {
    TinyMCE: ({ testId = 'content-editor' }) =>
      React.createElement('div', {
        'data-testid': `${testId}-tinymce`,
      }),
  }
})

describe('ContentEditor', () => {
  afterEach(() => {
    mockEditorCommand.isCommand = () => false
  })

  // The user types "/" in front of the existing text.
  const typeSlashInFront = async (update) => {
    // The test wrapper replaces the update prop of its direct child.
    const Editor = () => (
      <ContentEditor
        testId="content-editor"
        value="Old title"
        update={update}
      />
    )
    await renderWithProviders(<Editor />)
    const contentEditor = await screen.findByTestId('content-editor')
    await userEvent.type(contentEditor, '/', {
      initialSelectionStart: 0,
      initialSelectionEnd: 0,
    })
    return contentEditor
  }

  test('Saves a typed slash when it is no editor command', async () => {
    const update = jest.fn()
    await typeSlashInFront(update)

    expect(update).toHaveBeenLastCalledWith('/Old title')
  })

  test('Does not save the text while it is an editor command', async () => {
    mockEditorCommand.isCommand = (value) => value.startsWith('/')
    const update = jest.fn()
    const contentEditor = await typeSlashInFront(update)

    expect(contentEditor.innerHTML).toBe('/Old title')
    expect(update).not.toHaveBeenCalled()
  })

  test('Gives the editor plugins the typed command although it is not saved', async () => {
    mockEditorCommand.isCommand = (value) => value.startsWith('/')
    await typeSlashInFront(jest.fn())

    expect(mockSlot.value).toBe('/Old title')
    expect(mockSlot.focused).toBe(true)
  })

  test('Keeps the typed command after the editor plugin takes the focus', async () => {
    mockEditorCommand.isCommand = (value) => value.startsWith('/')
    const contentEditor = await typeSlashInFront(jest.fn())

    act(() => contentEditor.blur())

    expect(contentEditor.innerHTML).toBe('/Old title')
    expect(mockSlot.value).toBe('/Old title')
  })

  test('Saves a text an editor plugin sets, also when it starts like a command', async () => {
    mockEditorCommand.isCommand = (value) => value.startsWith('/')
    const update = jest.fn()
    await typeSlashInFront(update)

    act(() => mockSlot.onChange('/api/v2 endpoints'))

    expect(update).toHaveBeenLastCalledWith('/api/v2 endpoints')
  })

  test('Tells the editor plugins which field they belong to', async () => {
    await typeSlashInFront(jest.fn())

    expect(mockSlot.testId).toBe('content-editor')
  })

  test('Saves edits of a saved text that starts like a command', async () => {
    // e.g. an imported title "/api/v2 endpoints": it is content, not a command just typed.
    mockEditorCommand.isCommand = (value) => value.startsWith('/')
    const update = jest.fn()
    const Editor = () => (
      <ContentEditor
        testId="content-editor"
        value="/api/v2 endpoints"
        update={update}
      />
    )
    await renderWithProviders(<Editor />)
    const contentEditor = await screen.findByTestId('content-editor')

    await userEvent.type(contentEditor, ' (beta)')

    expect(update).toHaveBeenLastCalledWith('/api/v2 endpoints (beta)')
  })

  test('Should have the value "random text 123"', async () => {
    await renderWithProviders(
      <ContentEditor testId="content-editor" placeholder="Enter your comment" />
    )

    const contentEditor = screen.getByTestId('content-editor')

    await userEvent.type(contentEditor, 'random text 123')

    expect(contentEditor.innerHTML).toBe('random text 123')
  })

  test('Should keep the edited value after blurring and focusing again', async () => {
    const ControlledEditor = () => {
      const [value, setValue] = React.useState('Old title')

      return (
        <ContentEditor
          testId="content-editor"
          value={value}
          update={setValue}
        />
      )
    }

    await renderWithProviders(<ControlledEditor />)

    const contentEditor = screen.getByTestId('content-editor')

    await userEvent.click(contentEditor)
    await userEvent.clear(contentEditor)
    await userEvent.type(contentEditor, 'New title')
    act(() => contentEditor.blur())
    act(() => contentEditor.focus())

    expect(contentEditor.innerHTML).toBe('New title')
  })

  test('Should render TinyMCE when toolbar is enabled', async () => {
    await renderWithProviders(
      <ContentEditor
        testId="content-editor"
        placeholder="Enter your comment"
        showToolbar={true}
      />
    )

    expect(screen.getByTestId('content-editor-tinymce')).toBeInTheDocument()
  })
})
