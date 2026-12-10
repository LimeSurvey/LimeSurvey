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
jest.mock('plugins/PluginSlot', () => ({ PluginSlot: () => null }))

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
})
