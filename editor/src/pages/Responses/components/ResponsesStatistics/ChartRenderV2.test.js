// Import shared mocks
import 'tests/mocks'

import { act, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

import { QT_COLON_ARRAY_NUMBERS, QT_D_DATE, QT_L_LIST } from 'helpers'
import { renderWithProviders } from 'tests/testUtils'

import { ChartRendererV2 } from './ChartRenderV2'
import { statisticsGraphs } from './ChartsUtils'

// Recharts' d3 dependencies are ESM-only and don't load under Jest; stub the
// charts and expose the orientation they receive and the "other" click.
jest.mock('./Charts/index.js', () => {
  const stub = (testId) => {
    const ChartStub = ({ orientation, onViewOther }) => (
      <div data-testid={testId} data-orientation={orientation}>
        {onViewOther && (
          <button data-testid={`${testId}-other`} onClick={onViewOther} />
        )}
      </div>
    )
    return ChartStub
  }
  return {
    BarChart: stub('bar-chart'),
    RankingBarChart: stub('ranking-bar-chart'),
    PieChart: stub('pie-chart'),
    StackedBarChart: stub('stacked-bar-chart'),
    GroupedBarChart: stub('grouped-bar-chart'),
    DualScaleDoughnutChart: stub('dual-scale-doughnut-chart'),
    RadarChart: stub('radar-chart'),
    LineChart: stub('line-chart'),
    PolarAreaChart: stub('polar-area-chart'),
    DoughnutChart: stub('doughnut-chart'),
  }
})

// The date/time views load their own data; stub them to see which one opens.
jest.mock('./DateTimeCalendar.js', () => ({
  DateTimeCalendar: () => <div data-testid="date-time-calendar" />,
}))
jest.mock('./DateTimeTable.js', () => ({
  DateTimeTable: () => <div data-testid="date-time-table" />,
}))
jest.mock('./ArrayTextTable.js', () => ({
  ArrayTextTable: ({ numeric }) => (
    <div data-testid="array-text-table" data-numeric={String(numeric)} />
  ),
}))

const data = [
  { key: 'A1', title: 'Every day', value: 2, percentageValue: 20 },
  { key: 'A2', title: 'Rarely', value: 8, percentageValue: 80 },
]

const renderCard = (props = {}) =>
  renderWithProviders(
    <ChartRendererV2
      data={data}
      surveyId={1}
      chartId="chart-1"
      question={{ type: QT_L_LIST, code: 'Q1', title: 'How often?' }}
      {...props}
    />
  )

const getCardToggle = (index = 0) =>
  document
    .getElementById(`chart-view-${index}`)
    .closest('.responses-statistics-chart-toggle')

const getChevron = (container = document.body) =>
  within(container).queryByRole('button', { name: 'Chart orientation' })

const getBarOption = (index = 0) =>
  screen.queryByTestId(`toggleButton-chart-view-${index}-option-0`)

const getBarIcon = (index = 0) =>
  (getBarOption(index) ?? getChevron(getCardToggle(index))).querySelector('i')

const expectMenuOpen = (isOpen, container) =>
  expect(getChevron(container)).toHaveAttribute('aria-expanded', String(isOpen))

describe('ChartRendererV2 bar chart orientation', () => {
  // jsdom doesn't implement scrollIntoView, used when the view changes.
  beforeAll(() => {
    Element.prototype.scrollIntoView = jest.fn()
  })

  test('shows the chevron only while the bar chart is active', async () => {
    await renderCard()
    expect(getChevron()).toBeInTheDocument()

    await userEvent.click(
      screen.getByTestId('toggleButton-chart-view-0-option-2')
    )
    expect(getChevron()).not.toBeInTheDocument()
  })

  test('makes the whole active bar chart button the flyout toggle', async () => {
    await renderCard()
    expect(getBarOption()).not.toBeInTheDocument()

    await userEvent.click(getBarIcon())
    expectMenuOpen(true)
  })

  test('selects the inactive bar chart button without opening the flyout', async () => {
    await renderCard()
    await userEvent.click(
      screen.getByTestId('toggleButton-chart-view-0-option-2')
    )
    await userEvent.click(getBarOption())

    expect(screen.getByTestId('bar-chart')).toBeInTheDocument()
    expectMenuOpen(false)
  })

  test('opens and closes the orientation flyout from the chevron', async () => {
    await renderCard()
    expect(screen.queryByRole('menu')).not.toBeInTheDocument()

    await userEvent.click(getChevron())
    expect(screen.getByRole('menu')).toBeInTheDocument()
    expectMenuOpen(true)

    await userEvent.click(getChevron())
    expectMenuOpen(false)
  })

  test('closes the flyout on Escape and returns focus to the chevron', async () => {
    await renderCard()
    await userEvent.click(getChevron())
    await userEvent.keyboard('{Escape}')
    expectMenuOpen(false)
    expect(getChevron()).toHaveFocus()
  })

  test('ignores Escape pressed outside the flyout', async () => {
    await renderWithProviders(
      <>
        <ChartRendererV2
          data={data}
          surveyId={1}
          chartId="chart-1"
          question={{ type: QT_L_LIST, code: 'Q1', title: 'How often?' }}
        />
        <button type="button">Outside</button>
      </>
    )
    await userEvent.click(getChevron())
    const outside = screen.getByRole('button', { name: 'Outside' })
    act(() => outside.focus())
    await userEvent.keyboard('{Escape}')
    expectMenuOpen(true)
    expect(outside).toHaveFocus()
  })

  test('opening with Space does not select an option', async () => {
    await renderCard()
    act(() => getChevron().focus())
    await userEvent.keyboard(' ')

    expectMenuOpen(true)
    expect(screen.getByTestId('bar-chart')).toHaveAttribute(
      'data-orientation',
      'vertical'
    )
  })

  test('moves between the flyout options with the arrow keys', async () => {
    await renderCard()
    act(() => getChevron().focus())
    await userEvent.keyboard('{Enter}')
    const vertical = screen.getByRole('menuitemradio', {
      name: 'Vertical bar chart',
    })
    const horizontal = screen.getByRole('menuitemradio', {
      name: 'Horizontal bar chart',
    })
    // Opening from the keyboard focuses the first option.
    expect(vertical).toHaveFocus()

    await userEvent.keyboard('{ArrowDown}')
    expect(horizontal).toHaveFocus()
    await userEvent.keyboard('{ArrowUp}')
    expect(vertical).toHaveFocus()
  })

  test('closes the flyout when tabbing out of it', async () => {
    await renderCard()
    act(() => getChevron().focus())
    await userEvent.keyboard('{Enter}')
    await userEvent.keyboard('{ArrowDown}')
    await userEvent.tab()
    expectMenuOpen(false)
  })

  test('closes the flyout on a click outside', async () => {
    await renderCard()
    await userEvent.click(getChevron())
    await userEvent.click(document.body)
    expectMenuOpen(false)
  })

  test('selecting an orientation updates the icon and closes the flyout', async () => {
    await renderCard()
    expect(getBarIcon()).toHaveClass('ri-bar-chart-line')

    await userEvent.click(getChevron())
    await userEvent.click(
      screen.getByRole('menuitemradio', { name: 'Horizontal bar chart' })
    )

    expectMenuOpen(false)
    expect(getBarIcon()).toHaveClass('ri-bar-chart-horizontal-line')
    expect(screen.getByTestId('bar-chart')).toHaveAttribute(
      'data-orientation',
      'horizontal'
    )
  })

  test('restores the last orientation after switching to another view', async () => {
    await renderCard()
    await userEvent.click(getChevron())
    await userEvent.click(
      screen.getByRole('menuitemradio', { name: 'Horizontal bar chart' })
    )

    // Table, then back to the bar chart.
    await userEvent.click(
      screen.getByTestId('toggleButton-chart-view-0-option-2')
    )
    await userEvent.click(
      screen.getByTestId('toggleButton-chart-view-0-option-0')
    )

    expect(getBarIcon()).toHaveClass('ri-bar-chart-horizontal-line')
    await userEvent.click(getChevron())
    expect(
      screen.getByRole('menuitemradio', { name: 'Horizontal bar chart' })
    ).toHaveAttribute('aria-checked', 'true')
  })

  test('changes the orientation of its own card only', async () => {
    await renderWithProviders(
      <>
        <ChartRendererV2
          data={data}
          index={0}
          surveyId={1}
          chartId="chart-1"
          question={{ type: QT_L_LIST, code: 'Q1', title: 'First' }}
        />
        <ChartRendererV2
          data={data}
          index={1}
          surveyId={1}
          chartId="chart-2"
          question={{ type: QT_L_LIST, code: 'Q2', title: 'Second' }}
        />
      </>
    )

    await userEvent.click(getChevron(getCardToggle(0)))
    await userEvent.click(
      screen.getByRole('menuitemradio', { name: 'Horizontal bar chart' })
    )

    expect(getBarIcon(0)).toHaveClass('ri-bar-chart-horizontal-line')
    expect(getBarIcon(1)).toHaveClass('ri-bar-chart-line')

    const [firstChart, secondChart] = screen.getAllByTestId('bar-chart')
    expect(firstChart).toHaveAttribute('data-orientation', 'horizontal')
    expect(secondChart).toHaveAttribute('data-orientation', 'vertical')
  })
})

describe('ChartRendererV2 "other" answers', () => {
  const dataWithOther = [
    ...data,
    {
      key: 'other',
      title: 'Other',
      value: 3,
      otherAnswers: [{ text: 'Darts', count: 3 }],
    },
  ]

  const getOtherAnswers = () =>
    document.querySelector('.responses-statistics-other-answers')

  beforeAll(() => {
    Element.prototype.scrollIntoView = jest.fn()
  })

  test('clicking "Other" in the bar chart opens and closes the list', async () => {
    await renderCard({ data: dataWithOther })
    expect(getOtherAnswers()).not.toBeInTheDocument()

    await userEvent.click(screen.getByTestId('bar-chart-other'))
    expect(getOtherAnswers()).toHaveTextContent('Darts')

    await userEvent.click(screen.getByTestId('bar-chart-other'))
    expect(getOtherAnswers()).not.toBeInTheDocument()
  })

  test('the list stays open in the table, where the "Other" row closes it', async () => {
    await renderCard({ data: dataWithOther })
    await userEvent.click(screen.getByTestId('bar-chart-other'))

    await userEvent.click(
      screen.getByTestId('toggleButton-chart-view-0-option-2')
    )
    expect(getOtherAnswers()).toBeInTheDocument()

    await userEvent.click(
      document.querySelector('.responses-statistics-table-other')
    )
    expect(getOtherAnswers()).not.toBeInTheDocument()
  })

  test('the table "Other" button keeps focus and announces the open list', async () => {
    await renderCard({ data: dataWithOther })
    await userEvent.click(
      screen.getByTestId('toggleButton-chart-view-0-option-2')
    )
    const button = document.querySelector('.responses-statistics-table-other')
    expect(button).toHaveAttribute('aria-expanded', 'false')

    await userEvent.click(button)

    expect(document.querySelector('.responses-statistics-table-other')).toBe(
      button
    )
    expect(button).toHaveFocus()
    expect(button).toHaveAttribute('aria-expanded', 'true')
    expect(button.getAttribute('aria-controls')).toBe(getOtherAnswers().id)
  })

  test('"Other" is not clickable without its answers', async () => {
    await renderCard({
      data: [...data, { key: 'other', title: 'Other', value: 3 }],
    })

    expect(screen.queryByTestId('bar-chart-other')).not.toBeInTheDocument()
  })

  test('an "Other" nobody chose opens no list, and is plain text in the table', async () => {
    await renderCard({
      data: [
        ...data,
        { key: 'other', title: 'Other', value: 0, otherAnswers: [] },
      ],
    })

    await userEvent.click(screen.getByTestId('bar-chart-other'))
    expect(getOtherAnswers()).not.toBeInTheDocument()

    await userEvent.click(
      screen.getByTestId('toggleButton-chart-view-0-option-2')
    )
    expect(
      document.querySelector('.responses-statistics-table-other')
    ).not.toBeInTheDocument()
    expect(screen.getByText('Other')).toBeInTheDocument()
  })
})

describe('ChartRendererV2 date/time question', () => {
  const dateQuestion = { type: QT_D_DATE, code: 'Q2', title: 'When?' }
  const dateData = [{ key: 'Q2', title: 'When?', value: 3 }]

  test('opens on the calendar and offers the table too', async () => {
    await renderCard({ data: dateData, question: dateQuestion })

    expect(screen.getByTestId('date-time-calendar')).toBeInTheDocument()
    expect(
      screen.getByTestId('toggleButton-chart-view-0-option-1')
    ).toBeInTheDocument()
    expect(
      screen.queryByTestId('toggleButton-chart-view-0-option-2')
    ).not.toBeInTheDocument()

    await userEvent.click(
      screen.getByTestId('toggleButton-chart-view-0-option-1')
    )
    expect(screen.getByTestId('date-time-table')).toBeInTheDocument()
  })

  test('opens on the table when the question setting asks for it', async () => {
    await renderCard({
      data: dateData,
      question: { ...dateQuestion, chartType: statisticsGraphs.TABLE },
    })

    expect(screen.getByTestId('date-time-table')).toBeInTheDocument()
  })

  test('a time-only question has no calendar, only the table', async () => {
    await renderCard({
      data: dateData,
      question: { ...dateQuestion, hasDate: false, hasTime: true },
    })

    expect(screen.queryByTestId('date-time-calendar')).not.toBeInTheDocument()
    expect(screen.getByTestId('date-time-table')).toBeInTheDocument()
  })
})

describe('ChartRendererV2 array (numbers) question', () => {
  const arrayNumbersQuestion = {
    type: QT_COLON_ARRAY_NUMBERS,
    code: 'Q3',
    title: 'How many?',
  }
  const arrayNumbersData = [
    {
      key: 'SQ001',
      title: 'Option A',
      value: 2,
      segments: [{ key: '11', title: 'Price', value: 3.5 }],
    },
  ]

  test('the table shows the raw responses and the chart still shows means', async () => {
    await renderCard({ data: arrayNumbersData, question: arrayNumbersQuestion })

    expect(screen.getByTestId('array-text-table')).toHaveAttribute(
      'data-numeric',
      'true'
    )
    expect(
      screen.queryByText(/of the subquestions \(rows\)/)
    ).not.toBeInTheDocument()

    await userEvent.click(
      screen.getByTestId('toggleButton-chart-view-0-option-0')
    )

    expect(screen.getByTestId('grouped-bar-chart')).toBeInTheDocument()
    expect(screen.getByText(/of the subquestions \(rows\)/)).toBeInTheDocument()
  })
})
