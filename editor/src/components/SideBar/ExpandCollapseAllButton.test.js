import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

import { ExpandCollapseAllButton } from './ExpandCollapseAllButton'

describe('ExpandCollapseAllButton', () => {
  const originalT = globalThis.t

  beforeEach(() => {
    globalThis.t = (key) => key
  })

  afterEach(() => {
    globalThis.t = originalT
  })

  const renderButton = (props = {}) =>
    render(
      <ExpandCollapseAllButton
        isExpanded={false}
        onClick={() => {}}
        expandLabel="Expand all groups"
        collapseLabel="Collapse all groups"
        testId="btn-toggle-all"
        {...props}
      />
    )

  test('shows the expand icon and label while not everything is open', () => {
    renderButton()
    const button = screen.getByTestId('btn-toggle-all')

    expect(button).toHaveAttribute('aria-label', 'Expand all groups')
    expect(button.querySelector('i')).toHaveClass('ri-expand-up-down-line')
  })

  test('shows the collapse icon and label when everything is open', () => {
    renderButton({ isExpanded: true })
    const button = screen.getByTestId('btn-toggle-all')

    expect(button).toHaveAttribute('aria-label', 'Collapse all groups')
    expect(button.querySelector('i')).toHaveClass('ri-contract-up-down-line')
  })

  test('shows the tooltip on hover', async () => {
    renderButton({ isExpanded: true })

    await userEvent.hover(screen.getByTestId('btn-toggle-all'))

    expect(await screen.findByRole('tooltip')).toHaveTextContent('Collapse all')
  })

  test('calls onClick when clicked', async () => {
    const onClick = jest.fn()
    renderButton({ onClick })

    await userEvent.click(screen.getByTestId('btn-toggle-all'))

    expect(onClick).toHaveBeenCalledTimes(1)
  })
})
