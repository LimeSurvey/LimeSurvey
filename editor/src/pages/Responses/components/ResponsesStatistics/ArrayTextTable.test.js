import 'tests/mocks'

import { render, screen, within } from '@testing-library/react'

import { useQuestionResponses } from 'hooks'

import { ArrayTextTable } from './ArrayTextTable.js'

global.t = (key) => key

jest.mock('hooks', () => ({
  ...jest.requireActual('hooks'),
  useQuestionResponses: jest.fn(),
}))

jest.mock('hooks/useInViewport', () => ({
  useIsInViewport: () => [{ current: null }, true],
}))

const columns = [
  { key: 'Q1_S1_S3', primary: 'Option A', secondary: 'Price' },
  { key: 'Q1_S1_S4', primary: 'Option A', secondary: 'Amount' },
  { key: 'Q1_S2_S3', primary: 'Option B', secondary: 'Price' },
]

const rows = [
  {
    responseId: 7,
    date: '2026-12-10 08:48:29',
    cells: { Q1_S1_S3: '0', Q1_S1_S4: '2.5', Q1_S2_S3: '' },
  },
  {
    responseId: 5,
    date: '2026-12-10 08:40:42',
    cells: { Q1_S1_S3: '12', Q1_S1_S4: null, Q1_S2_S3: '1' },
  },
]

const mockResponses = (overrides = {}) =>
  useQuestionResponses.mockReturnValue({
    columns,
    rows,
    totalResults: rows.length,
    isLoading: false,
    hasNextPage: false,
    fetchNextPage: jest.fn(),
    isFetchingNextPage: false,
    ...overrides,
  })

const renderTable = (props = {}) =>
  render(
    <ArrayTextTable surveyId={1} questionCode="Q1" fields={[]} {...props} />
  )

const headers = () =>
  screen.getAllByRole('columnheader').map((header) => header.textContent)

const rowCells = (index) =>
  within(screen.getAllByRole('row')[index + 1])
    .getAllByRole('cell')
    .map((cell) => cell.textContent)

describe('ArrayTextTable with numbers', () => {
  beforeEach(() => {
    mockResponses()
  })

  test('shows one Participant column and one combined column per row and column item', () => {
    renderTable({ numeric: true })

    expect(headers()).toEqual([
      'Participant',
      'Option A - Price',
      'Option A - Amount',
      'Option B - Price',
    ])
  })

  test('shows the response ID and the raw values, keeping 0 and decimals', () => {
    renderTable({ numeric: true })

    expect(rowCells(0)).toEqual(['7', '0', '2.5', ''])
    expect(rowCells(1)).toEqual(['5', '12', '', '1'])
  })

  test('starts every value column at 200px', () => {
    const { container } = renderTable({ numeric: true })

    const widths = [...container.querySelectorAll('col')].map(
      (col) => col.style.width
    )
    expect(widths).toEqual(['', '200px', '200px', '200px'])
  })

  test('rechecks for a cut-off header when its label changes', () => {
    const widths = {
      scrollWidth: function () {
        return this.textContent.length * 10
      },
      clientWidth: () => 200,
    }
    Object.entries(widths).forEach(([name, get]) =>
      Object.defineProperty(HTMLElement.prototype, name, {
        configurable: true,
        get,
      })
    )

    try {
      const { container, rerender } = renderTable({ numeric: true })
      const focusable = () =>
        container.querySelectorAll(
          '.responses-statistics-array-numbers-header[tabindex="0"]'
        ).length
      expect(focusable()).toBe(0)

      mockResponses({
        columns: [
          { ...columns[0], secondary: 'Price per unit in euros' },
          ...columns.slice(1),
        ],
      })
      rerender(
        <ArrayTextTable surveyId={1} questionCode="Q1" fields={[]} numeric />
      )
      expect(focusable()).toBe(1)
    } finally {
      Object.keys(widths).forEach((name) => delete HTMLElement.prototype[name])
    }
  })

  test('shows the empty state when no response answered the question', () => {
    mockResponses({ rows: [] })
    renderTable({ numeric: true })

    expect(
      screen.getByText('There are no responses for this question yet.')
    ).toBeInTheDocument()
  })
})

describe('ArrayTextTable with texts', () => {
  beforeEach(() => {
    mockResponses()
  })

  test('keeps the Date column and no fixed widths', () => {
    const { container } = renderTable()

    expect(headers()[0]).toBe('Date')
    expect(
      [...container.querySelectorAll('col')].every((col) => !col.style.width)
    ).toBe(true)
  })
})
