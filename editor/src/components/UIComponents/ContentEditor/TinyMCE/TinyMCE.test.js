import React from 'react'
import { act, render } from '@testing-library/react'

import { TinyMCE } from './TinyMCE'

// The props the TinyMCE component got, to drive it like the real editor
const mockEditorProps = {}

jest.mock('@tinymce/tinymce-react', () => ({
  Editor: (props) => {
    Object.assign(mockEditorProps, props)
    return null
  },
}))
// The content editor's plugin slot, e.g. the cloud's AI menu: Changes the text
const mockSlotProps = {}
jest.mock('plugins/PluginSlot', () => ({
  PluginSlot: (props) => {
    Object.assign(mockSlotProps, props)
    return null
  },
}))
// The toolbar's HTML editor: Opened through the ref the toolbar gets
const mockToolbar = {}
jest.mock('./toolbarActions', () => ({
  toolbarActions: (editor, openHtmlEditorRef) => {
    mockToolbar.openHtmlEditorRef = openHtmlEditorRef
  },
}))
jest.mock('./mceToolbar', () => ({ mceToolbar: () => {} }))
const mockHtmlPopup = jest.fn()
jest.mock('helpers', () => ({
  ...jest.requireActual('helpers'),
  htmlPopup: (...args) => mockHtmlPopup(...args),
}))

const renderEditor = (handleOnChange) => {
  render(
    <TinyMCE
      testId="editor"
      value="Saved text"
      handleOnChange={handleOnChange}
      onFocus={() => {}}
      onBlur={() => {}}
    />
  )
  const editor = {
    setContent: jest.fn(),
    getBody: () => document.createElement('div'),
    focus: jest.fn(),
  }
  act(() => mockEditorProps.onInit({}, editor))
  mockEditorProps.init.setup({ on: () => {} })
  act(() => mockEditorProps.onFocus())
  return editor
}

describe('TinyMCE', () => {
  // E.g. the permission was taken away while typing: Nothing was saved
  test('Shows the saved text again when the change is refused', () => {
    const editor = renderEditor(() => false)

    act(() => mockEditorProps.onEditorChange('Typed text'))

    expect(editor.setContent).toHaveBeenCalledWith('Saved text')
  })

  test('Keeps an accepted change', () => {
    const handleOnChange = jest.fn()
    const editor = renderEditor(handleOnChange)

    act(() => mockEditorProps.onEditorChange('Typed text'))

    expect(handleOnChange).toHaveBeenCalledWith('Typed text')
    expect(editor.setContent).not.toHaveBeenCalled()
  })

  // E.g. the cloud's AI menu writing generated text
  test('Shows the saved text again when a change of the plugin slot is refused', () => {
    const editor = renderEditor(() => false)

    act(() => mockSlotProps.onChange('Generated text'))

    expect(editor.setContent).toHaveBeenCalledWith('Saved text')
    expect(mockSlotProps.value).toBe('Saved text')
  })

  test('Shows the saved text again when HTML saved in the HTML editor is refused', async () => {
    const editor = renderEditor(() => false)
    const codeMirror = document.createElement('div')
    codeMirror.id = 'code-mirror'
    codeMirror.dataset.value = '<p>Edited HTML</p>'
    document.body.appendChild(codeMirror)
    mockHtmlPopup.mockResolvedValue({ isConfirmed: true })

    await act(async () => mockToolbar.openHtmlEditorRef.current())

    expect(editor.setContent).toHaveBeenCalledWith('Saved text')
    codeMirror.remove()
  })

  test('Keeps HTML saved in the HTML editor when it is accepted', async () => {
    const handleOnChange = jest.fn()
    renderEditor(handleOnChange)
    const codeMirror = document.createElement('div')
    codeMirror.id = 'code-mirror'
    codeMirror.dataset.value = '<p>Edited HTML</p>'
    document.body.appendChild(codeMirror)
    mockHtmlPopup.mockResolvedValue({ isConfirmed: true })

    await act(async () => mockToolbar.openHtmlEditorRef.current())

    expect(handleOnChange).toHaveBeenCalledWith('<p>Edited HTML</p>')
    expect(mockEditorProps.initialValue).toBe('<p>Edited HTML</p>')
    codeMirror.remove()
  })
})
