import { ACCESS_MODES, STATES } from 'helpers/constants/constants'

import { Entities } from './Entities'
import { Operations } from './Operations'

// Changes of these entities need the permission of their area; all other
// survey entities are survey content (questions, groups, conditions)
const ENTITY_PERMISSION_STATES = {
  [Entities.survey]: STATES.HAS_SURVEY_SETTINGS_UPDATE_PERMISSION,
  [Entities.accessMode]: STATES.HAS_SURVEY_SETTINGS_UPDATE_PERMISSION,
  [Entities.languageSetting]: STATES.HAS_SURVEY_LOCALE_UPDATE_PERMISSION,
  [Entities.themeSettings]: STATES.HAS_THEME_OPTIONS_UPDATE_PERMISSION,
  [Entities.surveyStatus]: STATES.HAS_SURVEY_ACTIVATION_PERMISSION,
  [Entities.importResponses]: STATES.HAS_RESPONSES_CREATE_PERMISSION,
}

/**
 * Returns the app state of the permission a queued change needs, matching the
 * permission the server checks for it.
 * @param {Object} operation The change, with its entity, op and props.
 * @returns {string} The app state key of the needed permission.
 */
export const getOperationPermissionState = (operation) => {
  // Expiring the survey is a survey setting, not an activation
  if (operation.entity === Entities.surveyStatus && operation.props?.expire) {
    return STATES.HAS_SURVEY_SETTINGS_UPDATE_PERMISSION
  }
  if (ENTITY_PERMISSION_STATES[operation.entity]) {
    return ENTITY_PERMISSION_STATES[operation.entity]
  }
  if (operation.op === Operations.delete) {
    return STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION
  }
  // Adding a question or a group needs the create right, as the server checks
  if (
    operation.op === Operations.create &&
    [Entities.question, Entities.questionGroup].includes(operation.entity)
  ) {
    return STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION
  }
  return STATES.HAS_SURVEY_UPDATE_PERMISSION
}

// The survey content right each condition action needs, as the server checks
const CONDITION_ACTION_STATES = {
  renumberScenarios: STATES.HAS_SURVEY_UPDATE_PERMISSION,
  copyConditions: STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION,
  deleteAllConditions: STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION,
  deleteAllConditionsOfSurvey: STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION,
  conditionScript: STATES.HAS_SURVEY_UPDATE_PERMISSION,
  deleteScenario: STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION,
  updateScenario: STATES.HAS_SURVEY_UPDATE_PERMISSION,
  insertCondition: STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION,
  updateCondition: STATES.HAS_SURVEY_UPDATE_PERMISSION,
  deleteCondition: STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION,
}

/**
 * Returns the app states of the survey content rights a condition change
 * needs: One per action of the change, of its scenarios and their conditions.
 * An action without a known right, or a change without any action, needs the
 * update right, so the check never lets it through without a permission.
 * @param {Object} props The condition change's props.
 * @returns {string[]} The app state keys, without duplicates.
 */
const getConditionPermissionStates = (props = {}) => {
  const actions = props.action
    ? [props.action]
    : (props.scenarios ?? []).flatMap((scenario) =>
        scenario.action
          ? [scenario.action]
          : (scenario.conditions ?? []).map((condition) => condition.action)
      )

  if (!actions.length) {
    return [STATES.HAS_SURVEY_UPDATE_PERMISSION]
  }

  return [
    ...new Set(
      actions.map(
        (action) =>
          CONDITION_ACTION_STATES[action] ?? STATES.HAS_SURVEY_UPDATE_PERMISSION
      )
    ),
  ]
}

/**
 * Returns the app states of all permissions a queued change needs, matching
 * the server's checks: Condition changes need the rights of their actions,
 * switching the access mode also creates or deletes the participant table,
 * and restoring the archived responses is part of reactivating the survey,
 * on its own or with the activation. Restoring them also restores an archived participant table, which needs the
 * participant create or the survey settings update permission.
 * @param {Object} operation The change, with its entity, op and props.
 * @param {Object} survey The survey, for its current access mode.
 * @param {Object} [archives] What is known about the survey's archives.
 * @param {boolean} [archives.hasArchivedParticipants] Whether a participant table is archived.
 * @returns {Array<string|string[]>} The needed permissions: Each entry is an
 *   app state key, or a list of keys of which the user needs any one.
 */
export const getOperationPermissionStates = (
  operation,
  survey,
  { hasArchivedParticipants = false } = {}
) => {
  if (operation.entity === Entities.questionCondition) {
    return getConditionPermissionStates(operation.props)
  }
  const states = [getOperationPermissionState(operation)]
  const isImport = operation.entity === Entities.importResponses
  const isActivationRestore =
    operation.entity === Entities.surveyStatus && !!operation.props?.restore
  if (isImport) {
    states.push(STATES.HAS_SURVEY_ACTIVATION_PERMISSION)
  }
  if (isActivationRestore) {
    states.push(STATES.HAS_RESPONSES_CREATE_PERMISSION)
  }
  if ((isImport || isActivationRestore) && hasArchivedParticipants) {
    states.push([
      STATES.HAS_TOKENS_CREATE_PERMISSION,
      STATES.HAS_SURVEY_SETTINGS_UPDATE_PERMISSION,
    ])
  }
  if (operation.entity === Entities.accessMode) {
    const isOpen = survey?.access_mode === ACCESS_MODES.OPEN_TO_ALL
    const willBeOpen = operation.props?.accessMode === ACCESS_MODES.OPEN_TO_ALL
    if (isOpen && !willBeOpen) {
      states.push(STATES.HAS_TOKENS_CREATE_PERMISSION)
    } else if (!isOpen && willBeOpen) {
      states.push(STATES.HAS_TOKENS_DELETE_PERMISSION)
    }
  }
  return states
}
