import CodeMirror from '@uiw/react-codemirror'
import { html } from '@codemirror/lang-html'
import { EditorView } from '@codemirror/view'
import { useEffect, useMemo } from 'react'

// basicSetup (included by @uiw/react-codemirror by default) already provides
// autocompletion, closeBrackets, bracketMatching, and indentOnInput.
// We only need to add the HTML language extension on top.
export const htmlExtensions = [html({ autoCloseTags: true })]

// The colours are CSS variables, the dark mode sets them (themes/dark-mode.scss). The fallbacks are the light mode
const codeEditorTheme = EditorView.theme({
  '&': {
    backgroundColor: 'var(--ls-code-bg, #ffffff)',
    border: '2px solid var(--ls-code-border, #6e748c)',
    borderRadius: '2px',
    padding: '12px 4px',
  },
  '&.cm-focused': {
    outline: 'none',
  },
  '.cm-gutters': {
    backgroundColor: 'var(--ls-code-gutter-bg, #f8f9fa)',
    color: 'var(--ls-code-text, #1E1E1E)',
    border: 'none',
    maxWidth: '24px',
  },
  '.cm-lineNumbers': {
    fontSize: '10px',
    color: 'var(--ls-code-text, #1E1E1E)',
    textAlign: 'center',
  },
  '.cm-gutterElement': {
    display: 'flex',
    justifyContent: 'center',
    alignItems: 'center',
    padding: '0 2px !important',
  },
  '.cm-lineWrapping': {
    padding: '0',
  },
  '.cm-activeLineGutter': {
    backgroundColor: 'var(--ls-code-active-gutter-bg, #dddee8)',
    padding: '0 2px !important',
  },
  '.cm-content': {
    fontSize: '14px',
    color: 'var(--ls-code-text, #1E1E1E)',
  },
  '.cm-selectionBackground': {
    backgroundColor: 'var(--ls-code-selection-bg, #b3d4ff)',
  },
  '&.cm-focused > .cm-scroller > .cm-selectionLayer .cm-selectionBackground': {
    backgroundColor: 'var(--ls-code-selection-bg, #b3d4ff)',
  },
  '.cm-activeLine': {
    backgroundColor: 'var(--ls-code-active-line-bg, #f0f0f090)',
  },
  '.cm-foldGutter': {
    display: 'none',
    width: '0px',
  },
})

export const CodeEditor = ({
  id = 'code-mirror',
  value = '',
  height = '75vh',
  width = '75vw',
  className = 'text-start',
  extensions = htmlExtensions,
  title = '',
  readOnly = false,
  autoFocus = false,
  ariaLabel,
  onChange = (newValue) => {
    document.getElementById(id)?.setAttribute('data-value', newValue)
  },
}) => {
  useEffect(() => {
    document.getElementById(id)?.setAttribute('data-value', value)
  }, [id, value])

  const allExtensions = useMemo(
    () =>
      ariaLabel
        ? [
            ...extensions,
            EditorView.contentAttributes.of({ 'aria-label': ariaLabel }),
          ]
        : extensions,
    [extensions, ariaLabel]
  )

  return (
    <>
      {title && <div className="code-editor-title mb-4 mt-2">{title}</div>}
      <CodeMirror
        id={id}
        value={value}
        height={height}
        width={width}
        className={className}
        theme={codeEditorTheme}
        extensions={allExtensions}
        readOnly={readOnly}
        autoFocus={autoFocus}
        onChange={onChange}
      />
    </>
  )
}
