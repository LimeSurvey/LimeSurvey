import { useEffect, useId, useRef, useState } from 'react'
import { Alert, Form, Modal, Spinner } from 'react-bootstrap'

import {
  Button,
  FileDropZone,
  Select,
  ToggleButtons,
} from 'components/UIComponents'
import { getYesNoOptions, YESNO_BOOLEAN } from 'helpers/options'

export const IMPORT_QUESTION_FILE_TYPES = {
  'application/octet-stream': ['.lsq'],
  'application/xml': ['.lsq'],
  'text/xml': ['.lsq'],
}

const isQuestionFile = (file) => /\.lsq$/i.test(file?.name ?? '')

/**
 * Returns the message to show for a failed import. Only the import endpoint's
 * own errors are shown as they are: Others, like a proxy's error page, aren't
 * meant for the user.
 * @param {Error} error The error the import was rejected with.
 * @returns {string} The message to show.
 */
export const getImportQuestionErrorMessage = (error) =>
  error?.name?.startsWith('QUESTION_IMPORT_') && error.message
    ? error.message
    : t('The question could not be imported.')

/**
 * Renders the dialog to import a question from an .lsq file into a group.
 * @param {Object} props Component properties.
 * @param {boolean} props.show Whether the dialog is open.
 * @param {Array<{value: number, label: string}>} props.groupOptions The groups the question can be imported into.
 * @param {?number} props.defaultGroupId The group selected when the dialog opens.
 * @param {number} props.maxFileSize The largest file the server accepts, in bytes.
 * @param {boolean} props.isWaitingForSave Whether changes are still being saved: The survey can't be reloaded until then.
 * @param {Function} props.onImport Imports the question, resolves with the endpoint's result.
 * @param {Function} props.onImported Called with the endpoint's result after a successful import; the dialog waits while it runs.
 * @param {Function} props.onHide Called when the dialog is closed without importing.
 * @param {Function} props.onExited Called once the dialog is closed, to move the focus.
 * @returns {JSX.Element} The dialog.
 */
