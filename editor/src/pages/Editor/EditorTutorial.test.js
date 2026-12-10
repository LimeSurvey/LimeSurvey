import { act } from '@testing-library/react'

import 'tests/mocks'
import { renderWithProviders, setAppState } from 'tests/testUtils'
import { STATES } from 'helpers'
import { queryClient } from 'queryClient'

import { EditorTutorial } from './EditorTutorial'

let mockTutorialState = null
jest.mock('components', () => ({
  ...jest.requireActual('components'),
  Tutorial: ({ tutorialState }) => {
    mockTutorialState = tutorialState
    return null
  },
}))
const mockNavigate = jest.fn()
jest.mock('react-router-dom', () => ({
  ...jest.requireActual('react-router-dom'),
  useNavigate: () => mockNavigate,
}))
jest.mock('services', () => ({
  UserSettingsService: jest.fn().mockImplementation(() => ({
    getUserSettingByName: () => new Promise(() => {}),
    setUserSettingByName: jest.fn(),
  })),
}))

const ALL = {
  create: true,
  update: true,
  delete: true,
  activation: true,
  themeOptions: true,
  texts: true,
}

/**
 * Starts the tutorial with the given permissions and returns its step titles.
 * @param {Object} permissions Which of the permissions the user has.
 * @returns {Promise<string[]>} The titles of the steps the tutorial runs.
 */
const startTutorialWith = async (permissions) => {
  const { create, update, activation, themeOptions, texts } = permissions
  await renderWithProviders(<EditorTutorial survey={{}} />)
  await setAppState(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION, create)
  await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, update)
  await setAppState(
    STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION,
    permissions.delete
  )
  await setAppState(STATES.HAS_SURVEY_ACTIVATION_PERMISSION, activation)
  await setAppState(STATES.HAS_SURVEY_LOCALE_UPDATE_PERMISSION, texts)
  if (!themeOptions) {
    // The server lists only the menu entries the user may open
    await act(async () => {
      queryClient.setQueryData([STATES.SURVEY], (loaded) => {
        const surveyMenus = JSON.parse(
          JSON.stringify(loaded.survey.surveyMenus)
        )
        Object.values(surveyMenus).forEach(
          (menu) => delete menu?.entries?.theme_options
        )
        return { ...loaded, survey: { ...loaded.survey, surveyMenus } }
      })
      await new Promise((resolve) => setTimeout(resolve, 0))
    })
  }
  await setAppState(STATES.START_EDITOR_TUTORIAL, true)

  expect(mockTutorialState.run).toBe(true)
  return mockTutorialState.steps.map((step) => step.title)
}

describe('EditorTutorial permissions', () => {
  afterEach(async () => {
    await setAppState(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION, true)
    await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, true)
    await setAppState(STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION, true)
    await setAppState(STATES.HAS_SURVEY_ACTIVATION_PERMISSION, true)
    await setAppState(STATES.HAS_SURVEY_LOCALE_UPDATE_PERMISSION, true)
    queryClient.removeQueries({ queryKey: [STATES.SURVEY] })
  })

  test('Should run every step with all permissions', async () => {
    const titles = await startTutorialWith(ALL)

    expect(titles).toEqual(
      expect.arrayContaining([
        'Survey title',
        'Select a question type',
        'Delete question',
        'Reorder questions',
        'Theme options',
        'Activate survey',
      ])
    )
  })

  // It would stop at a button the user doesn't see
  test('Should skip the steps a read-only user cannot use', async () => {
    const titles = await startTutorialWith({
      create: false,
      update: false,
      delete: false,
      activation: false,
      themeOptions: false,
      texts: false,
    })

    // The preview needs the survey content update permission too
    expect(titles).toEqual([
      'Welcome to LimeSurvey',
      'Canvas',
      'Return to the editor',
      'Auto-save',
    ])
  })

  test('Should skip only deleting without the delete permission', async () => {
    const titles = await startTutorialWith({ ...ALL, delete: false })

    expect(titles).not.toContain('Delete question')
    expect(titles).toContain('Select a question type')
  })

  test('Should skip the theme options without access to them', async () => {
    const titles = await startTutorialWith({ ...ALL, themeOptions: false })

    expect(titles).not.toContain('Theme options')
    expect(titles).toContain('Return to the editor')
  })

  // The tour can start before the permissions are loaded, e.g. on a first visit
  test('Should follow permissions that load after the tutorial started', async () => {
    await renderWithProviders(<EditorTutorial survey={{}} />)
    // Setting undefined is ignored by the query cache: null stands for not loaded
    await setAppState(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION, null)
    await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, null)
    await setAppState(STATES.START_EDITOR_TUTORIAL, true)

    await setAppState(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION, true)
    await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, true)

    expect(mockTutorialState.steps.map((step) => step.title)).toContain(
      'Select a question type'
    )
  })

  // Back from Auto-save led to the theme options, also when they were skipped
  test('Should stay in the editor when going back from Auto-save without the theme options', async () => {
    await startTutorialWith({ ...ALL, themeOptions: false })
    mockNavigate.mockClear()

    mockTutorialState.steps
      .find((step) => step.title === 'Auto-save')
      .onPreviousStep()

    expect(mockNavigate).not.toHaveBeenCalledWith(
      expect.stringContaining('/presentation/')
    )
  })

  // Without adding a question in the tutorial, the survey may have none
  test('Should go back from the theme options to a survey without questions', async () => {
    await startTutorialWith({ ...ALL, create: false })
    // The test wrapper passes the loaded survey
    await act(async () => {
      queryClient.setQueryData([STATES.SURVEY], (loaded) => ({
        ...loaded,
        survey: { ...loaded.survey, questionGroups: [] },
      }))
      await new Promise((resolve) => setTimeout(resolve, 0))
    })
    mockNavigate.mockClear()
    const themeOptionsSteps = mockTutorialState.steps.filter(
      (step) => step.title === 'Theme options'
    )

    act(() => themeOptionsSteps[1].onPreviousStep())

    expect(mockNavigate).toHaveBeenCalledWith(
      expect.stringContaining('/structure')
    )
  })
})
