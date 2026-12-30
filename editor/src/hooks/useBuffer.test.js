import { renderHook } from '@testing-library/react'
import { QueryClientProvider } from '@tanstack/react-query'

import { queryClient } from 'queryClient'
import { Entities, STATES } from 'helpers'

import { errorToast } from 'helpers/Alert'

import { useBuffer } from './useBuffer'

jest.mock('helpers/Alert', () => ({
  ...jest.requireActual('helpers/Alert'),
  errorToast: jest.fn(),
}))

const wrapper = ({ children }) => (
  <QueryClientProvider client={queryClient}>{children}</QueryClientProvider>
)

describe('useBuffer removeAnswersFromBuffer', () => {
  const answerCreate = { id: 10, entity: Entities.answer, op: 'create' }
  const answerUpdate = { id: 10, entity: Entities.answer, op: 'update' }
  const otherAnswers = { id: 11, entity: Entities.answer, op: 'update' }
  const questionText = { id: 20, entity: Entities.questionL10n, op: 'update' }

  test('removes only the answer operations of the question', () => {
    queryClient.setQueryData(
      [STATES.BUFFER],
      [answerCreate, otherAnswers, answerUpdate, questionText]
    )
    const { result } = renderHook(() => useBuffer(), { wrapper })

    result.current.removeAnswersFromBuffer(10)

    expect(queryClient.getQueryData([STATES.BUFFER])).toEqual([
      otherAnswers,
      questionText,
    ])
  })

  test('clears the answers queued in the create operation of an unsaved question', () => {
    const questionCreate = (qid) => ({
      id: qid,
      entity: Entities.question,
      op: 'create',
      props: {
        question: { qid, type: 'L' },
        answers: [{ tempId: 'temp__456', code: 'A1' }],
      },
    })
    const typeUpdate = {
      id: 'temp__123',
      entity: Entities.question,
      op: 'update',
      props: { type: 'M' },
    }
    queryClient.setQueryData(
      [STATES.BUFFER],
      [questionCreate('temp__123'), questionCreate('temp__789'), typeUpdate]
    )
    const { result } = renderHook(() => useBuffer(), { wrapper })

    result.current.removeAnswersFromBuffer('temp__123')

    const unsavedQuestion = questionCreate('temp__123')
    unsavedQuestion.props.answers = []
    expect(queryClient.getQueryData([STATES.BUFFER])).toEqual([
      unsavedQuestion,
      questionCreate('temp__789'),
      typeUpdate,
    ])
  })

  test('keeps the buffer when nothing matches', () => {
    queryClient.setQueryData([STATES.BUFFER], [questionText])
    const { result } = renderHook(() => useBuffer(), { wrapper })

    result.current.removeAnswersFromBuffer(10)

    expect(queryClient.getQueryData([STATES.BUFFER])).toEqual([questionText])
  })
})

describe('useBuffer addToBuffer', () => {
  const operation = { id: 1, entity: Entities.survey, op: 'update', props: {} }
  // A survey settings change needs the survey settings permission
  const permissionKey = [
    'appState',
    STATES.HAS_SURVEY_SETTINGS_UPDATE_PERMISSION,
  ]

  beforeEach(() => {
    queryClient.setQueryData([STATES.BUFFER], [])
    queryClient.setQueryData([STATES.SURVEY], { survey: { sid: 1 } })
  })

  afterEach(() => {
    queryClient.setQueryData(permissionKey, true)
  })

  test('queues a settings change with the settings permission', () => {
    queryClient.setQueryData(permissionKey, true)
    const { result } = renderHook(() => useBuffer(), { wrapper })

    // Callers only show the change once it is queued
    expect(result.current.addToBuffer(operation)).toBe(true)
    expect(queryClient.getQueryData([STATES.BUFFER])).toHaveLength(1)
  })

  test('tells the user that a change without permission is not saved', () => {
    const originalT = global.t
    // The test setup stubs t() to return nothing: Use the message itself
    global.t = (message) => message
    errorToast.mockClear()
    queryClient.setQueryData(permissionKey, false)
    const { result } = renderHook(() => useBuffer(), { wrapper })

    result.current.addToBuffer(operation)

    expect(errorToast).toHaveBeenCalledWith(
      "Not saved: You don't have permission for this change."
    )
    global.t = originalT
  })

  test('sends no settings change without the settings permission', () => {
    queryClient.setQueryData(permissionKey, false)
    const { result } = renderHook(() => useBuffer(), { wrapper })

    expect(result.current.addToBuffer(operation)).toBe(false)
    expect(queryClient.getQueryData([STATES.BUFFER])).toEqual([])
  })

  test('checks a change without queueing it or telling the user', () => {
    errorToast.mockClear()
    const { result } = renderHook(() => useBuffer(), { wrapper })

    queryClient.setQueryData(permissionKey, true)
    expect(result.current.canAddToBuffer(operation)).toBe(true)
    queryClient.setQueryData(permissionKey, false)
    expect(result.current.canAddToBuffer(operation)).toBe(false)

    expect(queryClient.getQueryData([STATES.BUFFER])).toEqual([])
    expect(errorToast).not.toHaveBeenCalled()
  })
})

