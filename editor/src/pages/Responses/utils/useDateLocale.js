import { useMemo } from 'react'
import { useTranslation } from 'react-i18next'

import { getDayPickerLocale } from 'helpers/dateRangeUtils'

/**
 * The date-fns locale of the editor language: the one the date range picker
 * writes its dates in.
 *
 * @returns {Object}
 */
export const useDateLocale = () => {
  const { i18n } = useTranslation()
  return useMemo(() => getDayPickerLocale(i18n?.language), [i18n?.language])
}
