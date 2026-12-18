import { useEffect, useState } from 'react'
import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

import {
  INCLUDED,
  SOURCE,
  SURVEY_FIELD,
  createEmptyFilter,
} from '../ResponsesStatistics/StatisticsFiltersModal/utils'
import { ActiveFilters } from './ActiveFilters'

const questionOptions = [
  {
    value: 1,
    code: 'Q001',
    text: 'What is your current role in the organization?',
    kind: 'answers',
    answerOptions: [
      { value: 'A1', label: 'Product management' },
      { value: 'A2', label: 'Product design' },
    ],
  },
]

const questionFilter = () => ({
  ...createEmptyFilter(),
  questionQid: 1,
  questionKind: 'answers',
  answerCodes: ['A1', 'A2'],
})

const includedFilter = () => ({
  ...createEmptyFilter(),
  source: SOURCE.SURVEY_DATA,
  surveyField: SURVEY_FIELD.INCLUDED,
  included: INCLUDED.COMPLETE,
})

const responseIdFilter = () => ({
  ...createEmptyFilter(),
  source: SOURCE.SURVEY_DATA,
  surveyField: SURVEY_FIELD.RESPONSE_ID,
  numberMin: '10',
  numberMax: '50',
})

// Stands in for the Responses page, which owns the filters, the expanded state
// and the Filter button. Changing `tab` remounts the chips, as switching
// between the tabs does.
const Page = ({
  appliedFilters,
  initialTimeFrame = null,
  tab = 'statistics',
}) => {
  const [filters, setFilters] = useState(appliedFilters)
  const [expanded, setExpanded] = useState(false)
  const [timeFrame, setTimeFrame] = useState(initialTimeFrame)

  useEffect(() => setFilters(appliedFilters), [appliedFilters])

  return (
    <>
      <button type="button" className="time-frame-button">
        All time
      </button>
      <button type="button" className="filter-button">
        Filter
      </button>
      <ActiveFilters
        key={tab}
        appliedFilters={filters}
        questionOptions={questionOptions}
        survey={{}}
        expanded={expanded}
        setExpanded={setExpanded}
        onRemove={(id) =>
          setFilters((current) => current.filter((filter) => filter.id !== id))
        }
        timeFrame={timeFrame}
        onClearTimeFrame={() => setTimeFrame(null)}
      />
    </>
  )
}

const renderChips = (appliedFilters) => {
  const result = render(<Page appliedFilters={appliedFilters} />)
  return {
    ...result,
    rerenderChips: (filters, tab) =>
      result.rerender(<Page appliedFilters={filters} tab={tab} />),
  }
}

const chipList = () => screen.getByRole('list', { name: 'Active filters' })

const chipLabels = () =>
  within(chipList())
    .getAllByRole('listitem')
    .map(
      (chip) =>
        chip.querySelector('.responses-active-filters-chip-label')?.firstChild
          .textContent ?? chip.textContent
    )

const removeButton = (label) =>
  within(chipList()).getByRole('button', { name: `Remove filter ${label}` })

