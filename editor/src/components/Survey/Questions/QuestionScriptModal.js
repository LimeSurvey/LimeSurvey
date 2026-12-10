import { useEffect, useId, useRef, useState } from 'react'
import { format } from 'util'
import Modal from 'react-bootstrap/Modal'
import { Button } from 'react-bootstrap'
import {
  CheckCircleFill,
  ExclamationTriangleFill,
  InfoCircleFill,
} from 'react-bootstrap-icons'
import { javascript } from '@codemirror/lang-javascript'
import classNames from 'classnames'

import { CodeEditor } from 'components/UIComponents/ContentEditor/CodeEditor/CodeEditor'
import { TooltipContainer } from 'components/TooltipContainer/TooltipContainer'
import { ExpandIcon, EyeIcon } from 'components/icons'
import { FormCheck } from 'components/UIComponents/FormCheck/FormCheck'

const javascriptExtensions = [javascript()]

// The outlined messages of the modal: Saved, not saved, warnings and notes
const StatusAlert = ({ variant, Icon, role, children }) => (
  <div
    className={`alert alert-outline-${variant} question-script-alert d-flex align-items-center gap-2 mb-0`}
    role={role}
  >
    <Icon className="flex-shrink-0" aria-hidden="true" />
    {children}
  </div>
)

const SAVE_STATUS = {
  idle: 'idle',
  saving: 'saving',
  saved: 'saved',
  error: 'error',
}

/**
 * Modal to edit the script of a question in all survey languages. Save keeps the modal open.
 *
 * @param {boolean} show whether the modal is shown
 * @param {function} onClose called by Cancel and the close button: Unsaved changes are discarded
 * @param {{code: string, label: string}[]} languages the survey languages, base language first
 * @param {Object<string, string>} scripts the question's script per language code
 * @param {boolean} sameScript whether the base language's script is used for all languages
 * @param {Object<string, string>} serverScripts the script per language code the server has: A refused script differs and opens as unsaved
 * @param {boolean} serverSameScript the server's "Use for all languages"
 * @param {boolean} readOnly whether the user may only look at the scripts, without saving
 * @param {function(string): string} getPreviewUrl gives the question preview's URL for a language code
 * @param {string} previewWindowName the browser tab of the preview: Previewing again reloads it
 * @param {boolean} canPreview false while the question isn't created on the server yet
 * @param {function} onSave gets the changes as {scripts, sameScript}, only the changed parts, returns a promise that resolves with true for each part the server saved, false for each it refused
 */
