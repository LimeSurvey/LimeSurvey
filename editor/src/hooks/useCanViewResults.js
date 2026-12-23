import { STATES } from 'helpers'

import { useAppState } from './useAppState'

/**
 * Returns whether the user may open the results pages of the survey: They
 * show the responses list, which needs the response read permission, and the
 * overview and statistics, which need the statistics permission.
 * @returns {boolean} Whether the results pages may be opened.
 */
export const useCanViewResults = () => {
  const [canListResponses] = useAppState(
    STATES.HAS_RESPONSES_LIST_PERMISSION,
    false
  )
  const [canViewStatistics] = useAppState(
    STATES.HAS_STATISTICS_READ_PERMISSION,
    false
  )

  return !!(canListResponses || canViewStatistics)
}
