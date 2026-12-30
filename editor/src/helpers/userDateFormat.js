// The dayjs format of the user's "Date format" preference (e.g. "DD.MM.YYYY"), undefined while unknown
export const getUserDateFormat = (userDateFormat, dateFormats) =>
  dateFormats?.[userDateFormat]?.jsdate || undefined

// Converts a dayjs date format into a date-fns one, which writes the day and year in lowercase
export const toDateFnsFormat = (format = '') =>
  format.replace(/[DY]/g, (character) => character.toLowerCase())

// The day and month part of a dayjs date format, in its order and with its separator ("DD.MM.YYYY" => "DD.MM")
export const getDayMonthFormat = (format = '') => {
  const separator = format.match(/[^DMY]/)?.[0] ?? '-'

  return (format.match(/D+|M+/g) ?? ['MM', 'DD']).join(separator)
}
