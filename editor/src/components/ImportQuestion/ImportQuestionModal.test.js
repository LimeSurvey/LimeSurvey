import 'tests/mocks'

import { useState } from 'react'
import { act, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

import { renderWithProviders } from 'tests/testUtils'
import {
  getImportQuestionErrorMessage,
  ImportQuestionModal,
} from './ImportQuestionModal'

const groupOptions = [
  { value: 5, label: 'Demographics' },
  { value: 6, label: 'Feedback' },
]

const renderModal = async (props = {}) => {
  await renderWithProviders(
    <ImportQuestionModal
      show
      groupOptions={groupOptions}
      defaultGroupId={6}
      maxFileSize={10 * 1024 * 1024}
      {...props}
    />
  )
  await screen.findByRole('dialog', { name: 'Import question' })
}

let setHarnessProps
const Harness = (initialProps) => {
  const [props, setProps] = useState(initialProps)
  setHarnessProps = setProps
  return <ImportQuestionModal show {...props} />
}

const questionFile = () =>
  new File(['question'], 'question.lsq', { type: 'application/octet-stream' })

const selectFile = async (user, file) =>
  user.upload(await screen.findByLabelText('Select file'), file)

const submitButton = () =>
  screen.getByRole('button', { name: 'Import question' })

describe('ImportQuestionModal', () => {
  test('names the dialog after its title heading', async () => {
    await renderModal()

    expect(
      await screen.findByRole('dialog', { name: 'Import question' })
    ).toBeInTheDocument()
  })

  test('moves the focus to the file drop zone when opened', async () => {
    await renderModal()

    await waitFor(() =>
      expect(document.querySelector('.file-drop-zone')).toHaveFocus()
    )
  })

  test('follows the default group until a group is picked', async () => {
    await renderWithProviders(<Harness groupOptions={groupOptions} />)
    expect(await screen.findByText('Demographics')).toBeInTheDocument()

    act(() => setHarnessProps({ groupOptions, defaultGroupId: 6 }))

    expect(await screen.findByText('Feedback')).toBeInTheDocument()
  })

  test('falls back to the default group when the picked one is gone', async () => {
    await renderWithProviders(
      <Harness groupOptions={groupOptions} defaultGroupId={6} />
    )
    expect(await screen.findByText('Feedback')).toBeInTheDocument()

    act(() =>
      setHarnessProps({ groupOptions: [groupOptions[0]], defaultGroupId: null })
    )

    expect(await screen.findByText('Demographics')).toBeInTheDocument()
  })

  test('imports into the preselected group with both options on by default', async () => {
    const user = userEvent.setup()
    const result = { newqid: 77, gid: 6, importwarnings: [] }
    const onImport = jest.fn().mockResolvedValue(result)
    const onImported = jest.fn()
    await renderModal({ onImport, onImported })

    expect(submitButton()).toBeDisabled()
    expect(screen.getByText('Feedback')).toBeInTheDocument()

    const file = questionFile()
    await selectFile(user, file)
    await user.click(submitButton())

    expect(onImport).toHaveBeenCalledWith({
      autoRename: true,
      convertResourceLinks: true,
      file,
      gid: 6,
    })
    expect(onImported).toHaveBeenCalledWith(result)
  })

  test('stays busy until the work after the import is done', async () => {
    const user = userEvent.setup()
    let finishImported
    const onImport = jest.fn().mockResolvedValue({ newqid: 77 })
    const onImported = jest.fn(
      () => new Promise((resolve) => (finishImported = resolve))
    )
    await renderModal({ onImport, onImported })

    await selectFile(user, questionFile())
    await user.click(submitButton())

    await waitFor(() => expect(onImported).toHaveBeenCalled())
    expect(submitButton()).toBeDisabled()
    expect(screen.getByRole('button', { name: 'Cancel' })).toBeDisabled()

    await act(async () => finishImported())

    expect(submitButton()).toBeEnabled()
  })

  test('sends the options switched to No', async () => {
    const user = userEvent.setup()
    const onImport = jest.fn().mockResolvedValue({ newqid: 77 })
    await renderModal({ onImport })

    await selectFile(user, questionFile())
    await user.click(
      screen.getByTestId('toggleButton-import-question-auto-rename-option-1')
    )
    await user.click(
      screen.getByTestId('toggleButton-import-question-convert-links-option-1')
    )
    await user.click(submitButton())

    expect(onImport).toHaveBeenCalledWith(
      expect.objectContaining({
        autoRename: false,
        convertResourceLinks: false,
      })
    )
  })

  test('refuses a file that is not an .lsq file', async () => {
    const user = userEvent.setup({ applyAccept: false })
    await renderModal()

    await selectFile(
      user,
      new File(['survey'], 'survey.lss', { type: 'text/xml' })
    )

    expect(
      await screen.findByText('Please select an .lsq file.')
    ).toBeInTheDocument()
    expect(submitButton()).toBeDisabled()
  })

  test('shows the error of a failed import and stays open', async () => {
    const user = userEvent.setup()
    const error = new Error('This is not a valid question file.')
    error.name = 'QUESTION_IMPORT_FAILED'
    const onImported = jest.fn()
    await renderModal({
      onImport: jest.fn().mockRejectedValue(error),
      onImported,
    })

    await selectFile(user, questionFile())
    await user.click(submitButton())

    expect(await screen.findByRole('alert')).toHaveTextContent(
      'This is not a valid question file.'
    )
    expect(onImported).not.toHaveBeenCalled()
    expect(submitButton()).toBeEnabled()
  })

  test('waits for unsaved changes before importing', async () => {
    const user = userEvent.setup()
    await renderModal({ isWaitingForSave: true })

    await selectFile(user, questionFile())

    expect(
      screen.getByText('Waiting for changes to be saved...')
    ).toBeInTheDocument()
    expect(submitButton()).toBeDisabled()
  })

  test('closes with Cancel', async () => {
    const user = userEvent.setup()
    const onHide = jest.fn()
    await renderModal({ onHide })

    await user.click(screen.getByRole('button', { name: 'Cancel' }))

    expect(onHide).toHaveBeenCalled()
  })
})

describe('getImportQuestionErrorMessage', () => {
  test('keeps the message of the import endpoint', () => {
    const error = new Error(
      'Questions cannot be imported into an active survey.'
    )
    error.name = 'QUESTION_IMPORT_SURVEY_ACTIVE'

    expect(getImportQuestionErrorMessage(error)).toBe(
      'Questions cannot be imported into an active survey.'
    )
  })

  test('replaces other errors with a general message', () => {
    const error = new Error('<html>413 Request Entity Too Large</html>')
    error.name = 'SERVER_ERROR'

    expect(getImportQuestionErrorMessage(error)).toBe(
      'The question could not be imported.'
    )
  })
})
