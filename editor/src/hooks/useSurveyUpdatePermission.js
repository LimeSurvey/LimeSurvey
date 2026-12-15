import { useEffect } from 'react'

import { useAppState } from './index'

/**
 * Returns whether the user may change the survey's content, as the survey
 * details report it.
 *
 * Kept so the cloud editor still builds while it moves to the area permission
 * states: Remove it once the cloud's sharing pages no longer import it. The
 * core editor locks each area by its own permission state (see
 * EFFECTIVE_PERMISSION_STATES).
 * @deprecated Use the permission state of the area that is changed.
 * @param {Object} survey The survey, with its hasSurveyUpdatePermission flag.
 * @returns {boolean} Whether the user may change the survey's content.
 */
export function useSurveyUpdatePermission(survey) {
  const [hasSurveyUpdatePermission, setHasSurveyUpdatePermission] = useAppState(
    'sharing_update_permission',
    survey.hasSurveyUpdatePermission
  )

  useEffect(() => {
    setHasSurveyUpdatePermission(survey.hasSurveyUpdatePermission)
  }, [survey, survey.sid, survey.hasSurveyUpdatePermission])

  return hasSurveyUpdatePermission
}
