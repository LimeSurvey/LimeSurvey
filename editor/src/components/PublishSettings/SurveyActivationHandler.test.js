import React, { createRef } from 'react'
import { act } from '@testing-library/react'

import 'tests/mocks'
import { renderWithProviders, setAppState } from 'tests/testUtils'
import { errorToast, htmlPopup, STATES } from 'helpers'
import { SURVEY_STATUS_SWITCH_TYPES } from 'components/SurveyStatusSwitchPopup/SurveyStatusSwitchConfig'
import surveyData from 'helpers/data/survey-detail.json'
import { queryClient } from 'queryClient'

import SurveyActivationHandler from './SurveyActivationHandler'

// The survey of the route: A test switches to another survey by changing it
let mockRouteSurveyId = null
jest.mock('react-router-dom', () => {
  const actual = jest.requireActual('react-router-dom')
  return {
    ...actual,
    useParams: () => {
      const params = actual.useParams()
      return mockRouteSurveyId
        ? { ...params, surveyId: mockRouteSurveyId }
        : params
    },
  }
})

jest.mock('helpers/Alert', () => ({
  ...jest.requireActual('helpers/Alert'),
  htmlPopup: jest.fn(),
  errorToast: jest.fn(),
}))

const mockLoadSurveyArchives = jest.fn()
jest.mock('hooks/useSurveyArchive', () => ({
  useSurveyArchive: () => ({
    surveyArchives: [],
    hasArchivedParticipants: false,
    fetchSurveyArchives: () => {},
    loadSurveyArchives: (...args) => mockLoadSurveyArchives(...args),
  }),
}))

const mockAddToBuffer = jest.fn()
// Whether the save queue takes a change: All changes unless a test says otherwise
let mockCanAddToBuffer = () => true
jest.mock('hooks/useBuffer', () => ({
  useBuffer: () => ({
    operationsBuffer: { isEmpty: () => true },
    addToBuffer: (...args) => mockAddToBuffer(...args),
    canAddToBuffer: (...args) => mockCanAddToBuffer(...args),
  }),
}))

// The status change finishes when the test says so
const mockSubscriptions = []
jest.mock('hooks/useOperationCallback', () => ({
  useOperationCallback: () => ({
    subscribeToOperationFinish: (subscription) =>
      mockSubscriptions.push(subscription),
    triggerCallbacks: () => {},
  }),
}))

const noArchives = { surveyArchives: [], hasArchivedParticipants: false }
const otherSurveyId = '999999'

/**
 * Renders the handler for an inactive survey the user may activate.
 * @returns {Promise<React.RefObject>} The handler's ref, with togglePublish().
 */
const renderHandler = async () => {
  const ref = createRef()
  await renderWithProviders(
    <SurveyActivationHandler
      ref={ref}
      showOverViewModal={false}
      setShowOverViewModal={() => {}}
    />
  )
  await setAppState(STATES.IS_SURVEY_ACTIVE, false)
  await setAppState(STATES.HAS_SURVEY_ACTIVATION_PERMISSION, true)
  return ref
}

/**
 * Opens another survey: The handler renders again with its id in the route.
 * @returns {Promise<void>} Resolves after the re-render.
 */
const switchToOtherSurvey = async () => {
  mockRouteSurveyId = otherSurveyId
  await setAppState(STATES.NUMBER_OF_QUESTIONS, Math.random())
}

