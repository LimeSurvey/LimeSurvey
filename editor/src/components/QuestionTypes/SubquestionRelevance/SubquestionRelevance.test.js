import 'tests/mocks'

import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

import { SwalAlert } from 'helpers'

import { SUBQUESTION_RELEVANCE_TITLE_ID } from './SubquestionRelevanceOverlay'
import {
  RELEVANCE_HELP_URL,
  SubquestionRelevanceHeader,
  SubquestionRelevanceInput,
} from './'

jest.unmock('sweetalert2')
jest.unmock('sweetalert2-react-content')

jest.mock('react-router-dom', () => ({
  ...jest.requireActual('react-router-dom'),
  useParams: () => ({ surveyId: '1' }),
}))

jest.mock('hooks', () => ({
  ...jest.requireActual('hooks'),
  useExpressionScriptValidation: () => jest.fn(),
}))

jest.mock(
  'components/UIComponents/ExpressionScriptEditor/ExpressionScriptEditor',
  () => {
    const React = require('react')
    return {
      ExpressionScriptEditor: ({ value, onChange }) =>
        React.createElement('textarea', {
          'data-testid': 'expression-script-editor',
          value,
          'onChange': (event) => onChange(event.target.value),
        }),
    }
  }
)

const originalTranslate = globalThis.t

beforeAll(() => {
  globalThis.t = (text) => text
})

afterAll(() => {
  globalThis.t = originalTranslate
})

describe('SubquestionRelevanceInput', () => {
  afterEach(() => SwalAlert.close())

  const renderInput = (props = {}) =>
    render(
      <SubquestionRelevanceInput
        questionId={1}
        code="SQ001"
        label="<p>Apples</p>"
        relevance='Q1 == "Y"'
        onUpdate={jest.fn()}
        {...props}
      />
    )

  const openEditor = async () => {
    fireEvent.click(
      screen.getByRole('button', {
        name: 'Expand relevance equation for SQ001',
      })
    )
    return waitFor(() => screen.getByTestId('expression-script-editor'))
  }

  test('shows the relevance with a label naming the subquestion', () => {
    renderInput()

    expect(
      screen.getByRole('textbox', {
        name: 'Relevance equation for SQ001: Apples',
      })
    ).toHaveValue('Q1 == "Y"')
  })

  test.each([[''], [null], [undefined]])(
    'shows the placeholder 1 when the relevance is %p',
    (relevance) => {
      renderInput({ relevance })

      const field = screen.getByRole('textbox')
      expect(field).toHaveValue('')
      expect(field).toHaveAttribute('placeholder', '1')
    }
  )

  test('saves each change as you type', async () => {
    const onUpdate = jest.fn()
    renderInput({ relevance: '', onUpdate })

    await userEvent.type(screen.getByRole('textbox'), '0')

    expect(onUpdate).toHaveBeenCalledWith('0')
  })

  test('keeps the cursor in place while the change is being saved', async () => {
    const onUpdate = jest.fn()
    renderInput({ relevance: 'Q001', onUpdate })
    const field = screen.getByRole('textbox')

    await userEvent.type(field, '{backspace}S', {
      initialSelectionStart: 1,
      initialSelectionEnd: 1,
    })

    expect(field).toHaveValue('S001')
    expect(field.selectionStart).toBe(1)
    expect(onUpdate).toHaveBeenLastCalledWith('S001')
  })

  test('shows a relevance changed elsewhere', () => {
    const { rerender } = renderInput({ relevance: 'Q001' })

    rerender(
      <SubquestionRelevanceInput
        questionId={1}
        code="SQ001"
        label="<p>Apples</p>"
        relevance="Q002"
        onUpdate={jest.fn()}
      />
    )

    expect(screen.getByRole('textbox')).toHaveValue('Q002')
  })

  test('opens the modal for the subquestion with its relevance', async () => {
    renderInput()

    const editor = await openEditor()

    expect(editor).toHaveValue('Q1 == "Y"')
    expect(
      document.getElementById(SUBQUESTION_RELEVANCE_TITLE_ID)
    ).toHaveTextContent('Relevance equation for SQ001: Apples')
  })

  test('shows a label with HTML entities as plain text', () => {
    renderInput({ label: '<p>Apples &amp; Pears</p>' })

    expect(
      screen.getByRole('textbox', {
        name: 'Relevance equation for SQ001: Apples & Pears',
      })
    ).toBeInTheDocument()
  })

  test('shows a label with $ characters as written', async () => {
    renderInput({ label: "Pay $' or $& now" })

    await openEditor()

    expect(
      document.getElementById(SUBQUESTION_RELEVANCE_TITLE_ID)
    ).toHaveTextContent("Relevance equation for SQ001: Pay $' or $& now")
  })

  test('saves the modal only on Apply', async () => {
    const onUpdate = jest.fn()
    renderInput({ onUpdate })

    const editor = await openEditor()
    const apply = screen.getByRole('button', { name: 'Apply' })
    expect(apply).toBeDisabled()

    fireEvent.change(editor, { target: { value: ' Q2 == "N" ' } })
    expect(onUpdate).not.toHaveBeenCalled()

    fireEvent.click(apply)
    expect(onUpdate).toHaveBeenCalledWith('Q2 == "N"')
  })

  test('names the modal after its title heading', async () => {
    renderInput()

    await openEditor()

    const heading = document.getElementById(SUBQUESTION_RELEVANCE_TITLE_ID)
    expect(heading.tagName).toBe('H2')
    await waitFor(() =>
      expect(screen.getByRole('dialog')).toHaveAttribute(
        'aria-labelledby',
        SUBQUESTION_RELEVANCE_TITLE_ID
      )
    )
  })

  test('does not save when the modal is cancelled', async () => {
    const onUpdate = jest.fn()
    renderInput({ onUpdate })

    const editor = await openEditor()
    fireEvent.change(editor, { target: { value: 'Q2 == "N"' } })
    fireEvent.click(screen.getByRole('button', { name: 'Cancel' }))

    expect(onUpdate).not.toHaveBeenCalled()
  })
})

