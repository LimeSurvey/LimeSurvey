import { useState } from 'react'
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

// Stands in for the Responses page, which owns the expanded state. Changing
// `tab` remounts the chips, as switching between the tabs does.
const Page = ({ appliedFilters, tab = 'statistics' }) => {
  const [expanded, setExpanded] = useState(false)
  return (
    <ActiveFilters
      key={tab}
      appliedFilters={appliedFilters}
      questionOptions={questionOptions}
      survey={{}}
      expanded={expanded}
      setExpanded={setExpanded}
    />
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

describe('ActiveFilters', () => {
  beforeAll(() => {
    globalThis.t = (text) => text
  })

  test('renders nothing when no filter is applied', () => {
    const { container } = renderChips([])

    expect(container).toBeEmptyDOMElement()
  })

  test('shows one chip per applied filter row', () => {
    renderChips([questionFilter(), includedFilter()])

    const chips = within(chipList()).getAllByRole('listitem')
    expect(chips.map((chip) => chip.textContent)).toEqual([
      'Q001 (2)',
      'Included responses: Complete',
    ])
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
  })
})
