import { STATES } from 'helpers/constants/constants'

import { Entities } from './Entities'
import {
  getOperationPermissionState,
  getOperationPermissionStates,
} from './getOperationPermissionState'

const op = (entity, type = 'update', props = {}) => ({
  id: 1,
  entity,
  op: type,
  props,
})

describe('getOperationPermissionState', () => {
  test.each([
    [Entities.question, STATES.HAS_SURVEY_UPDATE_PERMISSION],
    [Entities.questionL10n, STATES.HAS_SURVEY_UPDATE_PERMISSION],
    [Entities.questionAttribute, STATES.HAS_SURVEY_UPDATE_PERMISSION],
    [Entities.answer, STATES.HAS_SURVEY_UPDATE_PERMISSION],
    [Entities.subquestion, STATES.HAS_SURVEY_UPDATE_PERMISSION],
    [Entities.questionGroup, STATES.HAS_SURVEY_UPDATE_PERMISSION],
    [Entities.questionGroupL10n, STATES.HAS_SURVEY_UPDATE_PERMISSION],
    [Entities.questionGroupReorder, STATES.HAS_SURVEY_UPDATE_PERMISSION],
    [Entities.questionCondition, STATES.HAS_SURVEY_UPDATE_PERMISSION],
    [Entities.importResponses, STATES.HAS_RESPONSES_CREATE_PERMISSION],
    [Entities.survey, STATES.HAS_SURVEY_SETTINGS_UPDATE_PERMISSION],
    [Entities.accessMode, STATES.HAS_SURVEY_SETTINGS_UPDATE_PERMISSION],
    [Entities.languageSetting, STATES.HAS_SURVEY_LOCALE_UPDATE_PERMISSION],
    [Entities.themeSettings, STATES.HAS_THEME_OPTIONS_UPDATE_PERMISSION],
    [Entities.surveyStatus, STATES.HAS_SURVEY_ACTIVATION_PERMISSION],
  ])('a %s update needs %s', (entity, state) => {
    expect(getOperationPermissionState(op(entity))).toBe(state)
  })

  test('deleting survey content needs the content delete permission', () => {
    expect(getOperationPermissionState(op(Entities.question, 'delete'))).toBe(
      STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION
    )
    expect(getOperationPermissionState(op(Entities.answer, 'delete'))).toBe(
      STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION
    )
  })

  test('adding a question group needs the content create permission', () => {
    expect(
      getOperationPermissionState(op(Entities.questionGroup, 'create'))
    ).toBe(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION)
  })

  test('adding a question needs the content create permission, as the server checks', () => {
    expect(getOperationPermissionState(op(Entities.question, 'create'))).toBe(
      STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION
    )
  })

  test('expiring the survey is a survey setting', () => {
    expect(
      getOperationPermissionState(
        op(Entities.surveyStatus, 'update', { expire: true })
      )
    ).toBe(STATES.HAS_SURVEY_SETTINGS_UPDATE_PERMISSION)
  })
})

describe('getOperationPermissionStates', () => {
  const UPDATE = STATES.HAS_SURVEY_UPDATE_PERMISSION
  const CREATE = STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION
  const DELETE = STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION
  const SETTINGS = STATES.HAS_SURVEY_SETTINGS_UPDATE_PERMISSION

  const condition = (props) => op(Entities.questionCondition, 'update', props)

  test('adding a condition needs the content create permission', () => {
    const states = getOperationPermissionStates(
      condition({
        qid: 1,
        scenarios: [{ scid: 1, conditions: [{ action: 'insertCondition' }] }],
      })
    )

    expect(states).toEqual([CREATE])
  })

  test('changing and deleting conditions needs update and delete', () => {
    const states = getOperationPermissionStates(
      condition({
        qid: 1,
        scenarios: [
          {
            scid: 1,
            conditions: [
              { action: 'updateCondition' },
              { action: 'deleteCondition' },
            ],
          },
          { scid: 2, action: 'deleteScenario' },
        ],
      })
    )

    expect(states.sort()).toEqual([DELETE, UPDATE].sort())
  })

  test('saving a condition expression needs the content update permission', () => {
    expect(
      getOperationPermissionStates(
        condition({ qid: 1, action: 'conditionScript', script: '1' })
      )
    ).toEqual([UPDATE])
  })

  test('closing an open survey also needs the participant create permission', () => {
    expect(
      getOperationPermissionStates(
        op(Entities.accessMode, 'update', { accessMode: 'C' }),
        { access_mode: 'O' }
      )
    ).toEqual([SETTINGS, STATES.HAS_TOKENS_CREATE_PERMISSION])
  })

  test('opening a closed survey also needs the participant delete permission', () => {
    expect(
      getOperationPermissionStates(
        op(Entities.accessMode, 'update', { accessMode: 'O' }),
        { access_mode: 'C' }
      )
    ).toEqual([SETTINGS, STATES.HAS_TOKENS_DELETE_PERMISSION])
  })

  // A restore is part of reactivating the survey, as the server checks
  test('restoring the archived responses also needs the activation permission', () => {
    expect(getOperationPermissionStates(op(Entities.importResponses))).toEqual([
      STATES.HAS_RESPONSES_CREATE_PERMISSION,
      STATES.HAS_SURVEY_ACTIVATION_PERMISSION,
    ])
  })

  test('restoring an archived participant table also needs the participant create or the settings permission', () => {
    expect(
      getOperationPermissionStates(op(Entities.importResponses), undefined, {
        hasArchivedParticipants: true,
      })
    ).toEqual([
      STATES.HAS_RESPONSES_CREATE_PERMISSION,
      STATES.HAS_SURVEY_ACTIVATION_PERMISSION,
      [
        STATES.HAS_TOKENS_CREATE_PERMISSION,
        STATES.HAS_SURVEY_SETTINGS_UPDATE_PERMISSION,
      ],
    ])
  })

  // Activated and restored in one change, checked as the server does
  test('activating with a restore also needs the restore permissions', () => {
    expect(
      getOperationPermissionStates(
        op(Entities.surveyStatus, 'update', { activate: true, restore: true }),
        undefined,
        { hasArchivedParticipants: true }
      )
    ).toEqual([
      STATES.HAS_SURVEY_ACTIVATION_PERMISSION,
      STATES.HAS_RESPONSES_CREATE_PERMISSION,
      [
        STATES.HAS_TOKENS_CREATE_PERMISSION,
        STATES.HAS_SURVEY_SETTINGS_UPDATE_PERMISSION,
      ],
    ])
  })

  test('activating without a restore only needs the activation permission', () => {
    expect(
      getOperationPermissionStates(
        op(Entities.surveyStatus, 'update', { activate: true }),
        undefined,
        { hasArchivedParticipants: true }
      )
    ).toEqual([STATES.HAS_SURVEY_ACTIVATION_PERMISSION])
  })

  // An empty list would count as allowed
  test.each([
    ['an unknown action', { action: 'somethingNew' }],
    ['no action', {}],
    ['an unknown scenario action', { scenarios: [{ action: 'somethingNew' }] }],
  ])('a condition change with %s needs the update permission', (_, props) => {
    expect(
      getOperationPermissionStates(
        op(Entities.questionCondition, 'update', props)
      )
    ).toEqual([STATES.HAS_SURVEY_UPDATE_PERMISSION])
  })

  test('other changes need the permission of their entity', () => {
    expect(getOperationPermissionStates(op(Entities.survey))).toEqual([
      SETTINGS,
    ])
  })
})
