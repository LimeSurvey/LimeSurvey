import { queryClient } from 'queryClient'
import { STATES } from 'helpers/constants/constants'

// Stands for a hash whose permissions weren't loaded: Never sent by the server
const OUTDATED_HASH = 'outdated'

/**
 * Keeps the fingerprint of the user's permissions that the survey check sends
 * with every answer, and tells whether it changed since the last check. Kept
 * in memory only: A page load loads the permissions anyway. On a change, the
 * survey's request timestamp is dropped: The whole survey is then loaded
 * until an answer is applied, as one loaded while changes are queued isn't.
 * The question field names are loaded again too, as they depend on them.
 * @param {string|number} surveyId The survey the answer is for.
 * @param {string|undefined} hash The fingerprint of the answer, if any.
 * @returns {boolean} Whether the permissions changed since the last answer.
 */
export const updateSurveyPermissionsHash = (surveyId, hash) => {
  // e.g. an older server without the fingerprint
  if (!hash) {
    return false
  }
  const hashes =
    queryClient.getQueryData([STATES.SURVEY_PERMISSIONS_HASH]) || {}
  const knownHash = hashes[surveyId]
  queryClient.setQueryData([STATES.SURVEY_PERMISSIONS_HASH], {
    ...hashes,
    [surveyId]: hash,
  })

  const isChanged = !!knownHash && knownHash !== hash
  if (isChanged) {
    queryClient.setQueryData(
      [STATES.SURVEY_REQUEST_UTC_TIMESTAMP],
      (timestamps = {}) => {
        const others = { ...timestamps }
        delete others[surveyId]
        return others
      }
    )
    queryClient.invalidateQueries({
      queryKey: [STATES.SURVEY_QUESTIONS_FIELDNAME],
    })
  }
  return isChanged
}

/**
 * Marks the survey's fingerprint as outdated, e.g. when loading the changed
 * permissions failed: The next survey check reports a change again.
 * @param {string|number} surveyId The survey.
 * @returns {void}
 */
export const markSurveyPermissionsHashOutdated = (surveyId) => {
  const hashes =
    queryClient.getQueryData([STATES.SURVEY_PERMISSIONS_HASH]) || {}
  // None yet: The first answer only remembers the hash
  if (!hashes[surveyId]) {
    return
  }
  queryClient.setQueryData([STATES.SURVEY_PERMISSIONS_HASH], {
    ...hashes,
    [surveyId]: OUTDATED_HASH,
  })
}

/**
 * Remembers the fingerprint of the permissions that were loaded for a survey:
 * The survey checks are compared with it, so a change made between loading
 * the permissions and the first survey check is noticed too.
 * @param {string|number} surveyId The survey the permissions are for.
 * @param {string|undefined} hash The fingerprint of the loaded permissions.
 * @returns {void}
 */
export const rememberLoadedPermissionsHash = (surveyId, hash) => {
  // e.g. an older server without the fingerprint
  if (!hash) {
    return
  }
  const hashes =
    queryClient.getQueryData([STATES.SURVEY_PERMISSIONS_HASH]) || {}
  queryClient.setQueryData([STATES.SURVEY_PERMISSIONS_HASH], {
    ...hashes,
    [surveyId]: hash,
  })
}
