import React, { useEffect, useMemo, useRef, useState } from 'react'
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

  /**
   * Hands a change on, unless it was refused, e.g. because the permission was
   * taken away while editing: Nothing was saved then, so the saved text is
   * shown again.
   * @param {string} newValue The changed text.
   * @returns {boolean} Whether the change was accepted.
   */
  const applyChange = (newValue) => {
    if (handleOnChange(newValue) === false) {
      editorRef.current?.setContent(encodeExpressionsForEditor(value))
      editorValueRef.current = value
      return false
    }
    editorValueRef.current = newValue
    return true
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
        const newHtmlContent =
          document.getElementById('code-mirror').dataset.value

        if (applyChange(newHtmlContent)) {
          setEditorValue(newHtmlContent)
        }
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

    applyChange(decodeExpressionsFromEditor(content))
  }

  const updateTitle = (newValue) => {
    if (firstLoad || disabled) {
      return
    }
    if (applyChange(newValue)) {
      setEditorValue(newValue)
    }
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

  // E.g. the permission check granted or took away the permission while the
  // editor is open: Unlock or lock it without a reload
  useEffect(() => {
    setIsDisabled(disabled || false)
  }, [disabled])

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
        value={editorValueRef.current}
        onChange={updateTitle}
        focused={isFocused}
      />
    </>
  )
}
