import { useId, useRef, useState } from 'react'
import Modal from 'react-bootstrap/Modal'
import { Button } from 'react-bootstrap'
import { CheckCircleFill, ExclamationTriangleFill } from 'react-bootstrap-icons'
import { javascript } from '@codemirror/lang-javascript'
import classNames from 'classnames'

import { CodeEditor } from 'components/UIComponents/ContentEditor/CodeEditor/CodeEditor'

const javascriptExtensions = [javascript()]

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
 * @param {Object<string, string>} scripts the saved script per language code
 * @param {function} onSave gets the changed scripts per language code, returns a promise that resolves once they are saved
 */
export const QuestionScriptModal = ({
  show,
  onClose,
  languages = [],
  scripts = {},
  onSave,
}) => {
  const idPrefix = useId()
  const titleId = `${idPrefix}-title`
  const tabRefs = useRef({})

  const [savedScripts, setSavedScripts] = useState(scripts)
  const [draftScripts, setDraftScripts] = useState(scripts)
  const [activeLanguage, setActiveLanguage] = useState(languages[0]?.code)
  const [saveStatus, setSaveStatus] = useState(SAVE_STATUS.idle)

  // Every opening starts from the saved scripts, on the base language
  const handleEnter = () => {
    setSavedScripts(scripts)
    setDraftScripts(scripts)
    setActiveLanguage(languages[0]?.code)
    setSaveStatus(SAVE_STATUS.idle)
  }

  const handleChange = (value) => {
    setDraftScripts((current) => ({ ...current, [activeLanguage]: value }))
    // The message is about the last save, not the changes since then
    setSaveStatus(SAVE_STATUS.idle)
  }

  const handleSave = async () => {
    const changedScripts = Object.fromEntries(
      languages
        .map(({ code }) => [code, draftScripts[code] ?? ''])
        .filter(([code, script]) => script !== (savedScripts[code] ?? ''))
    )

    if (!Object.keys(changedScripts).length) {
      setSaveStatus(SAVE_STATUS.saved)
      return
    }

    setSaveStatus(SAVE_STATUS.saving)
    try {
      await onSave(changedScripts)
      setSavedScripts((current) => ({ ...current, ...changedScripts }))
      setSaveStatus(SAVE_STATUS.saved)
    } catch (error) {
      // A failed save has no reason, a crash while saving has one
      if (error) {
        // eslint-disable-next-line no-console
        console.error(error)
      }
      setSaveStatus(SAVE_STATUS.error)
    }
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
    <Modal
      show={show}
      onHide={onClose}
      onEnter={handleEnter}
      // Keyboard and screen reader users start at the base language's tab
      onEntered={() => tabRefs.current[languages[0]?.code]?.focus()}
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
        <div
          role="tabpanel"
          id={`${idPrefix}-panel`}
          aria-labelledby={`${idPrefix}-tab-${activeLanguage}`}
        >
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
              onChange={handleChange}
            />
          </div>
        </div>
        {saveStatus === SAVE_STATUS.saved && (
          <div
            className="alert alert-outline-success d-flex align-items-center gap-2 mt-3 mb-0"
            role="status"
          >
            <CheckCircleFill className="flex-shrink-0" aria-hidden="true" />
            {t('Your changes have been saved')}
          </div>
        )}
        {saveStatus === SAVE_STATUS.error && (
          <div
            className="alert alert-outline-danger d-flex align-items-center gap-2 mt-3 mb-0"
            role="alert"
          >
            <ExclamationTriangleFill
              className="flex-shrink-0"
              aria-hidden="true"
            />
            {t('Your changes could not be saved.')}
          </div>
        )}
      </Modal.Body>
      <Modal.Footer>
        <Button variant="secondary" onClick={onClose}>
          {t('Cancel')}
        </Button>
        <Button
          variant="primary"
          onClick={handleSave}
          disabled={saveStatus === SAVE_STATUS.saving}
        >
          {t('Save')}
        </Button>
      </Modal.Footer>
    </Modal>
  )
}
