import { format } from 'date-fns'

import { toDate } from '../components/ResponsesStatistics/dateTimeUtils'

// Values of the active filters and the time frame, worded for their chips.

// Day, short month, year, as in the design: "10 Apr 2026".
const DAY_FORMAT = 'd MMM yyyy'

export const isSet = (value) =>
  value !== '' && value !== null && value !== undefined

/**
 * A day as the chips show it, with the month named in the language of the
 * date range picker.
 *
 * @param {string} day YYYY-MM-DD.
 * @param {Object} [locale] A date-fns locale, from getDayPickerLocale.
 * @returns {string} The day as given when it is not a valid date.
 */
export const formatChipDate = (day, locale) => {
  const date = toDate(day)
  return date ? format(date, DAY_FORMAT, locale ? { locale } : undefined) : day
}

/**
 * "10 – 50", "≥ 10" or "≤ 50": whichever bounds are set.
 *
 * @param {*} min
 * @param {*} max
 * @param {Function} [formatValue] Formats each bound.
 * @returns {string} Empty when neither bound is set.
 */
export const formatRange = (min, max, formatValue = String) => {
  if (isSet(min) && isSet(max)) {
    return `${formatValue(min)} – ${formatValue(max)}`
  }
  if (isSet(min)) return `≥ ${formatValue(min)}`
  if (isSet(max)) return `≤ ${formatValue(max)}`
  return ''
}
