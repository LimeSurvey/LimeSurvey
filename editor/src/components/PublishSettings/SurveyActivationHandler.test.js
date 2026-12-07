import React, { createRef } from 'react'
import { act } from '@testing-library/react'

import 'tests/mocks'
import { renderWithProviders, setAppState } from 'tests/testUtils'
import { htmlPopup, STATES } from 'helpers'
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
jest.mock('hooks/useBuffer', () => ({
  useBuffer: () => ({
    operationsBuffer: { isEmpty: () => true },
    addToBuffer: (...args) => mockAddToBuffer(...args),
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
    htmlPopup.mockClear()
  })

  test('Should activate the open survey once its archives are loaded', async () => {
    mockLoadSurveyArchives.mockResolvedValue(noArchives)
    const ref = await renderHandler()

    await act(() => ref.current.togglePublish())

    expect(mockAddToBuffer).toHaveBeenCalledTimes(1)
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
