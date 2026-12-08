// Import shared mocks
import 'tests/mocks'

import React from 'react'
import { act, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { renderWithProviders } from 'tests/testUtils'

import { QuestionScriptModal } from './QuestionScriptModal'

// jsdom can't run CodeMirror: A textarea with the same value and onChange
jest.mock(
  'components/UIComponents/ContentEditor/CodeEditor/CodeEditor',
  () => ({
    CodeEditor: ({ id, value, onChange, readOnly, ariaLabel }) => (
      <textarea
        // The modal's editor or the full-screen one
        data-testid={
          id.endsWith('full-screen-code') ? 'full-screen-code' : 'script-code'
        }
        readOnly={readOnly}
        aria-label={ariaLabel}
        value={value}
        onChange={(event) => onChange(event.target.value)}
      />
    ),
  })
)

const languages = [
  { code: 'en', label: 'English' },
  { code: 'de', label: 'German' },
]

const scripts = { en: 'console.log("en")', de: 'console.log("de")' }

const ScriptModalWithQuestion = ({
  scripts: initialScripts = scripts,
  sameScript: initialSameScript = false,
  serverScripts: initialServerScripts = initialScripts,
  serverSameScript: initialServerSameScript = initialSameScript,
  onSave,
  ...props
}) => {
  const [question, setQuestion] = React.useState({
    scripts: initialScripts,
    sameScript: initialSameScript,
  })
  const [server, setServer] = React.useState({
    scripts: initialServerScripts,
    sameScript: initialServerSameScript,
  })

  const handleSave = async (changes) => {
    setQuestion((current) => ({
      scripts: { ...current.scripts, ...changes.scripts },
      sameScript: changes.sameScript ?? current.sameScript,
    }))
    const saved = await onSave(changes)
    setServer((current) => ({
      scripts: saved.scripts
        ? { ...current.scripts, ...changes.scripts }
        : current.scripts,
      sameScript: saved.sameScript ? changes.sameScript : current.sameScript,
    }))
    return saved
  }

  return (
    <QuestionScriptModal
      {...props}
      scripts={question.scripts}
      sameScript={question.sameScript}
      serverScripts={server.scripts}
      serverSameScript={server.sameScript}
      onSave={handleSave}
    />
  )
}

const renderModal = async (props = {}) => {
  // The server saves every changed part
  const onSave =
    props.onSave ??
    jest.fn((changes) =>
      Promise.resolve(
        Object.fromEntries(Object.keys(changes).map((part) => [part, true]))
      )
    )
  const onClose = jest.fn()
  await renderWithProviders(
    <ScriptModalWithQuestion
      show
      onClose={onClose}
      languages={languages}
      getPreviewUrl={(language) => `/preview/${language}`}
      previewWindowName="question-preview-12"
      {...props}
      onSave={onSave}
    />
  )
  // The providers show the modal once the translations are loaded
  await screen.findByTestId('script-code')
  return { onSave, onClose }
}

describe('QuestionScriptModal', () => {
  test('moves the focus to the base language tab when it opens', async () => {
    await renderModal()

    await waitFor(() =>
      expect(screen.getByRole('tab', { name: 'English' })).toHaveFocus()
    )
  })
  test('shows the base language first and switches the script with the tab', async () => {
    await renderModal()

    const tabs = screen.getAllByRole('tab')
    expect(tabs.map((tab) => tab.textContent)).toEqual(['English', 'German'])
    expect(tabs[0]).toHaveAttribute('aria-selected', 'true')
    expect(screen.getByTestId('script-code')).toHaveValue(scripts.en)

    await userEvent.click(screen.getByRole('tab', { name: 'German' }))

    expect(screen.getByRole('tab', { name: 'German' })).toHaveAttribute(
      'aria-selected',
      'true'
    )
    expect(screen.getByTestId('script-code')).toHaveValue(scripts.de)
  })

  test('arrow keys move between the language tabs', async () => {
    await renderModal()

    screen.getByRole('tab', { name: 'English' }).focus()
    await userEvent.keyboard('{ArrowRight}')

    expect(screen.getByRole('tab', { name: 'German' })).toHaveFocus()
    expect(screen.getByTestId('script-code')).toHaveValue(scripts.de)
  })

  test('names the code field with the language, for screen readers', async () => {
    await renderModal()
    expect(
      screen.getByRole('textbox', { name: 'Question script – English' })
    ).toBeInTheDocument()

    await userEvent.click(screen.getByRole('tab', { name: 'German' }))
    expect(
      screen.getByRole('textbox', { name: 'Question script – German' })
    ).toBeInTheDocument()

    await userEvent.click(
      screen.getByRole('button', { name: 'Open full-screen editor' })
    )
    expect(
      await screen.findByRole('textbox', { name: 'Question script – German' })
    ).toHaveAttribute('data-testid', 'full-screen-code')
  })

  test('announces the saved message in a live region that is already there', async () => {
    await renderModal()
    const status = screen.getByRole('status')
    expect(status).toBeEmptyDOMElement()

    await userEvent.type(screen.getByTestId('script-code'), ';')
    await userEvent.click(screen.getByRole('button', { name: 'Save' }))

    await waitFor(() =>
      expect(status).toHaveTextContent('Your changes have been saved')
    )
  })

  test('saves only the changed languages, stays open and confirms', async () => {
    const { onSave, onClose } = await renderModal()

    await userEvent.click(screen.getByRole('tab', { name: 'German' }))
    const code = screen.getByTestId('script-code')
    await userEvent.clear(code)
    await userEvent.type(code, 'alert(1)')
    await userEvent.click(screen.getByRole('button', { name: 'Save' }))

    expect(onSave).toHaveBeenCalledWith({ scripts: { de: 'alert(1)' } })
    expect(
      await screen.findByText('Your changes have been saved')
    ).toBeInTheDocument()
    expect(onClose).not.toHaveBeenCalled()
  })

  test('hides the confirmation again on the next change', async () => {
    await renderModal()

    await userEvent.type(screen.getByTestId('script-code'), ';')
    await userEvent.click(screen.getByRole('button', { name: 'Save' }))
    await screen.findByText('Your changes have been saved')

    await userEvent.type(screen.getByTestId('script-code'), ';')

    expect(
      screen.queryByText('Your changes have been saved')
    ).not.toBeInTheDocument()
  })

  test('does not save the same changes twice', async () => {
    const { onSave } = await renderModal()

    await userEvent.type(screen.getByTestId('script-code'), ';')
    await userEvent.click(screen.getByRole('button', { name: 'Save' }))
    await screen.findByText('Your changes have been saved')
    await userEvent.click(screen.getByRole('button', { name: 'Save' }))

    expect(onSave).toHaveBeenCalledTimes(1)
  })

  test('shows an error when the server refuses the changes', async () => {
    await renderModal({
      onSave: jest.fn(() => Promise.resolve({ scripts: false })),
    })

    await userEvent.type(screen.getByTestId('script-code'), ';')
    await userEvent.click(screen.getByRole('button', { name: 'Save' }))

    expect(
      await screen.findByText('Your changes could not be saved.')
    ).toBeInTheDocument()
  })

  test('shows an error when saving crashes', async () => {
    const consoleError = jest
      .spyOn(console, 'error')
      .mockImplementation(() => {})
    await renderModal({
      onSave: jest.fn(() => Promise.reject(new Error('crash'))),
    })

    await userEvent.type(screen.getByTestId('script-code'), ';')
    await userEvent.click(screen.getByRole('button', { name: 'Save' }))

    expect(
      await screen.findByText('Your changes could not be saved.')
    ).toBeInTheDocument()
    expect(consoleError).toHaveBeenCalledWith(new Error('crash'))
    consoleError.mockRestore()
  })

  test('does not confirm a save while there are newer edits', async () => {
    let finishSave
    await renderModal({
      onSave: jest.fn(() => new Promise((resolve) => (finishSave = resolve))),
    })

    await userEvent.type(screen.getByTestId('script-code'), ';')
    await userEvent.click(screen.getByRole('button', { name: 'Save' }))
    await userEvent.type(screen.getByTestId('script-code'), '!')
    finishSave({ scripts: true })

    await waitFor(() =>
      expect(
        screen.getByRole('button', {
          name: 'Preview question (opens in new tab)',
        })
      ).toHaveAttribute('aria-disabled', 'true')
    )
    expect(
      screen.queryByText('Your changes have been saved')
    ).not.toBeInTheDocument()
  })

  test('keeps Save disabled until the running save is done, also while typing', async () => {
    let finishSave
    const { onSave } = await renderModal({
      onSave: jest.fn(() => new Promise((resolve) => (finishSave = resolve))),
    })
    const save = screen.getByRole('button', { name: 'Save' })

    await userEvent.type(screen.getByTestId('script-code'), ';')
    await userEvent.click(save)
    await userEvent.type(screen.getByTestId('script-code'), '!')

    expect(save).toBeDisabled()
    finishSave({ scripts: true })
    await waitFor(() => expect(save).toBeEnabled())
    expect(onSave).toHaveBeenCalledTimes(1)
  })

  test('the result of a save from before closing does not show after opening again', async () => {
    let finishSave
    const onSave = jest.fn(
      () => new Promise((resolve) => (finishSave = resolve))
    )
    const ReopenableModal = () => {
      const [show, setShow] = React.useState(true)
      return (
        <>
          <button type="button" onClick={() => setShow(true)}>
            Open again
          </button>
          <QuestionScriptModal
            show={show}
            onClose={() => setShow(false)}
            languages={languages}
            scripts={scripts}
            onSave={onSave}
            getPreviewUrl={() => ''}
          />
        </>
      )
    }
    await renderWithProviders(<ReopenableModal />)

    await userEvent.type(await screen.findByTestId('script-code'), ';')
    await userEvent.click(screen.getByRole('button', { name: 'Save' }))
    await userEvent.click(screen.getByRole('button', { name: 'Cancel' }))
    await waitFor(() =>
      expect(screen.queryByTestId('script-code')).not.toBeInTheDocument()
    )
    await userEvent.click(screen.getByRole('button', { name: 'Open again' }))
    await screen.findByTestId('script-code')

    finishSave({ scripts: false })

    await waitFor(() => expect(onSave).toHaveBeenCalledTimes(1))
    await new Promise((resolve) => setTimeout(resolve, 0))
    expect(
      screen.queryByText('Your changes could not be saved.')
    ).not.toBeInTheDocument()
  })

  test('a part the server saved counts as saved, also when the other part was refused', async () => {
    const onSave = jest
      .fn()
      .mockResolvedValueOnce({ scripts: false, sameScript: true })
      .mockResolvedValueOnce({ sameScript: true })
    await renderModal({ onSave })

    await userEvent.type(screen.getByTestId('script-code'), ';')
    const sameScript = screen.getByRole('checkbox', {
      name: 'Use for all languages',
    })
    await userEvent.click(sameScript)
    await userEvent.click(screen.getByRole('button', { name: 'Save' }))
    await screen.findByText('Your changes could not be saved.')

    // Changing it back must be sent, the server has it checked now
    await userEvent.click(sameScript)
    await userEvent.click(screen.getByRole('button', { name: 'Save' }))

    expect(onSave).toHaveBeenLastCalledWith({
      scripts: { en: `${scripts.en};` },
      sameScript: false,
    })
  })

  test('opens a refused change as unsaved, with its text in the editor', async () => {
    const { onSave } = await renderModal({
      serverScripts: { ...scripts, en: 'old' },
      serverSameScript: true,
    })

    expect(screen.getByTestId('script-code')).toHaveValue(scripts.en)
    expect(
      screen.getByRole('checkbox', { name: 'Use for all languages' })
    ).not.toBeChecked()

    await userEvent.click(screen.getByRole('button', { name: 'Save' }))
    expect(onSave).toHaveBeenCalledWith({
      scripts: { en: scripts.en },
      sameScript: false,
    })
  })

  test('sends a refused change undone, the buffer would send it again', async () => {
    const onSave = jest
      .fn()
      .mockResolvedValueOnce({ scripts: false })
      .mockResolvedValueOnce({ scripts: true })
    await renderModal({ onSave })

    const code = screen.getByTestId('script-code')
    await userEvent.type(code, ';')
    await userEvent.click(screen.getByRole('button', { name: 'Save' }))
    await screen.findByText('Your changes could not be saved.')

    // Back to the script the server has
    await userEvent.type(code, '{Backspace}')
    await userEvent.click(screen.getByRole('button', { name: 'Save' }))

    await waitFor(() =>
      expect(onSave).toHaveBeenLastCalledWith({ scripts: { en: scripts.en } })
    )
  })

  test("follows the server's values while it is open", async () => {
    let setServerScripts
    const ModalWithRetry = () => {
      const [serverScripts, setScripts] = React.useState({
        ...scripts,
        en: 'old',
      })
      setServerScripts = setScripts
      return (
        <QuestionScriptModal
          show
          onClose={jest.fn()}
          languages={languages}
          scripts={scripts}
          serverScripts={serverScripts}
          onSave={jest.fn()}
          getPreviewUrl={() => ''}
        />
      )
    }
    await renderWithProviders(<ModalWithRetry />)
    await screen.findByTestId('script-code')
    const preview = screen.getByRole('button', {
      name: 'Preview question (opens in new tab)',
    })
    expect(preview).toHaveAttribute('aria-disabled', 'true')

    // The buffer sent the refused script again, the server saved it
    act(() => setServerScripts(scripts))

    await waitFor(() =>
      expect(preview).toHaveAttribute('aria-disabled', 'false')
    )
  })

  test('Cancel closes without saving', async () => {
    const { onSave, onClose } = await renderModal()

    await userEvent.type(screen.getByTestId('script-code'), ';')
    await userEvent.click(screen.getByRole('button', { name: 'Cancel' }))

    await waitFor(() => expect(onClose).toHaveBeenCalled())
    expect(onSave).not.toHaveBeenCalled()
  })

  describe('Use for all languages', () => {
    const sameScriptWarning =
      /The script for this language will not be used because "Use for all languages"/

    test('is only on the base language tab', async () => {
      await renderModal()

      expect(
        screen.getByRole('checkbox', { name: 'Use for all languages' })
      ).toBeInTheDocument()

      await userEvent.click(screen.getByRole('tab', { name: 'German' }))

      expect(
        screen.queryByRole('checkbox', { name: 'Use for all languages' })
      ).not.toBeInTheDocument()
    })

    test('warns on the other languages only while it is checked', async () => {
      await renderModal()

      await userEvent.click(screen.getByRole('tab', { name: 'German' }))
      expect(screen.queryByText(sameScriptWarning)).not.toBeInTheDocument()

      await userEvent.click(screen.getByRole('tab', { name: 'English' }))
      await userEvent.click(
        screen.getByRole('checkbox', { name: 'Use for all languages' })
      )
      expect(screen.queryByText(sameScriptWarning)).not.toBeInTheDocument()

      await userEvent.click(screen.getByRole('tab', { name: 'German' }))
      expect(screen.getByText(sameScriptWarning)).toBeInTheDocument()
      // The script of the language stays editable, as in the classic editor
      expect(screen.getByTestId('script-code')).not.toHaveAttribute('readonly')
    })

    test('is saved on its own, without unchanged scripts', async () => {
      const { onSave } = await renderModal()

      await userEvent.click(
        screen.getByRole('checkbox', { name: 'Use for all languages' })
      )
      await userEvent.click(screen.getByRole('button', { name: 'Save' }))

      expect(onSave).toHaveBeenCalledWith({ sameScript: true })
      expect(
        await screen.findByText('Your changes have been saved')
      ).toBeInTheDocument()
    })

    test('starts checked when the question uses it', async () => {
      await renderModal({ sameScript: true })

      expect(
        screen.getByRole('checkbox', { name: 'Use for all languages' })
      ).toBeChecked()
    })
  })

  describe('without permission to save scripts', () => {
    test('shows the scripts read-only, with a note and without Save', async () => {
      await renderModal({ readOnly: true })

      expect(screen.getByTestId('script-code')).toHaveAttribute('readonly')
      expect(
        screen.getByRole('checkbox', { name: 'Use for all languages' })
      ).toBeDisabled()
      expect(
        screen.getByText(
          'You do not have sufficient permissions to update the script.'
        )
      ).toBeInTheDocument()
      expect(
        screen.queryByRole('button', { name: 'Save' })
      ).not.toBeInTheDocument()
      expect(screen.getByRole('button', { name: 'Cancel' })).toBeEnabled()
    })
  })

  describe('preview', () => {
    const previewName = 'Preview question (opens in new tab)'
    const unsavedHint = 'You have unsaved changes. Save to preview them.'

    // The opened preview tab
    let previewWindow

    beforeEach(() => {
      previewWindow = { opener: window }
      jest.spyOn(window, 'open').mockImplementation(() => previewWindow)
    })

    afterEach(() => {
      window.open.mockRestore()
    })

    test('cuts the preview tab off from the editor: The script must not reach it', async () => {
      await renderModal()

      await userEvent.click(screen.getByRole('button', { name: previewName }))

      expect(previewWindow.opener).toBeNull()
    })

    test("is disabled while the question isn't created on the server yet", async () => {
      await renderModal({ canPreview: false })
      const preview = screen.getByRole('button', { name: previewName })

      expect(preview).toHaveAttribute('aria-disabled', 'true')
      expect(preview).toHaveAccessibleDescription(
        'The question is being saved. Try again in a moment.'
      )
      await userEvent.click(preview)
      expect(window.open).not.toHaveBeenCalled()
    })

    test('opens the saved question in the preview tab, in the language of the tab', async () => {
      await renderModal()

      await userEvent.click(screen.getByRole('button', { name: previewName }))
      expect(window.open).toHaveBeenLastCalledWith(
        '/preview/en',
        'question-preview-12'
      )

      await userEvent.click(screen.getByRole('tab', { name: 'German' }))
      await userEvent.click(screen.getByRole('button', { name: previewName }))
      expect(window.open).toHaveBeenLastCalledWith(
        '/preview/de',
        'question-preview-12'
      )
    })

    test('is disabled while a script has unsaved changes, and enabled again after Save', async () => {
      await renderModal()
      const preview = screen.getByRole('button', { name: previewName })

      await userEvent.type(screen.getByTestId('script-code'), ';')

      expect(preview).toHaveAttribute('aria-disabled', 'true')
      expect(preview).toHaveAccessibleDescription(unsavedHint)
      await userEvent.click(preview)
      expect(window.open).not.toHaveBeenCalled()

      await userEvent.click(screen.getByRole('button', { name: 'Save' }))
      await screen.findByText('Your changes have been saved')

      expect(preview).toHaveAttribute('aria-disabled', 'false')
      await userEvent.click(preview)
      expect(window.open).toHaveBeenCalled()
    })

    test('is disabled while "Use for all languages" has an unsaved change', async () => {
      await renderModal()

      await userEvent.click(
        screen.getByRole('checkbox', { name: 'Use for all languages' })
      )

      expect(screen.getByRole('button', { name: previewName })).toHaveAttribute(
        'aria-disabled',
        'true'
      )
    })

    test('stays focusable while disabled and explains why in a tooltip', async () => {
      await renderModal()
      await userEvent.type(screen.getByTestId('script-code'), ';')

      const preview = screen.getByRole('button', { name: previewName })
      preview.focus()

      expect(preview).toHaveFocus()
      expect(await screen.findByRole('tooltip')).toHaveTextContent(unsavedHint)
    })
  })

  describe('full-screen editor', () => {
    const openFullScreen = () =>
      userEvent.click(
        screen.getByRole('button', { name: 'Open full-screen editor' })
      )

    test('shows the script of the active language, with the language in its title', async () => {
      await renderModal()
      await userEvent.click(screen.getByRole('tab', { name: 'German' }))

      await openFullScreen()

      expect(
        await screen.findByRole('heading', {
          name: 'Edit question using JavaScript – German',
        })
      ).toBeInTheDocument()
      expect(await screen.findByTestId('full-screen-code')).toHaveValue(
        scripts.de
      )
    })

    test('Apply copies the code back to the tab, as an unsaved change', async () => {
      const { onSave } = await renderModal()
      await openFullScreen()

      const fullScreenCode = await screen.findByTestId('full-screen-code')
      await userEvent.clear(fullScreenCode)
      await userEvent.type(fullScreenCode, 'alert(2)')
      await userEvent.click(screen.getByRole('button', { name: 'Apply' }))

      expect(await screen.findByTestId('script-code')).toHaveValue('alert(2)')
      expect(onSave).not.toHaveBeenCalled()
      expect(
        screen.getByRole('button', {
          name: 'Preview question (opens in new tab)',
        })
      ).toHaveAttribute('aria-disabled', 'true')
    })

    test('Cancel returns without the changes and keeps the unsaved changes of the modal', async () => {
      await renderModal()
      await userEvent.click(screen.getByRole('tab', { name: 'German' }))
      await userEvent.type(screen.getByTestId('script-code'), ';')

      await openFullScreen()
      await userEvent.type(await screen.findByTestId('full-screen-code'), '!')
      await userEvent.click(screen.getByRole('button', { name: 'Cancel' }))

      // Still the German tab, with the change made before
      expect(await screen.findByTestId('script-code')).toHaveValue(
        `${scripts.de};`
      )
      expect(screen.getByRole('tab', { name: 'German' })).toHaveAttribute(
        'aria-selected',
        'true'
      )
    })

    test('returns the focus to its button when it closes', async () => {
      await renderModal()
      await openFullScreen()
      await screen.findByTestId('full-screen-code')

      await userEvent.click(screen.getByRole('button', { name: 'Cancel' }))

      await waitFor(() =>
        expect(
          screen.getByRole('button', { name: 'Open full-screen editor' })
        ).toHaveFocus()
      )
    })

    test('is read-only without permission to save scripts, without Apply', async () => {
      await renderModal({ readOnly: true })
      await openFullScreen()

      expect(await screen.findByTestId('full-screen-code')).toHaveAttribute(
        'readonly'
      )
      expect(
        screen.queryByRole('button', { name: 'Apply' })
      ).not.toBeInTheDocument()
    })
  })
})
