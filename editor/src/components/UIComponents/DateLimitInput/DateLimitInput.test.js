import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

import 'tests/mocks'
import { renderWithQueryClient } from 'tests/testUtils'

import { DateLimitInput } from './DateLimitInput'

const renderDateLimitInput = (props = {}) =>
  renderWithQueryClient(
    <DateLimitInput
      id="date-min"
      dataTestId="date-min-input"
      validationDelay={0}
      {...props}
    />
  )

describe('DateLimitInput', () => {
  // jsdom has no matchMedia, which MUI's calendar uses
  beforeAll(() => {
    window.matchMedia = (query) => ({
      matches: false,
      media: query,
      addListener: () => {},
      removeListener: () => {},
      addEventListener: () => {},
      removeEventListener: () => {},
    })
  })

  test('shows the stored value exactly as saved in a text input', async () => {
    const value = 'if(is_empty(S2), "2026-01-01", S2)'
    await renderDateLimitInput({ value })

    const input = screen.getByTestId('date-min-input')
    expect(input.type).toBe('text')
    expect(input.value).toBe(value)
  })

  test('shows the help text', async () => {
    await renderDateLimitInput({ helpText: 'Minimum allowed date' })

    expect(screen.getByText('Minimum allowed date')).toBeInTheDocument()
  })

  test('calls update with the typed value', async () => {
    const update = jest.fn()
    await renderDateLimitInput({ update })

    await userEvent.type(screen.getByTestId('date-min-input'), '"today"')

    expect(update).toHaveBeenLastCalledWith('"today"')
  })

  test('validates the value as a date limit and shows errors', async () => {
    const validateExpression = jest.fn().mockResolvedValue({
      valid: false,
      diagnostics: [{ severity: 'error', message: 'Undefined variable' }],
    })
    await renderDateLimitInput({ value: 'today', validateExpression })

    const message = await screen.findByText('Undefined variable')
    expect(message).toHaveClass('text-danger')
    expect(validateExpression).toHaveBeenCalledWith(
      'today',
      expect.any(AbortSignal),
      { dateLimit: true }
    )
  })

  test('shows warnings in the warning style', async () => {
    const validateExpression = jest.fn().mockResolvedValue({
      valid: true,
      diagnostics: [{ severity: 'warning', message: 'Check this' }],
    })
    await renderDateLimitInput({ value: 'P1', validateExpression })

    expect(await screen.findByText('Check this')).toHaveClass('text-warning')
  })

  test('does not validate an empty value', async () => {
    const validateExpression = jest.fn()
    await renderDateLimitInput({ value: '  ', validateExpression })

    await new Promise((resolve) => setTimeout(resolve, 10))
    expect(validateExpression).not.toHaveBeenCalled()
  })

  test('shows a warning when validation fails', async () => {
    const validateExpression = jest.fn().mockRejectedValue(new Error('500'))
    await renderDateLimitInput({
      value: 'P1',
      validateExpression,
    })

    await waitFor(() =>
      expect(document.querySelector('.text-warning')).toBeInTheDocument()
    )
  })

  test('ignores cancelled validation requests', async () => {
    const error = new Error('canceled')
    error.name = 'CanceledError'
    const validateExpression = jest.fn().mockRejectedValue(error)
    await renderDateLimitInput({
      value: 'P1',
      validateExpression,
    })

    await waitFor(() => expect(validateExpression).toHaveBeenCalled())
    expect(document.querySelector('.text-warning')).not.toBeInTheDocument()
  })

  test('opens the calendar on the month of a stored date', async () => {
    await renderDateLimitInput({ value: '2024-01-05' })

    await userEvent.click(screen.getByTestId('date-min-calendar'))

    const calendar = await screen.findByTestId('date-min-calendar-popover')
    expect(within(calendar).getByText('January 2024')).toBeInTheDocument()
    expect(
      within(calendar).getByRole('gridcell', { name: '5', selected: true })
    ).toBeInTheDocument()
  })

  test('opens the calendar without a selection for an expression', async () => {
    await renderDateLimitInput({ value: '"today"' })

    await userEvent.click(screen.getByTestId('date-min-calendar'))

    const calendar = await screen.findByTestId('date-min-calendar-popover')
    expect(
      within(calendar).queryByRole('gridcell', { selected: true })
    ).not.toBeInTheDocument()
  })

  test('writes the picked date to the setting and closes the calendar', async () => {
    const update = jest.fn()
    await renderDateLimitInput({ value: '2025-03-01', update })

    await userEvent.click(screen.getByTestId('date-min-calendar'))
    const calendar = await screen.findByTestId('date-min-calendar-popover')
    await userEvent.click(
      within(calendar).getByRole('gridcell', { name: '15' })
    )

    expect(update).toHaveBeenCalledWith('2025-03-15')
    await waitFor(() =>
      expect(
        screen.queryByTestId('date-min-calendar-popover')
      ).not.toBeInTheDocument()
    )
  })

  test('disables the calendar button for an active survey', async () => {
    await renderDateLimitInput({ activeDisabled: true })

    expect(screen.getByTestId('date-min-calendar')).toBeDisabled()
  })
})
