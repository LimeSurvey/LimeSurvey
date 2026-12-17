import { useMemo } from 'react'

import { STATES, getUserDateFormat, toDateFnsFormat } from 'helpers'
import { DATE_FORMAT } from 'helpers/dateRangeUtils'

import { useAppState } from './useAppState'

// The dayjs format of the user's "Date format" preference, or the fallback while it is unknown
export const useUserDateFormat = (fallback) => {
  const [userDetail] = useAppState(STATES.USER_DETAIL)
  const [siteSettings] = useAppState(STATES.SITE_SETTINGS)

  return useMemo(
    () =>
      getUserDateFormat(userDetail?.dateFormat, siteSettings?.dateFormats) ??
      fallback,
    [userDetail?.dateFormat, siteSettings?.dateFormats, fallback]
  )
}

// The date-fns format of the user's "Date format" preference, or the locale's medium date ("PP") while it is unknown
export const useUserDateFnsFormat = () => {
  const userDateFormat = useUserDateFormat()

  return userDateFormat ? toDateFnsFormat(userDateFormat) : DATE_FORMAT
}
