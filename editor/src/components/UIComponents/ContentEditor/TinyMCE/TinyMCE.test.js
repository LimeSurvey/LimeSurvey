// Import shared mocks
import 'tests/mocks'

import React from 'react'
import { act, fireEvent, render, screen } from '@testing-library/react'

import { TinyMCE } from './TinyMCE'

// The editor instance, the props of the content editor plugin slot of the last render and the function that
// opens the HTML popup of the toolbar.
const mockTinyMCE = { editor: null }
const mockSlot = { props: null }
const mockToolbar = { openHtmlEditorRef: null }

// Stand-in for the TinyMCE React wrapper. Like the real one (@tinymce/tinymce-react), it resets
// the content only when the initialValue prop changes, and reports content changes through
// onEditorChange.
jest.mock('@tinymce/tinymce-react', () => {
  const React = require('react')

  return {
    Editor: ({
      initialValue,
      init,
      onInit,
      onEditorChange,
      onFocus,
      onBlur,
      onMouseLeave,
    }) => {
      const [content, setContentState] = React.useState(initialValue)
      const contentRef = React.useRef(initialValue)
      const onEditorChangeRef = React.useRef(onEditorChange)
      onEditorChangeRef.current = onEditorChange
      const previousInitialValue = React.useRef(initialValue)

      const editor = React.useMemo(
        () => ({
          setContent: (newContent) => {
            if (newContent === contentRef.current) {
              return
            }
            contentRef.current = newContent
            setContentState(newContent)
            onEditorChangeRef.current?.(newContent)
          },
          getContent: () => contentRef.current,
          getBody: () => ({ setAttribute: () => {} }),
          on: () => {},
          focus: () => {},
        }),
        []
      )

      React.useEffect(() => {
        mockTinyMCE.editor = editor
        init?.setup?.(editor)
        onInit?.(null, editor)
      }, [])

      React.useEffect(() => {
        if (initialValue !== previousInitialValue.current) {
          previousInitialValue.current = initialValue
          editor.setContent(initialValue)
        }
      }, [initialValue])

      return React.createElement('div', {
        'data-testid': 'tinymce-content',
        'tabIndex': 0,
        onFocus,
        onBlur,
        onMouseLeave,
        'dangerouslySetInnerHTML': { __html: content },
      })
    },
  }
})

jest.mock('./toolbarActions', () => ({
  toolbarActions: (editor, openHtmlEditorRef) => {
    mockToolbar.openHtmlEditorRef = openHtmlEditorRef
  },
}))

jest.mock('./mceToolbar', () => ({ mceToolbar: () => {} }))

// The HTML popup is saved with the HTML in mockPopup.html, which the popup's code editor holds.
const mockPopup = {
  html: '',
  save: () => {
    document.getElementById('code-mirror')?.remove()
    const codeMirror = document.createElement('div')
    codeMirror.id = 'code-mirror'
    codeMirror.dataset.value = mockPopup.html
    document.body.appendChild(codeMirror)
    return Promise.resolve({ isConfirmed: true })
  },
}
jest.mock('helpers', () => ({
  ...jest.requireActual('helpers'),
  htmlPopup: () => mockPopup.save(),
}))

jest.mock('plugins/PluginSlot', () => ({
  PluginSlot: (props) => {
    mockSlot.props = props
    return null
  },
}))

describe('TinyMCE', () => {
  const renderEditor = (handleOnChange) =>
    render(
      <TinyMCE
        testId="content-editor"
        value="Old title"
        handleOnChange={handleOnChange}
        onFocus={() => {}}
        onBlur={() => {}}
      />
    )

  // The user replaces the text with "/" to open an editor plugin, then the plugin sets its result.
  const typeSlashThenApplyAiText = (aiText) => {
    fireEvent.focus(screen.getByTestId('tinymce-content'))
    act(() => mockTinyMCE.editor.setContent('/'))
    act(() => mockSlot.props.onChange(aiText))
  }

  test('Shows the plugin text when it differs from the text before', () => {
    const handleOnChange = jest.fn()
    renderEditor(handleOnChange)

    typeSlashThenApplyAiText('New title')

    expect(screen.getByTestId('tinymce-content')).toHaveTextContent(
      /^New title$/
    )
    expect(handleOnChange).toHaveBeenLastCalledWith('New title', {
      typed: false,
    })
  })

  test('Shows the plugin text instead of the slash when it equals the text before', () => {
    const handleOnChange = jest.fn()
    renderEditor(handleOnChange)

    typeSlashThenApplyAiText('Old title')

    expect(screen.getByTestId('tinymce-content')).toHaveTextContent(
      /^Old title$/
    )
    expect(handleOnChange).toHaveBeenLastCalledWith('Old title', {
      typed: false,
    })
  })

  test('Gives the editor plugins every typed text, also when the parent does not rerender', () => {
    // An editor command (e.g. "/") isn't saved, so nothing rerenders the editor from outside.
    renderEditor(jest.fn())
    fireEvent.focus(screen.getByTestId('tinymce-content'))

    act(() => mockTinyMCE.editor.setContent('/'))
    expect(mockSlot.props.value).toBe('/')

    act(() => mockTinyMCE.editor.setContent('Old title'))
    expect(mockSlot.props.value).toBe('Old title')

    act(() => mockTinyMCE.editor.setContent('/'))
    expect(mockSlot.props.value).toBe('/')
  })

  test('Gives the editor plugins a slash typed again after a plugin removed it', () => {
    renderEditor(jest.fn())
    fireEvent.focus(screen.getByTestId('tinymce-content'))

    act(() => mockTinyMCE.editor.setContent('/'))
    // The editor plugin takes the focus, and removes the slash when the user clicks the field again.
    fireEvent.blur(screen.getByTestId('tinymce-content'))
    act(() => mockSlot.props.onChange(''))
    fireEvent.focus(screen.getByTestId('tinymce-content'))
    expect(mockSlot.props.value).toBe('')

    act(() => mockTinyMCE.editor.setContent('/'))
    expect(mockSlot.props.value).toBe('/')
  })

  test('Shows the HTML saved in the popup when it equals the text before typing', async () => {
    const handleOnChange = jest.fn()
    renderEditor(handleOnChange)

    // The user types, then restores the original text in the HTML popup.
    fireEvent.focus(screen.getByTestId('tinymce-content'))
    act(() => mockTinyMCE.editor.setContent('Old title, edited'))
    mockPopup.html = 'Old title'
    await act(async () => mockToolbar.openHtmlEditorRef.current())

    expect(screen.getByTestId('tinymce-content')).toHaveTextContent(
      /^Old title$/
    )
    expect(handleOnChange).toHaveBeenLastCalledWith('Old title', {
      typed: false,
    })
  })

  test('Tells the editor plugins which field they belong to', () => {
    renderEditor(jest.fn())

    expect(mockSlot.props.testId).toBe('content-editor')
  })

  test('Reports the HTML saved in the popup as not typed', async () => {
    // A text that starts like an editor command (e.g. "/") is saved when it doesn't come from typing.
    const handleOnChange = jest.fn()
    renderEditor(handleOnChange)

    mockPopup.html = '/api/v2 endpoints'
    await act(async () => mockToolbar.openHtmlEditorRef.current())

    expect(handleOnChange).toHaveBeenLastCalledWith('/api/v2 endpoints', {
      typed: false,
    })
  })
})
