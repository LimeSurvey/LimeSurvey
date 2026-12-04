import {
  JOIN,
  SOURCE,
  SURVEY_FIELD,
  createEmptyFilter,
} from '../ResponsesStatistics/StatisticsFiltersModal/utils'
import { formatChipDate, formatRange } from '../../utils/formatFilterValues'

// Id of the time frame's chip, next to the ids of the filter rows.
export const TIME_FRAME_ID = 'time-frame'

/**
 * The time frame as one more filter row: Date last action within the range,
 * joined with AND after the rows from the Filter modal.
 *
 * @param {Array} filters The rows applied from the Filter modal.
 * @param {{from: string, to: string}|null} timeFrame Days as YYYY-MM-DD.
 * @returns {Array}
 */
export const withTimeFrame = (filters, timeFrame) => {
  if (!timeFrame) {
    return filters
  }

  return [
    ...filters,
    {
      ...createEmptyFilter(),
      id: TIME_FRAME_ID,
      join: JOIN.AND,
      source: SOURCE.SURVEY_DATA,
      surveyField: SURVEY_FIELD.LAST_ACTION,
      dateFrom: timeFrame.from,
      dateTo: timeFrame.to,
    },
  ]
}

/**
 * The range, or one date for a single day, written as the date range picker
 * writes it.
 *
 * @param {{from: string, to: string}} timeFrame Days as YYYY-MM-DD.
 * @param {Object} [locale] A date-fns locale, from getDayPickerLocale.
 * @returns {string}
 */
export const formatTimeFrame = ({ from, to }, locale) => {
  const formatDate = (day) => formatChipDate(day, locale)
  return from === to ? formatDate(from) : formatRange(from, to, formatDate)
}

/**
 * The chip of the time frame: the bare range, as in the design, with what it
 * filters on in the tooltip.
 *
 * @param {{from: string, to: string}} timeFrame Days as YYYY-MM-DD.
 * @param {Object} [locale] A date-fns locale, from getDayPickerLocale.
 * @returns {{label: string, heading: string, text: string, lines: string[]}}
 */
export const describeTimeFrame = (timeFrame, locale) => {
  const range = formatTimeFrame(timeFrame, locale)
  return {
    label: range,
    heading: t('Date range (Date last action)'),
    text: range,
    lines: [],
  }
}