export const QuestionScriptModal = ({
  show,
  onClose,
  languages = [],
  scripts = {},
  sameScript = false,
  serverScripts = scripts,
  serverSameScript = sameScript,
  readOnly = false,
  getPreviewUrl,
  previewWindowName,
  canPreview = true,
  onSave,
}) => {
  const idPrefix = useId()
  const titleId = `${idPrefix}-title`
  const fullScreenTitleId = `${idPrefix}-full-screen-title`
  const tabRefs = useRef({})
  const fullScreenButtonRef = useRef(null)
  const isReturningFromFullScreenRef = useRef(false)
  const openingRef = useRef(0)
  const editCountRef = useRef(0)

  const [savedScripts, setSavedScripts] = useState(serverScripts)
  const [draftScripts, setDraftScripts] = useState(scripts)
  const [savedSameScript, setSavedSameScript] = useState(serverSameScript)
  const [draftSameScript, setDraftSameScript] = useState(sameScript)
  const [activeLanguage, setActiveLanguage] = useState(languages[0]?.code)
  const [saveStatus, setSaveStatus] = useState(SAVE_STATUS.idle)
  const [isSaving, setIsSaving] = useState(false)
  const [isFullScreen, setIsFullScreen] = useState(false)
  const [fullScreenScript, setFullScreenScript] = useState('')

  const baseLanguage = languages[0]?.code
  const isBaseLanguage = activeLanguage === baseLanguage
  const activeLanguageLabel = languages.find(
    ({ code }) => code === activeLanguage
  )?.label
  const codeLabel = format(t('Question script – %s'), activeLanguageLabel)

  const isScriptChanged = (code) => {
    const draft = draftScripts[code] ?? ''
    return (
      draft !== (savedScripts[code] ?? '') || draft !== (scripts[code] ?? '')
    )
  }
  const isSameScriptChanged =
    draftSameScript !== savedSameScript || draftSameScript !== sameScript

  const hasUnsavedChanges =
    isSameScriptChanged || languages.some(({ code }) => isScriptChanged(code))

  const isPreviewBlocked = hasUnsavedChanges || !canPreview
  const previewBlockedHint = hasUnsavedChanges
    ? t('You have unsaved changes. Save to preview them.')
    : t('The question is being saved. Try again in a moment.')

  const handlePreview = () => {
    if (isPreviewBlocked) {
      return
    }
    const previewWindow = window.open(
      getPreviewUrl(activeLanguage),
      previewWindowName
    )
    if (previewWindow) {
      previewWindow.opener = null
    }
  }

  const serverValuesRef = useRef({
    scripts: serverScripts,
    sameScript: serverSameScript,
  })
  useEffect(() => {
    const previous = serverValuesRef.current
    serverValuesRef.current = {
      scripts: serverScripts,
      sameScript: serverSameScript,
    }
    const changedScripts = Object.entries(serverScripts).filter(
      ([code, script]) => script !== previous.scripts[code]
    )
    if (changedScripts.length) {
      setSavedScripts((current) => ({
        ...current,
        ...Object.fromEntries(changedScripts),
      }))
    }
    if (serverSameScript !== previous.sameScript) {
      setSavedSameScript(serverSameScript)
    }
  })

  // Every opening starts from the question's scripts, on the base language
  const handleEnter = () => {
    if (isReturningFromFullScreenRef.current) {
      return
    }
    openingRef.current += 1
    setSavedScripts(serverScripts)
    setDraftScripts(scripts)
    setSavedSameScript(serverSameScript)
    setDraftSameScript(sameScript)
    setActiveLanguage(baseLanguage)
    setSaveStatus(SAVE_STATUS.idle)
  }

  const handleSameScriptChange = (checked) => {
    setDraftSameScript(checked)
    editCountRef.current += 1
    setSaveStatus(SAVE_STATUS.idle)
  }

  const handleChange = (value) => {
    editCountRef.current += 1
    setDraftScripts((current) => ({ ...current, [activeLanguage]: value }))
    // The message is about the last save, not the changes since then
    setSaveStatus(SAVE_STATUS.idle)
  }

  const handleSave = async () => {
    const changedScripts = Object.fromEntries(
      languages
        .filter(({ code }) => isScriptChanged(code))
        .map(({ code }) => [code, draftScripts[code] ?? ''])
    )

    const changes = {}
    if (Object.keys(changedScripts).length) {
      changes.scripts = changedScripts
    }
    if (isSameScriptChanged) {
      changes.sameScript = draftSameScript
    }

    if (!Object.keys(changes).length) {
      setSaveStatus(SAVE_STATUS.saved)
      return
    }

    const opening = openingRef.current
    const editCount = editCountRef.current
    setSaveStatus(SAVE_STATUS.saving)
    setIsSaving(true)
    try {
      const saved = await onSave(changes)
      if (opening !== openingRef.current) {
        return
      }
      const isSaved = Object.values(saved).every(Boolean)
      // Each part the server saved is the new saved state, also when the
      // other part was refused: Changing it back must be sent again
      if (saved.scripts) {
        setSavedScripts((current) => ({ ...current, ...changedScripts }))
      }
      if (saved.sameScript) {
        setSavedSameScript(changes.sameScript)
      }
      if (!isSaved) {
        setSaveStatus(SAVE_STATUS.error)
      } else if (editCount === editCountRef.current) {
        setSaveStatus(SAVE_STATUS.saved)
      }
    } catch (error) {
      // A failed save has no reason, a crash while saving has one
      if (error) {
        // eslint-disable-next-line no-console
        console.error(error)
      }
      if (opening === openingRef.current) {
        setSaveStatus(SAVE_STATUS.error)
      }
    } finally {
      setIsSaving(false)
    }
  }

  const handleEntered = () => {
    if (isReturningFromFullScreenRef.current) {
      isReturningFromFullScreenRef.current = false
      fullScreenButtonRef.current?.focus()
      return
    }
    tabRefs.current[baseLanguage]?.focus()
  }

  const openFullScreen = () => {
    setFullScreenScript(draftScripts[activeLanguage] ?? '')
    setIsFullScreen(true)
  }

  const closeFullScreen = (apply = false) => {
    if (apply && fullScreenScript !== (draftScripts[activeLanguage] ?? '')) {
      handleChange(fullScreenScript)
    }
    isReturningFromFullScreenRef.current = true
    setIsFullScreen(false)
  }

  const handleTabKeyDown = (event, index) => {
    const offset = { ArrowRight: 1, ArrowLeft: -1 }[event.key]
    if (!offset) {
      return
    }

    event.preventDefault()
    const nextCode =
      languages[(index + offset + languages.length) % languages.length].code
    setActiveLanguage(nextCode)
    tabRefs.current[nextCode]?.focus()
  }

  return (
    <>
      <Modal
        show={show && !isFullScreen}
        onHide={onClose}
        onEnter={handleEnter}
        onEntered={handleEntered}
        aria-labelledby={titleId}
        className="question-script-modal"
        dialogClassName="question-script-dialog"
      >
        <Modal.Header closeButton>
          <Modal.Title as="h2" id={titleId}>
            {t('Edit question using JavaScript')}
          </Modal.Title>
        </Modal.Header>
        <Modal.Body>
          <p className="question-script-description">
            {t(
              'This optional script field will be wrapped, so that the script is correctly executed after the question is displayed.'
            )}
          </p>
          <div className="d-flex justify-content-between align-items-start gap-3">
            <div
              className="question-script-tabs d-flex"
              role="tablist"
              aria-label={t('Languages')}
            >
              {languages.map(({ code, label }, index) => (
                <button
                  key={code}
                  ref={(element) => (tabRefs.current[code] = element)}
                  type="button"
                  role="tab"
                  id={`${idPrefix}-tab-${code}`}
                  aria-controls={`${idPrefix}-panel`}
                  aria-selected={code === activeLanguage}
                  tabIndex={code === activeLanguage ? 0 : -1}
                  className={classNames('question-script-tab', {
                    active: code === activeLanguage,
                  })}
                  onClick={() => setActiveLanguage(code)}
                  onKeyDown={(event) => handleTabKeyDown(event, index)}
                >
                  {label}
                </button>
              ))}
            </div>
            <TooltipContainer
              tip={previewBlockedHint}
              showTip={isPreviewBlocked}
              placement="left"
            >
              {/* aria-disabled instead of disabled: The button stays focusable,
                so keyboard users get the tooltip too */}
              <Button
                variant="light"
                className={classNames('question-script-preview', {
                  'is-disabled': isPreviewBlocked,
                })}
                aria-label={t('Preview question (opens in new tab)')}
                aria-disabled={isPreviewBlocked}
                aria-describedby={
                  isPreviewBlocked ? `${idPrefix}-preview-hint` : undefined
                }
                onClick={handlePreview}
              >
                <EyeIcon />
              </Button>
            </TooltipContainer>
            {isPreviewBlocked && (
              <span id={`${idPrefix}-preview-hint`} className="visually-hidden">
                {previewBlockedHint}
              </span>
            )}
          </div>
          <div
            role="tabpanel"
            id={`${idPrefix}-panel`}
            aria-labelledby={`${idPrefix}-tab-${activeLanguage}`}
          >
            {draftSameScript && !isBaseLanguage && (
              <StatusAlert variant="warning" Icon={ExclamationTriangleFill}>
                {t(
                  'The script for this language will not be used because "Use for all languages" is set on the base language\'s script.'
                )}
              </StatusAlert>
            )}
            <div className="question-script-code-box">
              <div className="question-script-code-toolbar d-flex justify-content-end">
                <Button
                  ref={fullScreenButtonRef}
                  variant="outline-dark"
                  size="sm"
                  className="d-flex align-items-center gap-2"
                  onClick={openFullScreen}
                >
                  {/* The icon takes the text color, white on hover */}
                  <span className="d-flex" aria-hidden="true">
                    <ExpandIcon stroke="currentColor" />
                  </span>
                  {t('Open full-screen editor')}
                </Button>
              </div>
              {/* Resizable by its corner, the editor fills it */}
              <div className="question-script-code">
                <CodeEditor
                  // A new editor per language: Undo doesn't mix the languages
                  key={activeLanguage}
                  id={`${idPrefix}-code`}
                  value={draftScripts[activeLanguage] ?? ''}
                  height="100%"
                  width="100%"
                  extensions={javascriptExtensions}
                  readOnly={readOnly}
                  ariaLabel={codeLabel}
                  onChange={handleChange}
                />
              </div>
            </div>
            {isBaseLanguage && (
              <FormCheck
                id={`${idPrefix}-same-script`}
                className="question-script-same-script"
                type="checkbox"
                label={t('Use for all languages')}
                checked={draftSameScript}
                noAccessDisabled={readOnly}
                update={handleSameScriptChange}
              />
            )}
          </div>
          {readOnly && (
            <StatusAlert variant="info" Icon={InfoCircleFill}>
              {t(
                'You do not have sufficient permissions to update the script.'
              )}
            </StatusAlert>
          )}
          <div role="status">
            {saveStatus === SAVE_STATUS.saved && (
              <StatusAlert variant="success" Icon={CheckCircleFill}>
                {t('Your changes have been saved')}
              </StatusAlert>
            )}
          </div>
          {saveStatus === SAVE_STATUS.error && (
            <StatusAlert
              variant="danger"
              Icon={ExclamationTriangleFill}
              role="alert"
            >
              {t('Your changes could not be saved.')}
            </StatusAlert>
          )}
        </Modal.Body>
        <Modal.Footer>
          <Button variant="secondary" onClick={onClose}>
            {t('Cancel')}
          </Button>
          {!readOnly && (
            <Button variant="primary" onClick={handleSave} disabled={isSaving}>
              {t('Save')}
            </Button>
          )}
        </Modal.Footer>
      </Modal>
      {/* The bigger editor, like the condition code of the condition designer */}
      <Modal
        show={show && isFullScreen}
        onHide={() => closeFullScreen()}
        // A click next to the dialog doesn't throw the edits away
        backdrop="static"
        aria-labelledby={fullScreenTitleId}
        className="question-script-modal"
        dialogClassName="question-script-full-screen-dialog"
      >
        <Modal.Header>
          <Modal.Title as="h2" id={fullScreenTitleId}>
            {format(
              t('Edit question using JavaScript – %s'),
              activeLanguageLabel
            )}
          </Modal.Title>
        </Modal.Header>
        <Modal.Body>
          <p className="question-script-description">
            {t(
              'This optional script field will be wrapped, so that the script is correctly executed after the question is displayed.'
            )}
          </p>
          <div className="question-script-full-screen-code">
            <CodeEditor
              id={`${idPrefix}-full-screen-code`}
              value={fullScreenScript}
              height="100%"
              width="100%"
              extensions={javascriptExtensions}
              readOnly={readOnly}
              ariaLabel={codeLabel}
              autoFocus
              onChange={setFullScreenScript}
            />
          </div>
        </Modal.Body>
        <Modal.Footer>
          <Button variant="secondary" onClick={() => closeFullScreen()}>
            {t('Cancel')}
          </Button>
          {!readOnly && (
            <Button variant="primary" onClick={() => closeFullScreen(true)}>
              {t('Apply')}
            </Button>
          )}
        </Modal.Footer>
      </Modal>
    </>
  )
}
