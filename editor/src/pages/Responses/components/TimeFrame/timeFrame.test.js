import {
  JOIN,
  SOURCE,
  SURVEY_FIELD,
  createEmptyFilter,
  toFilterSet,
} from '../ResponsesStatistics/StatisticsFiltersModal/utils'
import { getDayPickerLocale } from 'helpers/dateRangeUtils'

import {
  TIME_FRAME_ID,
  describeTimeFrame,
  formatTimeFrame,
  withTimeFrame,
} from './timeFrame'

const responseIdFilter = (join = JOIN.AND) => ({
  ...createEmptyFilter(),
  join,
  source: SOURCE.SURVEY_DATA,
  surveyField: SURVEY_FIELD.RESPONSE_ID,
  numberMin: '10',
})

const timeFrame = { from: '2026-04-10', to: '2026-04-22' }

describe('withTimeFrame', () => {
  test('leaves the filters alone without a time frame', () => {
    const filters = [responseIdFilter()]

    expect(withTimeFrame(filters, null)).toBe(filters)
  })

  test('adds the time frame as a Date last action row after the filters', () => {
    const filters = [responseIdFilter()]

    const result = withTimeFrame(filters, timeFrame)

    expect(result).toHaveLength(2)
    expect(result[0]).toBe(filters[0])
    expect(result[1]).toMatchObject({
      id: TIME_FRAME_ID,
      join: JOIN.AND,
      source: SOURCE.SURVEY_DATA,
      surveyField: SURVEY_FIELD.LAST_ACTION,
      dateFrom: '2026-04-10',
      dateTo: '2026-04-22',
    })
  })

  // Rows combine left to right: (A OR B) AND time frame.
  test('narrows OR-ed filters with AND, as the last row', () => {
    const filterSet = toFilterSet(
      withTimeFrame([responseIdFilter(), responseIdFilter(JOIN.OR)], timeFrame)
    )

    expect(filterSet.map((entry) => entry.join)).toEqual([
      JOIN.AND,
      JOIN.OR,
      JOIN.AND,
    ])
    expect(filterSet[2]).toMatchObject({
      join: JOIN.AND,
      source: SOURCE.SURVEY_DATA,
      field: SURVEY_FIELD.LAST_ACTION,
      dateFrom: '2026-04-10',
      dateTo: '2026-04-22',
    })
  })

  test('is the only row when no filter is applied', () => {
    expect(toFilterSet(withTimeFrame([], timeFrame))).toMatchObject([
      {
        join: JOIN.AND,
        source: SOURCE.SURVEY_DATA,
        field: SURVEY_FIELD.LAST_ACTION,
        dateFrom: '2026-04-10',
        dateTo: '2026-04-22',
      },
    ])
  })
})

describe('describeTimeFrame', () => {
  beforeAll(() => {
    globalThis.t = (text) => text
  })

  test('shows the bare range, and what it filters on in the tooltip', () => {
    expect(describeTimeFrame(timeFrame)).toEqual({
      label: '10 Apr 2026 – 22 Apr 2026',
      heading: 'Time frame (Date last action)',
      text: '10 Apr 2026 – 22 Apr 2026',
      lines: [],
    })
  })

  test('shows one date for a single day', () => {
    expect(
      describeTimeFrame({ from: '2026-04-10', to: '2026-04-10' }).label
    ).toBe('10 Apr 2026')
  })
})

describe('formatTimeFrame', () => {
  test('writes the dates in the language of the date range picker', () => {
    expect(formatTimeFrame(timeFrame, getDayPickerLocale('de'))).toBe(
      '10 Apr. 2026 – 22 Apr. 2026'
    )
  })
})