describe('SurveyActivationHandler after a survey switch', () => {
  beforeEach(() => {
    mockRouteSurveyId = null
    mockSubscriptions.length = 0
    mockAddToBuffer.mockClear()
    mockCanAddToBuffer = () => true
    htmlPopup.mockClear()
    errorToast.mockClear()
  })

  test('Should activate the open survey once its archives are loaded', async () => {
    mockLoadSurveyArchives.mockResolvedValue(noArchives)
    const ref = await renderHandler()

    await act(() => ref.current.togglePublish())

    expect(mockAddToBuffer).toHaveBeenCalledTimes(1)
  })

  test('Should not activate a survey that was activated during the archive lookup', async () => {
    let finishLookup
    mockLoadSurveyArchives.mockReturnValue(
      new Promise((resolve) => {
        finishLookup = resolve
      })
    )
    const ref = await renderHandler()

    let toggle
    act(() => {
      toggle = ref.current.togglePublish()
    })
    // An earlier click's activation was saved meanwhile
    await setAppState(STATES.IS_SURVEY_ACTIVE, true)
    await act(async () => {
      finishLookup(noArchives)
      await toggle
    })

    expect(mockAddToBuffer).not.toHaveBeenCalled()
    expect(htmlPopup).not.toHaveBeenCalled()
  })

  test('Should not activate the previous survey when the user switched during the archive lookup', async () => {
    let finishLookup
    mockLoadSurveyArchives.mockReturnValue(
      new Promise((resolve) => {
        finishLookup = resolve
      })
    )
    const ref = await renderHandler()

    let toggle
    act(() => {
      toggle = ref.current.togglePublish()
    })
    await switchToOtherSurvey()
    await act(async () => {
      finishLookup(noArchives)
      await toggle
    })

    expect(mockAddToBuffer).not.toHaveBeenCalled()
    expect(htmlPopup).not.toHaveBeenCalled()
  })

  test('Should not mark the newly opened survey active when the previous one finishes activating', async () => {
    mockLoadSurveyArchives.mockResolvedValue(noArchives)
    const ref = await renderHandler()
    await act(() => ref.current.togglePublish())
    expect(mockSubscriptions).toHaveLength(1)

    await switchToOtherSurvey()
    await act(async () => mockSubscriptions[0].callback({}))

    expect(
      queryClient.getQueryData(['appState', STATES.IS_SURVEY_ACTIVE])
    ).toBe(false)
    expect(queryClient.getQueryData([STATES.SURVEY]).survey.active).toBe(
      surveyData.survey.active
    )
    expect(
      queryClient.getQueryData(['appState', STATES.SURVEY_PUBLISH_RUNNING])
    ).toBe(false)
  })
})

/**
 * Finds the callback of the status choice in the options of the popup.
 * @param {*} node The popup options, or a part of them.
 * @returns {Function|undefined} The callback, called with the chosen switch.
 */
const findOnConfirm = (node) => {
  if (!node || typeof node !== 'object') {
    return undefined
  }
  if (typeof node.props?.onConfirm === 'function') {
    return node.props.onConfirm
  }
  for (const value of Object.values(node.props ?? node)) {
    const found = findOnConfirm(value)
    if (found) {
      return found
    }
  }
  return undefined
}

describe('SurveyActivationHandler with a refused change', () => {
  const archive = { timestamp: 1700000000, types: ['response'] }

  beforeEach(() => {
    mockRouteSurveyId = null
    mockSubscriptions.length = 0
    mockAddToBuffer.mockClear()
    mockCanAddToBuffer = () => true
    htmlPopup.mockClear()
    errorToast.mockClear()
  })

  const getPublishRunning = () =>
    queryClient.getQueryData(['appState', STATES.SURVEY_PUBLISH_RUNNING])

  test('Should not keep the activation running when the activation is refused', async () => {
    mockLoadSurveyArchives.mockResolvedValue(noArchives)
    mockCanAddToBuffer = () => false
    const ref = await renderHandler()

    await act(() => ref.current.togglePublish())

    expect(mockAddToBuffer).not.toHaveBeenCalled()
    expect(mockSubscriptions).toHaveLength(0)
    expect(getPublishRunning()).toBeFalsy()
    expect(errorToast).toHaveBeenCalledTimes(1)
  })

  /**
   * Activates with the choice to keep the archived responses.
   * @returns {Promise<void>} Resolves after the choice.
   */
  const activateKeepingResponses = async () => {
    mockLoadSurveyArchives.mockResolvedValue({
      surveyArchives: [archive],
      hasArchivedParticipants: false,
    })
    const ref = await renderHandler()
    await act(() => ref.current.togglePublish())
    const onConfirm = findOnConfirm(htmlPopup.mock.calls[0][0])
    expect(onConfirm).toBeInstanceOf(Function)
    await act(async () => onConfirm(SURVEY_STATUS_SWITCH_TYPES.KEEP_RESPONSES))
  }

  test('Should not activate when restoring the responses is refused', async () => {
    mockCanAddToBuffer = (operation) => !operation.props.restore

    await activateKeepingResponses()

    expect(mockAddToBuffer).not.toHaveBeenCalled()
    expect(mockSubscriptions).toHaveLength(0)
    expect(getPublishRunning()).toBeFalsy()
  })

  // One change: The server checks the restore before activating, and the
  // overview only opens once both are done
  test('Should activate and restore the chosen archive in one change when allowed', async () => {
    await activateKeepingResponses()

    expect(mockAddToBuffer).toHaveBeenCalledTimes(1)
    expect(mockAddToBuffer.mock.calls[0][0]).toMatchObject({
      entity: 'surveyStatus',
      props: { activate: true, restore: true, timestamp: archive.timestamp },
    })
    expect(mockSubscriptions).toHaveLength(1)
    expect(getPublishRunning()).toBe(true)
  })
})