describe('SubquestionRelevanceHeader', () => {
  const helpButton = () =>
    screen.getByRole('button', { name: 'Help for Relevance equation' })
  const helpText = () =>
    screen.queryByText(
      'If all subquestions are hidden, the question is hidden too.'
    )

  test('opens the help and marks the button active', async () => {
    render(<SubquestionRelevanceHeader />)

    fireEvent.click(helpButton())

    expect(
      await screen.findByRole('link', {
        name: 'Learn more about relevance equation (opens in new tab)',
      })
    ).toHaveAttribute('href', RELEVANCE_HELP_URL)
    expect(helpButton()).toHaveClass('active')
    expect(helpButton()).toHaveAttribute('aria-expanded', 'true')
    expect(
      screen.getByRole('dialog', { name: 'Relevance equation' })
    ).toBeInTheDocument()
    await waitFor(() =>
      expect(document.activeElement).toHaveClass(
        'subquestion-relevance-help-content'
      )
    )
  })

  test('closes the help with a second click on the info button', async () => {
    render(<SubquestionRelevanceHeader />)

    await userEvent.click(helpButton())
    await screen.findByRole('link')
    await userEvent.click(helpButton())

    await waitFor(() => expect(helpText()).not.toBeInTheDocument())
    expect(helpButton()).toHaveAttribute('aria-expanded', 'false')
  })

  test('closes the help with the X', async () => {
    render(<SubquestionRelevanceHeader />)

    fireEvent.click(helpButton())
    await screen.findByRole('link')
    fireEvent.click(screen.getByRole('button', { name: 'Close' }))

    await waitFor(() => expect(helpText()).not.toBeInTheDocument())
    expect(helpButton()).not.toHaveClass('active')
    expect(helpButton()).toHaveFocus()
  })

  test('closes the help with Escape', async () => {
    render(<SubquestionRelevanceHeader />)

    fireEvent.click(helpButton())
    await screen.findByRole('link')
    fireEvent.keyUp(document, { key: 'Escape', code: 'Escape', keyCode: 27 })

    await waitFor(() => expect(helpText()).not.toBeInTheDocument())
  })

  test('closes the help with a click outside', async () => {
    render(
      <>
        <SubquestionRelevanceHeader />
        <p>outside</p>
      </>
    )

    fireEvent.click(helpButton())
    await screen.findByRole('link')
    fireEvent.click(screen.getByText('outside'))

    await waitFor(() => expect(helpText()).not.toBeInTheDocument())
  })
})