describe('useBuffer addToBuffer survey status', () => {
  const statusOperation = {
    id: 1,
    entity: Entities.surveyStatus,
    op: 'update',
    props: { activate: true },
  }
  const updateKey = ['appState', STATES.HAS_SURVEY_UPDATE_PERMISSION]
  const activationKey = ['appState', STATES.HAS_SURVEY_ACTIVATION_PERMISSION]

  beforeEach(() => {
    queryClient.setQueryData([STATES.BUFFER], [])
    queryClient.setQueryData([STATES.SURVEY], { survey: { sid: 1 } })
    queryClient.setQueryData(updateKey, false)
  })

  afterEach(() => {
    queryClient.setQueryData(updateKey, true)
    queryClient.setQueryData(activationKey, true)
  })

  test('queues an activation with the activation permission only', () => {
    queryClient.setQueryData(activationKey, true)
    const { result } = renderHook(() => useBuffer(), { wrapper })

    result.current.addToBuffer(statusOperation)

    expect(queryClient.getQueryData([STATES.BUFFER])).toHaveLength(1)
  })

  test('sends no activation without the activation permission', () => {
    queryClient.setQueryData(activationKey, false)
    queryClient.setQueryData(updateKey, true)
    const { result } = renderHook(() => useBuffer(), { wrapper })

    result.current.addToBuffer(statusOperation)

    expect(queryClient.getQueryData([STATES.BUFFER])).toEqual([])
  })
})

describe('useBuffer removeOperationFromBuffer', () => {
  const statusChange = { id: 1, entity: 'surveyStatus', op: 'update' }
  const questionText = { id: 20, entity: Entities.questionL10n, op: 'update' }

  test('discards the change and gives the queue a new hash', () => {
    queryClient.setQueryData([STATES.BUFFER], [statusChange, questionText])
    queryClient.setQueryData([STATES.BUFFER_HASH], 'before')
    const { result } = renderHook(() => useBuffer(), { wrapper })

    expect(
      result.current.removeOperationFromBuffer(
        statusChange.id,
        statusChange.op,
        statusChange.entity
      )
    ).toBe(true)

    expect(queryClient.getQueryData([STATES.BUFFER])).toEqual([questionText])
    // The save and the components that follow the queue see the removal
    expect(queryClient.getQueryData([STATES.BUFFER_HASH])).not.toBe('before')
  })

  test('keeps the queue and its hash when the change is not queued', () => {
    queryClient.setQueryData([STATES.BUFFER], [questionText])
    queryClient.setQueryData([STATES.BUFFER_HASH], 'before')
    const { result } = renderHook(() => useBuffer(), { wrapper })

    expect(
      result.current.removeOperationFromBuffer(
        statusChange.id,
        statusChange.op,
        statusChange.entity
      )
    ).toBe(false)

    expect(queryClient.getQueryData([STATES.BUFFER])).toEqual([questionText])
    expect(queryClient.getQueryData([STATES.BUFFER_HASH])).toBe('before')
  })
})

describe('useBuffer canAddToBuffer restore', () => {
  const restoreOperation = {
    id: 1,
    entity: Entities.importResponses,
    op: 'update',
    props: { preserveIDs: false, timestamp: 20260201120000 },
  }
  const stateKey = (state) => ['appState', state]
  const archivesKey = [STATES.SURVEY_ARCHIVES, 1]
  const states = [
    STATES.HAS_RESPONSES_CREATE_PERMISSION,
    STATES.HAS_SURVEY_ACTIVATION_PERMISSION,
    STATES.HAS_TOKENS_CREATE_PERMISSION,
    STATES.HAS_SURVEY_SETTINGS_UPDATE_PERMISSION,
  ]

  beforeEach(() => {
    queryClient.setQueryData([STATES.SURVEY], { survey: { sid: 1 } })
    queryClient.setQueryData(
      stateKey(STATES.HAS_RESPONSES_CREATE_PERMISSION),
      true
    )
    queryClient.setQueryData(
      stateKey(STATES.HAS_SURVEY_ACTIVATION_PERMISSION),
      true
    )
    queryClient.setQueryData(
      stateKey(STATES.HAS_TOKENS_CREATE_PERMISSION),
      false
    )
    queryClient.setQueryData(
      stateKey(STATES.HAS_SURVEY_SETTINGS_UPDATE_PERMISSION),
      false
    )
  })

  afterEach(() => {
    queryClient.removeQueries({ queryKey: [STATES.SURVEY_ARCHIVES] })
    states.forEach((state) => queryClient.setQueryData(stateKey(state), true))
  })

  test('allows a restore without an archived participant table', () => {
    queryClient.setQueryData(archivesKey, [{ types: ['survey'] }])
    const { result } = renderHook(() => useBuffer(), { wrapper })

    expect(result.current.canAddToBuffer(restoreOperation)).toBe(true)
  })

  test('refuses restoring an archived participant table without the participant or settings permission', () => {
    queryClient.setQueryData(archivesKey, [{ types: ['tokens'] }])
    const { result } = renderHook(() => useBuffer(), { wrapper })

    expect(result.current.canAddToBuffer(restoreOperation)).toBe(false)
  })

  test.each([
    STATES.HAS_TOKENS_CREATE_PERMISSION,
    STATES.HAS_SURVEY_SETTINGS_UPDATE_PERMISSION,
  ])('allows restoring an archived participant table with %s', (state) => {
    queryClient.setQueryData(archivesKey, [{ types: ['tokens'] }])
    queryClient.setQueryData(stateKey(state), true)
    const { result } = renderHook(() => useBuffer(), { wrapper })

    expect(result.current.canAddToBuffer(restoreOperation)).toBe(true)
  })
})
