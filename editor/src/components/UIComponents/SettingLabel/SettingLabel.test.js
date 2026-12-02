// Import shared mocks
import 'tests/mocks'

import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

import { renderWithProviders } from 'tests/testUtils'

import { Input } from '../Input/Input'
import { Select } from '../Select/Select'
import { ToggleButtons } from '../Buttons/ToggleButtons'
import { SettingLabel } from './SettingLabel'

describe('SettingLabel', () => {
  beforeAll(() => {
    globalThis.t = (text) => text
  })

  test('shows only the label without a help text', () => {
    render(<SettingLabel labelText="Hide tip" />)

    expect(screen.getByText('Hide tip')).toBeInTheDocument()
    expect(screen.queryByRole('button')).not.toBeInTheDocument()
  })

  test('shows and hides the help text with the help button', async () => {
    render(<SettingLabel labelText="Hide tip" helpText="Hides the tip" />)

    const button = screen.getByRole('button', { name: 'Help for Hide tip' })
    const help = screen.getByText('Hides the tip')

    expect(button).toHaveAttribute('aria-expanded', 'false')
    expect(button).toHaveAttribute('aria-controls', help.id)
    expect(help).not.toBeVisible()

    await userEvent.click(button)
    expect(button).toHaveAttribute('aria-expanded', 'true')
    expect(help).toBeVisible()

    await userEvent.click(button)
    expect(help).not.toBeVisible()
  })

  test('shows the help as written, with entities of translations decoded', () => {
    render(
      <SettingLabel
        labelText="Other"
        helpText={`Uses <i>dd/mm</i> if a < b > c, 'Other' &#39;Other&#39; &quot;Other&quot; "Other" &lt;b&gt;`}
      />
    )

    expect(
      screen.getByText(
        `Uses <i>dd/mm</i> if a < b > c, 'Other' 'Other' "Other" "Other" <b>`
      )
    ).toBeInTheDocument()
  })
})

describe('Settings link their field to the label and help text', () => {
  test('Input', async () => {
    await renderWithProviders(
      <Input labelText="Display columns" helpText="Number of columns" />
    )

    expect(
      screen.getByLabelText('Display columns')
    ).toHaveAccessibleDescription('Number of columns')
  })

  test('Input without help text', async () => {
    await renderWithProviders(<Input labelText="Display columns" />)

    expect(screen.getByLabelText('Display columns')).not.toHaveAttribute(
      'aria-describedby'
    )
  })

  test('Select', async () => {
    await renderWithProviders(
      <Select
        labelText="Answer options order"
        helpText="Order of the answer options"
        options={[{ label: 'Normal', value: 'normal' }]}
      />
    )

    const input = screen.getByLabelText('Answer options order')
    expect(input).toHaveAttribute('role', 'combobox')
    // react-select keeps describing its input with the placeholder too
    expect(input.getAttribute('aria-describedby')).toMatch(/placeholder/)
    expect(input).toHaveAccessibleDescription(
      expect.stringContaining('Order of the answer options')
    )
  })

  test('ToggleButtons', async () => {
    await renderWithProviders(
      <ToggleButtons
        id="hide-tip"
        labelText="Hide tip"
        helpText="Hides the tip"
        toggleOptions={[
          { name: 'Yes', value: '1' },
          { name: 'No', value: '0' },
        ]}
      />
    )

    expect(
      screen.getByRole('group', { name: 'Hide tip' })
    ).toHaveAccessibleDescription('Hides the tip')
  })
})
