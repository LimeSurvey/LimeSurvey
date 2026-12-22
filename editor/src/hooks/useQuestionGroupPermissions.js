import { STATES } from 'helpers'

import { useAppState } from './useAppState'

/**
 * Returns which question group actions the user's permissions allow, as the
 * server checks them. Whether the survey is active is not part of it.
 * @returns {{mayDuplicate: boolean, mayDelete: boolean}} mayDuplicate: Duplicating
 *   adds a group (content create) and copies its questions and their order
 *   (update). mayDelete: Deleting needs the content delete permission.
 */
export const useQuestionGroupPermissions = () => {
  const [hasUpdatePermission] = useAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION)
  const [hasCreatePermission] = useAppState(
    STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION
  )
  const [hasDeletePermission] = useAppState(
    STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION
  )

  return {
    mayDuplicate: !!(hasCreatePermission && hasUpdatePermission),
    mayDelete: !!hasDeletePermission,
  }
}
