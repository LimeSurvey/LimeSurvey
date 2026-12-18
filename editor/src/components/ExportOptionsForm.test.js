import 'tests/mocks'

import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

import { ExportOptionsForm } from './ExportOptionsForm'

jest.mock('hooks', () => ({
  ...jest.requireActual('hooks'),
  useAppState: () => [undefined, jest.fn()],
}))

const participantFieldOptions = [
  { value: 'firstname', label: 'First name' },
  { value: 'lastname', label: 'Last name' },
  { value: 'attribute_1', label: 'Department' },
]

const renderForm = (props = {}) => {
  const onOptionsChange = jest.fn()
  render(
    <ExportOptionsForm
      surveyLanguage="en"
      onOptionsChange={onOptionsChange}
      {...props}
    />
  )
  const lastOptions = () => onOptionsChange.mock.calls.at(-1)[0]
  return { onOptionsChange, lastOptions }
}

describe('ExportOptionsForm participant fields', () => {
  beforeAll(() => {
    globalThis.t = (text) => text
  })

  test('hides the advanced options without participant fields', () => {
    const { lastOptions } = renderForm()

    expect(
      screen.queryByRole('button', { name: 'Advanced options' })
    ).not.toBeInTheDocument()
    expect(lastOptions().participantFields).toEqual([])
  })

  test('exports the checked participant fields in the order of the list', async () => {
    const user = userEvent.setup()
    const { lastOptions } = renderForm({ participantFieldOptions })

    const toggle = screen.getByRole('button', { name: 'Advanced options' })
    expect(toggle).toHaveAttribute('aria-expanded', 'false')
    expect(screen.queryByLabelText('Department')).not.toBeInTheDocument()

    await user.click(toggle)
    expect(toggle).toHaveAttribute('aria-expanded', 'true')
    expect(
      screen.getByRole('group', { name: 'Participant fields' })
    ).toBeInTheDocument()

    await user.click(screen.getByLabelText('Department'))
    await user.click(screen.getByLabelText('First name'))
    expect(lastOptions().participantFields).toEqual([
      'firstname',
      'attribute_1',
    ])

    await user.click(screen.getByLabelText('Department'))
    expect(lastOptions().participantFields).toEqual(['firstname'])
  })

  test('selects and deselects all participant fields', async () => {
    const user = userEvent.setup()
    const { lastOptions } = renderForm({ participantFieldOptions })

    await user.click(screen.getByRole('button', { name: 'Advanced options' }))
    await user.click(screen.getByRole('button', { name: 'Select all' }))
    expect(lastOptions().participantFields).toEqual([
      'firstname',
      'lastname',
      'attribute_1',
    ])

    await user.click(screen.getByRole('button', { name: 'Deselect all' }))
    expect(lastOptions().participantFields).toEqual([])
  })
})