export const ImportQuestionModal = ({
  show = false,
  groupOptions = [],
  defaultGroupId = null,
  maxFileSize,
  isWaitingForSave = false,
  onImport = async () => null,
  onImported = () => {},
  onHide = () => {},
  onExited = () => {},
}) => {
  const [file, setFile] = useState(null)
  const [fileError, setFileError] = useState('')
  const [gid, setGid] = useState(defaultGroupId)
  const [autoRename, setAutoRename] = useState(true)
  const [convertResourceLinks, setConvertResourceLinks] = useState(true)
  const [importError, setImportError] = useState('')
  const [submitting, setSubmitting] = useState(false)
  const titleId = useId()
  const hasPickedGroup = useRef(false)
  const fallbackGroupId = defaultGroupId ?? groupOptions[0]?.value ?? null

  useEffect(() => {
    if (show) {
      setFile(null)
      setFileError('')
      hasPickedGroup.current = false
      setGid(fallbackGroupId)
      setAutoRename(true)
      setConvertResourceLinks(true)
      setImportError('')
      setSubmitting(false)
    }
  }, [show])

  useEffect(() => {
    const isOffered = groupOptions.some((option) => option.value === gid)
    if (show && (!hasPickedGroup.current || !isOffered)) {
      setGid(fallbackGroupId)
    }
  }, [groupOptions, fallbackGroupId])

  const handleGroupChange = ({ value }) => {
    hasPickedGroup.current = true
    setGid(value)
  }

  const focusFileDropZone = () =>
    document.querySelector('.import-question-modal .file-drop-zone')?.focus()

  const rejectFile = (message) => {
    setFile(null)
    setFileError(message)
  }

  const handleFileChange = (nextFile) => {
    setImportError('')
    if (nextFile && !isQuestionFile(nextFile)) {
      rejectFile(t('Please select an .lsq file.'))
      return
    }
    setFile(nextFile)
    setFileError('')
  }

  const handleFileReject = (rejections) => {
    const code = rejections[0]?.errors[0]?.code
    rejectFile(
      code === 'file-too-large'
        ? t('The selected file is too large.')
        : t('Please select an .lsq file.')
    )
  }

  const handleSubmit = async () => {
    setSubmitting(true)
    setImportError('')
    let result
    try {
      result = await onImport({
        autoRename,
        convertResourceLinks,
        file,
        gid,
      })
      if (!result?.newqid) {
        throw new Error('The import completed without a new question ID.')
      }
    } catch (error) {
      setSubmitting(false)
      setImportError(getImportQuestionErrorMessage(error))
      return
    }
    try {
      await onImported(result)
    } finally {
      setSubmitting(false)
    }
  }

  const canSubmit = file && gid && !submitting && !isWaitingForSave

  return (
    <Modal
      aria-labelledby={titleId}
      backdrop={submitting ? 'static' : true}
      centered
      className="import-survey-modal import-question-modal"
      keyboard={!submitting}
      onEntered={focusFileDropZone}
      onExited={onExited}
      onHide={submitting ? undefined : onHide}
      restoreFocus={false}
      show={show}
    >
      <Modal.Header closeButton={!submitting}>
        <Modal.Title as="h2" id={titleId}>
          {t('Import question')}
        </Modal.Title>
      </Modal.Header>
      <Modal.Body>
        <Form
          id="import-question-form"
          onSubmit={(event) => event.preventDefault()}
        >
          <p className="import-question-modal__description">
            {t('Select a question file (.lsq) to import into your survey.')}
            {Number.isFinite(maxFileSize) && (
              <>
                <br />
                {t('(Maximum file size: {{size}} MB)', {
                  size: Number((maxFileSize / 1024 / 1024).toFixed(2)),
                })}
              </>
            )}
          </p>
          <FileDropZone
            accept={IMPORT_QUESTION_FILE_TYPES}
            disabled={submitting}
            error={fileError}
            file={file}
            id="import-question-file"
            label={t('Select file')}
            maxSize={maxFileSize}
            onChange={handleFileChange}
            onReject={handleFileReject}
            prompt={t('Select or drop file here')}
          />
          <Select
            className="import-survey-modal__group-select"
            dataTestId="import-question-group"
            disabled={submitting}
            labelText={t('Destination question group')}
            onChange={handleGroupChange}
            options={groupOptions}
            value={gid}
          />
          <div className="import-question-modal__toggles">
            <ToggleButtons
              id="import-question-auto-rename"
              labelText={t(
                'Automatically rename question code if already exists?'
              )}
              toggleOptions={getYesNoOptions(YESNO_BOOLEAN)}
              value={autoRename}
              onChange={setAutoRename}
            />
            <ToggleButtons
              id="import-question-convert-links"
              labelText={t('Convert resource links?')}
              toggleOptions={getYesNoOptions(YESNO_BOOLEAN)}
              value={convertResourceLinks}
              onChange={setConvertResourceLinks}
            />
          </div>
          {importError && (
            <Alert className="mt-3 mb-0" role="alert" variant="danger">
              {importError}
            </Alert>
          )}
        </Form>
      </Modal.Body>
      <Modal.Footer>
        {isWaitingForSave && (
          <span className="import-question-modal__waiting me-auto">
            {t('Waiting for changes to be saved...')}
          </span>
        )}
        <Button disabled={submitting} onClick={onHide} variant="secondary">
          {t('Cancel')}
        </Button>
        <Button
          className="text-light"
          disabled={!canSubmit}
          onClick={handleSubmit}
          variant="primary"
          testId="import-question-submit"
        >
          {submitting && (
            <Spinner
              animation="border"
              aria-hidden="true"
              className="me-2"
              size="sm"
            />
          )}
          {t('Import question')}
        </Button>
      </Modal.Footer>
    </Modal>
  )
}
