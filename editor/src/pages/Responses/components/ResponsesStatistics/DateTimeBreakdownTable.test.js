import 'tests/mocks'

import { fireEvent, render, screen } from '@testing-library/react'

import { useUserDateFnsFormat } from 'hooks'

import { DateTimeBreakdownTable } from './DateTimeBreakdownTable.js'

jest.mock('hooks', () => ({
  ...jest.requireActual('hooks'),
  useUserDateFnsFormat: jest.fn(() => 'PP'),
}))

global.t = (key) => key

const makeRows = (count) =>
  Array.from({ length: count }, (_, index) => ({
    date: '2026-01-14',
    time: `10:${String(index % 60).padStart(2, '0')}:${String(
      Math.floor(index / 60)
    ).padStart(2, '0')}`,
    count: 1,
  }))

const dataRows = () => screen.getAllByRole('row').length - 1
const loadMore = () => screen.queryByRole('button', { name: 'Load more' })

describe('DateTimeBreakdownTable', () => {
  afterEach(() => {
    useUserDateFnsFormat.mockReturnValue('PP')
  })

  test('shows the days in the user date format', () => {
    useUserDateFnsFormat.mockReturnValue('dd.MM.yyyy')
    render(<DateTimeBreakdownTable rows={makeRows(1)} hasTime showDate />)

    expect(screen.getByText('14.01.2026')).toBeInTheDocument()
  })

  test('a short list has no Load more', () => {
    render(<DateTimeBreakdownTable rows={makeRows(50)} hasTime />)

    expect(dataRows()).toBe(50)
    expect(loadMore()).not.toBeInTheDocument()
  })

  test('Load more draws the rows in steps and then goes away', () => {
    render(<DateTimeBreakdownTable rows={makeRows(120)} hasTime />)
    expect(dataRows()).toBe(50)

    fireEvent.click(loadMore())
    expect(dataRows()).toBe(100)

    fireEvent.click(loadMore())
    expect(dataRows()).toBe(120)
    expect(loadMore()).not.toBeInTheDocument()
  })

  test('the focus stays on the table when the button goes away', () => {
    const { container } = render(
      <DateTimeBreakdownTable rows={makeRows(60)} hasTime />
    )

    const button = loadMore()
    button.focus()
    fireEvent.click(button)

    expect(
      container.querySelector('.responses-statistics-date-table')
    ).toHaveFocus()
  })
})
