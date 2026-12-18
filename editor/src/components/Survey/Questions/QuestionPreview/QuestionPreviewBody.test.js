import { fireEvent, render, screen } from '@testing-library/react'

import { QuestionBodyPreview } from './QuestionPreviewBody'

// A stand-in question type that reports a valid or an invalid (unsavable) input
jest.mock('../../../QuestionTypes/questionPreviewComponents', () => ({
  questionPreviewComponents: {
    stub: ({ onValueChange }) => (
      <>
        <button onClick={() => onValueChange('2001-02-03 00:00:00', 'k')}>
          valid
        </button>
        <button onClick={() => onValueChange(null, 'k', true)}>invalid</button>
      </>
    ),
  },
}))

jest.mock('helpers', () => ({
  ...jest.requireActual('helpers'),
  Toast: jest.fn(),
}))

// A question type added by a plugin, with its own preview component
jest.mock('plugins/PluginManager', () => ({
  __esModule: true,
  default: {
    getPlugin: (slot) =>
      slot === 'questiontypes:components'
        ? { demo_text: { preview: () => <span>plugin preview</span> } }
        : undefined,
  },
}))

global.t = (key) => key

const renderBody = (props = {}) =>
  render(
    <QuestionBodyPreview
      question={{ questionThemeName: 'stub', answers: [], subquestions: [] }}
      language="en"
      valueInfo={{ values: [{ key: 'k', value: '' }] }}
      {...props}
    />
  )

// The buttons row is hidden with opacity-0 while there is nothing to confirm or cancel
const buttonsAreShown = () =>
  !screen
    .getByRole('button', { name: 'Cancel' })
    .parentElement.classList.contains('opacity-0')

describe('QuestionBodyPreview', () => {
  it('keeps Cancel available after an invalid input, but not Confirm', () => {
    const onSave = jest.fn()
    renderBody({ onSave })
    expect(buttonsAreShown()).toBe(false)

    fireEvent.click(screen.getByText('valid'))
    fireEvent.click(screen.getByText('invalid'))

    expect(buttonsAreShown()).toBe(true)
    const confirm = screen.getByRole('button', { name: 'Confirm' })
    expect(confirm.disabled).toBe(true)
    fireEvent.click(confirm)
    expect(onSave).not.toHaveBeenCalled()
  })

  it('shows the preview component of a question type added by a plugin', () => {
    renderBody({
      question: {
        questionThemeName: 'demo_text',
        answers: [],
        subquestions: [],
      },
    })

    expect(screen.getByText('plugin preview')).toBeTruthy()
  })

  it('allows confirming again once the input is valid', () => {
    const onSave = jest.fn()
    renderBody({ onSave })

    fireEvent.click(screen.getByText('invalid'))
    fireEvent.click(screen.getByText('valid'))

    const confirm = screen.getByRole('button', { name: 'Confirm' })
    expect(confirm.disabled).toBe(false)
    fireEvent.click(confirm)
    expect(onSave).toHaveBeenCalledWith({ k: '2001-02-03 00:00:00' })
  })
})
