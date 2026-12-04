import { useId, useRef, useState } from 'react'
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
import { FormCheck } from 'components/UIComponents/FormCheck/FormCheck'

const javascriptExtensions = [javascript()]

// The outlined messages of the modal: Saved, not saved, warnings and notes
const StatusAlert = ({ variant, Icon, role, children }) => (
  <div
    className={`alert alert-outline-${variant} d-flex align-items-center gap-2 mt-3 mb-0`}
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
 * @param {Object<string, string>} scripts the saved script per language code
 * @param {boolean} sameScript whether the base language's script is used for all languages
 * @param {boolean} readOnly whether the user may only look at the scripts, without saving
 * @param {function} onSave gets the changes as {scripts, sameScript}, only the changed parts, returns a promise that resolves with true for each part the server saved, false for each it refused
 */
export const QuestionScriptModal = ({
  show,
  onClose,
  languages = [],
  scripts = {},
  sameScript = false,
  readOnly = false,
  onSave,
}) => {
  const idPrefix = useId()
  const titleId = `${idPrefix}-title`
  const tabRefs = useRef({})

  const [savedScripts, setSavedScripts] = useState(scripts)
  const [draftScripts, setDraftScripts] = useState(scripts)
  const [savedSameScript, setSavedSameScript] = useState(sameScript)
  const [draftSameScript, setDraftSameScript] = useState(sameScript)
  const [activeLanguage, setActiveLanguage] = useState(languages[0]?.code)
  const [saveStatus, setSaveStatus] = useState(SAVE_STATUS.idle)

  const baseLanguage = languages[0]?.code
  const isBaseLanguage = activeLanguage === baseLanguage

  // Every opening starts from the saved scripts, on the base language
  const handleEnter = () => {
    setSavedScripts(scripts)
    setDraftScripts(scripts)
    setSavedSameScript(sameScript)
    setDraftSameScript(sameScript)
    setActiveLanguage(baseLanguage)
    setSaveStatus(SAVE_STATUS.idle)
  }

  const handleSameScriptChange = (checked) => {
    setDraftSameScript(checked)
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

    const changes = {}
    if (Object.keys(changedScripts).length) {
      changes.scripts = changedScripts
    }
    if (draftSameScript !== savedSameScript) {
      changes.sameScript = draftSameScript
    }

    if (!Object.keys(changes).length) {
      setSaveStatus(SAVE_STATUS.saved)
      return
    }

    setSaveStatus(SAVE_STATUS.saving)
    try {
      const saved = await onSave(changes)
      // Each part the server saved is the new saved state, also when the
      // other part was refused: Changing it back must be sent again
      if (saved.scripts) {
        setSavedScripts((current) => ({ ...current, ...changedScripts }))
      }
      if (saved.sameScript) {
        setSavedSameScript(changes.sameScript)
      }
      setSaveStatus(
        Object.values(saved).every(Boolean)
          ? SAVE_STATUS.saved
          : SAVE_STATUS.error
      )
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
      onEntered={() => tabRefs.current[baseLanguage]?.focus()}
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
          {draftSameScript && !isBaseLanguage && (
            <StatusAlert variant="warning" Icon={ExclamationTriangleFill}>
              {t(
                'The script for this language will not be used because "Use for all languages" is set on the base language\'s script.'
              )}
            </StatusAlert>
          )}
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
              onChange={handleChange}
            />
          </div>
          {isBaseLanguage && (
            <FormCheck
              id={`${idPrefix}-same-script`}
              className="mt-3"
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
            {t('You do not have sufficient permissions to update the script.')}
          </StatusAlert>
        )}
        {saveStatus === SAVE_STATUS.saved && (
          <StatusAlert variant="success" Icon={CheckCircleFill} role="status">
            {t('Your changes have been saved')}
          </StatusAlert>
        )}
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
          <Button
            variant="primary"
            onClick={handleSave}
            disabled={saveStatus === SAVE_STATUS.saving}
          >
            {t('Save')}
          </Button>
        )}
      </Modal.Footer>
    </Modal>
  )
}
