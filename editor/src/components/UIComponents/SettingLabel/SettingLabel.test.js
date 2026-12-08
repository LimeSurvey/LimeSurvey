// Import shared mocks
import 'tests/mocks'

import { render, screen, waitFor } from '@testing-library/react'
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

  test('shows the help text in a tooltip on hover', async () => {
    render(<SettingLabel labelText="Hide tip" helpText="Hides the tip" />)

    const icon = screen.getByRole('button', { name: 'Help for Hide tip' })
    expect(icon).toHaveAccessibleDescription('Hides the tip')
    expect(screen.queryByRole('tooltip')).not.toBeInTheDocument()

    await userEvent.hover(icon)
    expect(await screen.findByRole('tooltip')).toHaveTextContent(
      'Hides the tip'
    )

    await userEvent.unhover(icon)
    await waitFor(() =>
      expect(screen.queryByRole('tooltip')).not.toBeInTheDocument()
    )
  })

  test('shows the help text in a tooltip on keyboard focus', async () => {
    render(<SettingLabel labelText="Hide tip" helpText="Hides the tip" />)

    await userEvent.tab()
    expect(
      screen.getByRole('button', { name: 'Help for Hide tip' })
    ).toHaveFocus()
    expect(await screen.findByRole('tooltip')).toHaveTextContent(
      'Hides the tip'
    )
  })

  /**
   * Renders a label with the given help text and returns the help element.
   * @param {string} helpText Help text of the setting.
   * @returns {HTMLElement} The element the help icon is described by.
   */
  const renderHelp = (helpText) => {
    render(<SettingLabel labelText="Other" helpText={helpText} />)
    const icon = screen.getByRole('button', { name: 'Help for Other' })
    return document.getElementById(icon.getAttribute('aria-describedby'))
  }

  test('keeps the basic formatting of the help text', () => {
    const help = renderHelp(
      'Uses <i>dd/mm</i>, <b>bold</b>, <em>em</em> and <strong>strong</strong><br>text'
    )

    expect(help.querySelector('i')).toHaveTextContent('dd/mm')
    expect(help.querySelector('b')).toHaveTextContent('bold')
    expect(help.querySelector('em')).toHaveTextContent('em')
    expect(help.querySelector('strong')).toHaveTextContent('strong')
    expect(help.querySelector('br')).toBeInTheDocument()
    expect(help).toHaveTextContent('Uses dd/mm, bold, em and strongtext')
  })

  test('decodes the entities of translations', () => {
    const help = renderHelp(
      `If a < b > c, &#39;Other&#39; &quot;Other&quot; "Other" &lt;b&gt;`
    )

    expect(help).toHaveTextContent(`If a < b > c, 'Other' "Other" "Other" <b>`)
    expect(help.querySelector('b')).not.toBeInTheDocument()
  })

  test('removes other tags and all attributes from the help text', () => {
    const help = renderHelp(
      'See <a href="https://example.org">the manual</a><img src="pic.png" alt="pic">, <b class="note" title="Note" style="color: red">bold</b><style>.note { color: red; }</style> <div>block</div>'
    )

    expect(help).toHaveTextContent('See the manual, bold block')
    expect(help.querySelector('a, img, style, div')).not.toBeInTheDocument()
    expect(help.querySelector('b').attributes).toHaveLength(0)
  })

  test('shows the formatted help in the tooltip', async () => {
    renderHelp('Uses <i>dd/mm</i>')

    await userEvent.hover(
      screen.getByRole('button', { name: 'Help for Other' })
    )
    const tooltip = await screen.findByRole('tooltip')
    expect(tooltip.querySelector('i')).toHaveTextContent('dd/mm')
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
