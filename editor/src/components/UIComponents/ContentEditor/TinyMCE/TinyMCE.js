import React, { useEffect, useMemo, useReducer, useRef, useState } from 'react'
import { Editor } from '@tinymce/tinymce-react'
import {
  decodeExpressionsFromEditor,
  encodeExpressionsForEditor,
  htmlPopup,
  RandomNumber,
  removePlaceholderBadges,
  wrapPlaceholdersInBadges,
} from 'helpers'
import beautify from 'js-beautify'

import { CodeEditor } from '../CodeEditor/CodeEditor'
import { mceToolbar } from './mceToolbar'
import { toolbarActions } from './toolbarActions'
import { PluginSlot } from 'plugins/PluginSlot'
import { PLUGIN_SLOTS } from 'plugins/slots'

const FORCED_ROOT_BLOCK = 'p'

export const TinyMCE = ({
  testId,
  disabled = false,
  onBlur,
  onFocus,
  onKeyDown = () => {},
  handleOnChange,
  placeholder,
  value = '',
  focus,
  showToolbar = false,
  questionNumber,
  codeToQuestion = [],
  attributeDescriptions = {},
  surveyHeader = false,
  language,
}) => {
  const editorRef = useRef(null)
  const [firstLoad, setFirstLoad] = useState(true)
  const [isDisabled, setIsDisabled] = useState(disabled)
  const [editorValue, setEditorValue] = useState(
    wrapPlaceholdersInBadges(value)
  )
  const [isFocused, setIsFocused] = useState(false)
  const codeToQuestionRef = useRef(codeToQuestion)
  const attributeDescriptionsRef = useRef(attributeDescriptions)
  const editorValueRef = useRef(editorValue)
  // Rerenders the plugin slot with the typed text. Text that shared/isEditorCommand marks as an editor command
  // isn't saved, so no new value from outside rerenders the editor.
  // A counter, as the typed text can equal the text of an earlier render.
  const [, rerenderPluginSlot] = useReducer((count) => count + 1, 0)

  // Replaces the text from outside the editor (HTML popup, editor plugin). Typing doesn't update editorValue, so
  // when the new text equals it (e.g. "/" replaced by the text it had before), the state doesn't change and
  // the editor would keep showing the typed text: its content is set directly.
  const setText = (newValue) => {
    setEditorValue(newValue)
    editorRef.current?.setContent(encodeExpressionsForEditor(newValue))
    handleOnChange(newValue, { typed: false })
    editorValueRef.current = newValue
  }

  const openHtmlEditorRef = useRef()
  // If we don't use a ref, the value will be outdated and things will break.
  openHtmlEditorRef.current = () => {
    const currentHtml = editorValueRef.current

    const formattedHTML = beautify.html(currentHtml, {
      indent_size: 2,
      wrap_line_length: 120,
      preserve_newlines: true,
    })

    htmlPopup({
      title: t('Edit question using HTML'),
      html: (
        <CodeEditor
          title={t('Use custom HTML to edit and format your question text.')}
          className="html-editor"
          value={formattedHTML}
        />
      ),
      showCloseButton: true,
      showCancelButton: true,
      showConfirmButton: true,
      confirmButtonText: 'Save',
      cancelButtonText: 'Cancel',
      containerClass: 'html-editor-popup',
    }).then((result) => {
      if (result.isConfirmed) {
        setText(document.getElementById('code-mirror').dataset.value)
      }
    })
  }

  const id = useMemo(() => {
    return `${RandomNumber(0, 99999)}-${RandomNumber(0, 99999)}-${RandomNumber(0, 99999)}`
  }, [])

  const onEditorChange = (content) => {
    if (firstLoad || disabled || !isFocused) {
      return
    }

    const newValue = decodeExpressionsFromEditor(content)
    handleOnChange(newValue)
    editorValueRef.current = newValue
    rerenderPluginSlot()
  }

  const updateTitle = (newValue) => {
    if (firstLoad || disabled) {
      return
    }
    setText(newValue)
  }

  const normalizeContent = () => {
    if (isFocused) {
      return
    }

    const normalizedContent = removePlaceholderBadges(editorValueRef.current)

    setEditorValue(normalizedContent)
  }

  const transformTokensToBadges = () => {
    if (isFocused) {
      return
    }

    const transformedContent = wrapPlaceholdersInBadges(editorValueRef.current)

    setEditorValue(transformedContent)
  }

  const handleOnFocus = () => {
    setIsDisabled(false)
    setIsFocused(true)
    normalizeContent()
    onFocus()
  }

  const handleOnBlur = () => {
    setIsDisabled(disabled || false)
    setIsFocused(false)
    transformTokensToBadges()
    onBlur()
  }

  useEffect(() => {
    codeToQuestionRef.current = codeToQuestion
    attributeDescriptionsRef.current = attributeDescriptions
  }, [codeToQuestion, attributeDescriptions])

  useEffect(() => {
    if (editorRef.current) {
      if (firstLoad) {
        setFirstLoad(false)
      }

      if (focus) {
        editorRef.current.focus()
      }
    }
  }, [editorRef.current])

  return (
    <>
      <Editor
        onInit={(evt, editor) => {
          editorRef.current = editor
          setFirstLoad(false)
          const contentArea = editor.getBody()
          contentArea.setAttribute('data-testid', testId)
        }}
        tinymceScriptSrc={`${process.env.PUBLIC_URL}/tinymce/js/tinymce/tinymce.min.js`}
        onEditorChange={onEditorChange}
        id={id}
        disabled={isDisabled}
        initialValue={encodeExpressionsForEditor(editorValue)}
        onFocus={handleOnFocus}
        onBlur={handleOnBlur}
        onMouseEnter={normalizeContent}
        onMouseLeave={transformTokensToBadges}
        init={{
          setup: (editor) => {
            mceToolbar(editor)
            editor.on('keydown', onKeyDown)
            toolbarActions(
              editor,
              openHtmlEditorRef,
              codeToQuestionRef,
              attributeDescriptionsRef,
              questionNumber,
              language,
              surveyHeader
            )
          },
          placeholder,
          menubar: false,
          branding: false,
          inline: true,
          license_key: 'gpl',
          valid_elements: '*[*]',
          valid_styles: '*[*]',
          formats: {
            underline: { inline: 'u', exact: true },
          },
          plugins: ['link'],
          // Pasted or dropped image files would otherwise be embedded as huge base64 data URIs into the text
          paste_data_images: false,
          verify_html: false,
          entity_encoding: 'raw',
          disabled,
          toolbar: showToolbar
            ? 'alignmentMenu customBold customItalic customUnderline link toolbarActions'
            : false,
          selector: id,
          forced_root_block: FORCED_ROOT_BLOCK,
        }}
      />
      <PluginSlot
        slotName={PLUGIN_SLOTS.CONTENT_EDITOR}
        // Tells the plugin which field it belongs to (e.g. "question-content-editor" for the question title).
        testId={testId}
        value={editorValueRef.current}
        onChange={updateTitle}
        focused={isFocused}
      />
    </>
  )
}