describe('ActiveFilters', () => {
  beforeAll(() => {
    globalThis.t = (text) => text
  })

  test('renders nothing when no filter is applied', () => {
    renderChips([])

    expect(
      screen.queryByRole('list', { name: 'Active filters' })
    ).not.toBeInTheDocument()
  })

  test('shows one chip per applied filter row', () => {
    renderChips([questionFilter(), includedFilter()])

    expect(chipLabels()).toEqual(['Q001 (2)', 'Included responses: Complete'])
  })

  describe('with a time frame', () => {
    const timeFrame = { from: '2026-04-10', to: '2026-04-22' }

    test('shows it first, as the bare range', () => {
      render(
        <Page
          appliedFilters={[questionFilter()]}
          initialTimeFrame={timeFrame}
        />
      )

      expect(chipLabels()).toEqual(['10 Apr 2026 – 22 Apr 2026', 'Q001 (2)'])
    })

    test('names what it filters on in the tooltip', async () => {
      const user = userEvent.setup()
      render(<Page appliedFilters={[]} initialTimeFrame={timeFrame} />)

      await user.hover(
        within(chipList()).getByText('10 Apr 2026 – 22 Apr 2026')
      )

      expect(await screen.findByRole('tooltip')).toHaveTextContent(
        'Date range (Date last action)'
      )
    })

    test('its ✕ clears the time frame and keeps the filters', async () => {
      const user = userEvent.setup()
      render(
        <Page
          appliedFilters={[questionFilter()]}
          initialTimeFrame={timeFrame}
        />
      )

      await user.click(removeButton('10 Apr 2026 – 22 Apr 2026'))

      expect(chipLabels()).toEqual(['Q001 (2)'])
      expect(removeButton('Q001 (2)')).toHaveFocus()
    })

    test('hands the focus back to "All time" once no chip is left', async () => {
      const user = userEvent.setup()
      render(<Page appliedFilters={[]} initialTimeFrame={timeFrame} />)

      await user.click(removeButton('10 Apr 2026 – 22 Apr 2026'))

      expect(screen.getByRole('button', { name: 'All time' })).toHaveFocus()
    })
  })

  describe('removing a filter', () => {
    const threeFilters = () => [
      questionFilter(),
      includedFilter(),
      responseIdFilter(),
    ]

    test('the ✕ drops only that filter row', async () => {
      const user = userEvent.setup()
      renderChips(threeFilters())

      await user.click(removeButton('Included responses: Complete'))

      expect(chipLabels()).toEqual(['Q001 (2)', 'Response ID: 10 – 50'])
    })

    test('the ✕ can be reached with the keyboard', async () => {
      const user = userEvent.setup()
      renderChips([questionFilter()])

      await user.tab() // All time button
      await user.tab() // Filter button
      await user.tab() // chip label, for its tooltip
      await user.tab()

      expect(removeButton('Q001 (2)')).toHaveFocus()
    })

    test('Enter on the ✕ removes the filter', async () => {
      const user = userEvent.setup()
      renderChips([questionFilter()])

      removeButton('Q001 (2)').focus()
      await user.keyboard('{Enter}')

      expect(
        screen.queryByRole('list', { name: 'Active filters' })
      ).not.toBeInTheDocument()
      expect(screen.getByRole('button', { name: 'Filter' })).toHaveFocus()
    })

    test('hands the focus to the next chip', async () => {
      const user = userEvent.setup()
      renderChips(threeFilters())

      await user.click(removeButton('Included responses: Complete'))

      expect(removeButton('Response ID: 10 – 50')).toHaveFocus()
    })

    test('hands the focus to the previous chip after the last one', async () => {
      const user = userEvent.setup()
      renderChips(threeFilters())

      await user.click(removeButton('Response ID: 10 – 50'))

      expect(removeButton('Included responses: Complete')).toHaveFocus()
    })

    test('hands the focus to the Filter button once no chip is left', async () => {
      const user = userEvent.setup()
      renderChips([questionFilter()])

      await user.click(removeButton('Q001 (2)'))

      expect(
        screen.queryByRole('list', { name: 'Active filters' })
      ).not.toBeInTheDocument()
      expect(screen.getByRole('button', { name: 'Filter' })).toHaveFocus()
    })
  })

  test('skips rows that are not complete, as they are not applied', () => {
    renderChips([questionFilter(), createEmptyFilter()])

    expect(within(chipList()).getAllByRole('listitem')).toHaveLength(1)
  })

  test('shows the question and the chosen values on hover', async () => {
    const user = userEvent.setup()
    renderChips([questionFilter()])

    await user.hover(within(chipList()).getByText('Q001 (2)'))

    const tooltip = await screen.findByRole('tooltip')
    expect(tooltip).toHaveTextContent(
      'What is your current role in the organization?'
    )
    expect(
      within(tooltip)
        .getAllByRole('listitem')
        .map((item) => item.textContent)
    ).toEqual(['Product management', 'Product design'])
  })

  test('describes the focused label with its tooltip, for screen readers', async () => {
    const user = userEvent.setup()
    renderChips([questionFilter()])
    const label = within(chipList()).getByText('Q001 (2)')

    label.focus()
    const tooltip = await screen.findByRole('tooltip')

    expect(label).toHaveAttribute('aria-describedby', tooltip.id)
    await user.tab()
    expect(label).not.toHaveAttribute('aria-describedby')
  })

  test('reads out the tooltip details with the label', () => {
    render(
      <Page
        appliedFilters={[questionFilter(), includedFilter()]}
        initialTimeFrame={{ from: '2026-04-10', to: '2026-04-22' }}
      />
    )

    const labels = [
      ...chipList().querySelectorAll('.responses-active-filters-chip-label'),
    ].map((label) => label.textContent)

    expect(labels).toEqual([
      '10 Apr 2026 – 22 Apr 2026, Date range (Date last action)',
      'Q001 (2), What is your current role in the organization?, Product management, Product design',
      'Included responses: Complete',
    ])
    expect(
      chipList().querySelectorAll(
        '.responses-active-filters-chip-label .visually-hidden'
      )
    ).toHaveLength(2)
  })

  test('has no "Show more" when every chip fits', () => {
    renderChips([questionFilter(), includedFilter()])

    expect(
      within(chipList()).queryByRole('button', { name: 'Show more' })
    ).not.toBeInTheDocument()
  })

  describe('when the chips do not fit on one line', () => {
    beforeEach(() => {
      jest
        .spyOn(HTMLElement.prototype, 'offsetWidth', 'get')
        .mockReturnValue(100)
      jest
        .spyOn(HTMLElement.prototype, 'clientWidth', 'get')
        .mockReturnValue(250)
    })

    afterEach(() => {
      jest.restoreAllMocks()
    })

    test('shows what fits and "Show more", which shows the rest and "Show less"', async () => {
      const user = userEvent.setup()
      renderChips([questionFilter(), includedFilter(), questionFilter()])

      expect(within(chipList()).getAllByText(/Q001|Included/)).toHaveLength(1)

      await user.click(
        within(chipList()).getByRole('button', { name: 'Show more' })
      )
      expect(within(chipList()).getAllByText(/Q001|Included/)).toHaveLength(3)

      await user.click(
        within(chipList()).getByRole('button', { name: 'Show less' })
      )
      expect(within(chipList()).getAllByText(/Q001|Included/)).toHaveLength(1)
    })

    test('keeps the list on one line only while collapsed', async () => {
      const user = userEvent.setup()
      renderChips([questionFilter(), includedFilter(), questionFilter()])

      expect(chipList()).toHaveClass('is-collapsed')

      await user.click(
        within(chipList()).getByRole('button', { name: 'Show more' })
      )

      expect(chipList()).not.toHaveClass('is-collapsed')
    })

    test('starts on one line again after the chips fitted in between', async () => {
      const user = userEvent.setup()
      const manyFilters = [questionFilter(), includedFilter(), questionFilter()]
      const { rerenderChips } = renderChips(manyFilters)

      await user.click(
        within(chipList()).getByRole('button', { name: 'Show more' })
      )
      rerenderChips([questionFilter()])
      rerenderChips(manyFilters)

      expect(within(chipList()).getAllByText(/Q001|Included/)).toHaveLength(1)
      expect(
        within(chipList()).getByRole('button', { name: 'Show more' })
      ).toBeInTheDocument()
    })

    test('stays expanded when switching to the other tab and back', async () => {
      const user = userEvent.setup()
      const manyFilters = [questionFilter(), includedFilter(), questionFilter()]
      const { rerenderChips } = renderChips(manyFilters)

      await user.click(
        within(chipList()).getByRole('button', { name: 'Show more' })
      )
      rerenderChips(manyFilters, 'responses')

      expect(within(chipList()).getAllByText(/Q001|Included/)).toHaveLength(3)
      expect(
        within(chipList()).getByRole('button', { name: 'Show less' })
      ).toBeInTheDocument()

      rerenderChips(manyFilters, 'statistics')

      expect(within(chipList()).getAllByText(/Q001|Included/)).toHaveLength(3)
    })

    test('starts on one line again after all filters were removed', async () => {
      const user = userEvent.setup()
      const manyFilters = [questionFilter(), includedFilter(), questionFilter()]
      const { rerenderChips } = renderChips(manyFilters)

      await user.click(
        within(chipList()).getByRole('button', { name: 'Show more' })
      )
      rerenderChips([])
      rerenderChips(manyFilters)

      expect(within(chipList()).getAllByText(/Q001|Included/)).toHaveLength(1)
    })

    test('stays expanded while removing chips, until the rest fit', async () => {
      const user = userEvent.setup()
      renderChips([
        questionFilter(),
        includedFilter(),
        responseIdFilter(),
        questionFilter(),
      ])

      await user.click(
        within(chipList()).getByRole('button', { name: 'Show more' })
      )
      await user.click(removeButton('Response ID: 10 – 50'))

      expect(chipLabels()).toHaveLength(3 + 1) // + "Show less"
      expect(
        within(chipList()).getByRole('button', { name: 'Show less' })
      ).toBeInTheDocument()

      await user.click(removeButton('Included responses: Complete'))

      expect(chipLabels()).toEqual(['Q001 (2)', 'Q001 (2)'])
    })

    describe('removing a chip while collapsed', () => {
      const fourFilters = () => [
        questionFilter(),
        includedFilter(),
        responseIdFilter(),
        {
          ...createEmptyFilter(),
          source: SOURCE.SURVEY_DATA,
          surveyField: SURVEY_FIELD.SEED,
        },
      ]

      test('hands the focus to the previous shown chip, not a hidden one', async () => {
        jest
          .spyOn(HTMLElement.prototype, 'clientWidth', 'get')
          .mockReturnValue(320)
        const user = userEvent.setup()
        renderChips(fourFilters())

        await user.click(removeButton('Included responses: Complete'))

        expect(removeButton('Q001 (2)')).toHaveFocus()
      })

      test('hands the focus to the next chip when only one was shown', async () => {
        const user = userEvent.setup()
        renderChips(fourFilters())

        await user.click(removeButton('Q001 (2)'))

        expect(removeButton('Included responses: Complete')).toHaveFocus()
      })
    })
  })
})
