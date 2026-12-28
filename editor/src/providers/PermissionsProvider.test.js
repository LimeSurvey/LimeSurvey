import { act, fireEvent, screen, waitFor } from '@testing-library/react'
import { useNavigate, useParams } from 'react-router-dom'

import 'tests/mocks'
import { renderWithProviders, setAppState } from 'tests/testUtils'
import { STATES } from 'helpers'
import { queryClient } from 'queryClient'
import { useAppState } from 'hooks/useAppState'
import { updateSurveyPermissionsHash } from 'helpers/surveyPermissionsHash'
import surveyData from 'helpers/data/survey-detail.json'

import {
  DemoPermissionsProvider,
  PermissionsProvider,
} from './PermissionsProvider'

const mockGetUserPermissions = jest.fn()

// The results pages: Set to open them instead of the survey editor
let mockPathname = null
jest.mock('react-router-dom', () => {
  const actual = jest.requireActual('react-router-dom')
  return {
    ...actual,
    useLocation: () => {
      const location = actual.useLocation()
      return mockPathname ? { ...location, pathname: mockPathname } : location
    },
  }
})

jest.mock('hooks/useUserService', () => ({
  useUserService: () => ({ getUserPermissions: mockGetUserPermissions }),
}))

const permissionsWithResults = (effective) => ({
  permissions: {
    global: {},
    survey: {},
    effective: { surveyRead: true, ...effective },
  },
})

const permissionsWithArchiveExport = (surveyArchiveExport) => ({
  permissions: {
    global: {},
    survey: {},
    effective: { surveyRead: true, surveyArchiveExport },
  },
})

// Resolves after a moment, like a real request: The app state is only
// initialized once the provider rendered
const respondWith =
  (value, delay = 10) =>
  () =>
    new Promise((resolve) => setTimeout(() => resolve(value), delay))
const failWith = (error) => () =>
  new Promise((resolve, reject) => setTimeout(() => reject(error), 10))

const getEffectivePermissions = () =>
  queryClient.getQueryData(['appState', STATES.USER_PERMISSIONS])?.effective

// Opens another survey, as the survey switcher does
const SwitchSurveyButton = () => {
  const navigate = useNavigate()

  return (
    <button onClick={() => navigate('/survey/999999/structure/')}>
      Switch survey
    </button>
  )
}

const renderProvider = async () => {
  await renderWithProviders(
    <PermissionsProvider>
      <p>Editor content</p>
      <SwitchSurveyButton />
    </PermissionsProvider>
  )
  await screen.findByText('Editor content')
}

describe('PermissionsProvider reload', () => {
  beforeEach(() => {
    mockGetUserPermissions.mockReset()
  })

  test('Should load the permissions again when a reload is requested, keeping the editor shown', async () => {
    mockGetUserPermissions
      .mockImplementationOnce(respondWith(permissionsWithArchiveExport(false)))
      .mockImplementationOnce(respondWith(permissionsWithArchiveExport(true)))
    await renderProvider()

    await setAppState(STATES.PERMISSIONS_RELOAD_REQUEST, 1)

    await waitFor(() =>
      expect(getEffectivePermissions().surveyArchiveExport).toBe(true)
    )
    expect(screen.getByText('Editor content')).toBeInTheDocument()
    expect(screen.queryByText('Checking permissions...')).toBeNull()
  })

  // A change before the first survey check is then noticed by that check
  test('Should compare the survey checks with the fingerprint of the loaded permissions', async () => {
    mockGetUserPermissions.mockImplementationOnce(
      respondWith({
        ...permissionsWithResults({}),
        permissionsHash: 'loaded',
      })
    )
    await renderProvider()
    await waitFor(() => expect(getEffectivePermissions()).toBeTruthy())

    // The first survey check after a change made since the permissions loaded
    expect(
      updateSurveyPermissionsHash(`${surveyData.surveyId}`, 'changed')
    ).toBe(true)
  })

  test('Should keep the loaded permissions when the reload fails', async () => {
    mockGetUserPermissions
      .mockImplementationOnce(respondWith(permissionsWithArchiveExport(false)))
      .mockImplementationOnce(failWith(new Error('Network error')))
    await renderProvider()

    await setAppState(STATES.PERMISSIONS_RELOAD_REQUEST, 2)

    await waitFor(() => expect(mockGetUserPermissions).toHaveBeenCalledTimes(2))
    // Checked once the failure was handled: It answers after a moment
    await act(() =>
      mockGetUserPermissions.mock.results[1].value.catch(() => {})
    )
    expect(screen.getByText('Editor content')).toBeInTheDocument()
    expect(getEffectivePermissions().surveyArchiveExport).toBe(false)
  })

  // The survey check tries again: It found the permissions changed
  test('Should load the permissions again with the next survey check when the reload fails', async () => {
    mockGetUserPermissions
      .mockImplementationOnce(respondWith(permissionsWithArchiveExport(false)))
      .mockImplementationOnce(failWith(new Error('Network error')))
    await renderProvider()
    queryClient.setQueryData([STATES.SURVEY_PERMISSIONS_HASH], {
      596477: 'new',
    })

    await setAppState(STATES.PERMISSIONS_RELOAD_REQUEST, 4)

    await waitFor(() => expect(mockGetUserPermissions).toHaveBeenCalledTimes(2))
    await act(() =>
      mockGetUserPermissions.mock.results[1].value.catch(() => {})
    )
    expect(
      queryClient.getQueryData([STATES.SURVEY_PERMISSIONS_HASH])['596477']
    ).not.toBe('new')
  })

  test('Should not apply a reload of the previous survey after switching surveys', async () => {
    mockGetUserPermissions
      .mockImplementationOnce(respondWith(permissionsWithArchiveExport(false)))
      // The reload of the first survey only answers after the switch
      .mockImplementationOnce(
        respondWith(permissionsWithArchiveExport(true), 100)
      )
      .mockImplementationOnce(respondWith(permissionsWithArchiveExport(false)))
    await renderProvider()

    await setAppState(STATES.PERMISSIONS_RELOAD_REQUEST, 3)
    fireEvent.click(screen.getByText('Switch survey'))
    await screen.findByText('Editor content')
    await act(() => new Promise((resolve) => setTimeout(resolve, 150)))

    expect(mockGetUserPermissions).toHaveBeenCalledTimes(3)
    expect(mockGetUserPermissions.mock.calls[2][0]).toBe('999999')
    expect(getEffectivePermissions().surveyArchiveExport).toBe(false)
  })
})

describe('PermissionsProvider on a survey switch', () => {
  beforeEach(() => {
    mockGetUserPermissions.mockReset()
  })

  // What the editor saw on each render: The survey and its settings permission
  const renders = []
  const RenderProbe = () => {
    const { surveyId } = useParams()
    const [canUpdateSettings] = useAppState(
      STATES.HAS_SURVEY_SETTINGS_UPDATE_PERMISSION
    )
    renders.push({ surveyId, canUpdateSettings })
    return null
  }
  const withSettings = (surveySettingsUpdate) => ({
    permissions: {
      global: {},
      survey: {},
      effective: { surveyRead: true, surveySettingsUpdate },
    },
  })

  test('Should never show a survey with the permissions of the previous one', async () => {
    mockGetUserPermissions
      .mockImplementationOnce(respondWith(withSettings(true)))
      .mockImplementationOnce(respondWith(withSettings(false)))
    await renderWithProviders(
      <PermissionsProvider>
        <p>Editor content</p>
        <RenderProbe />
        <SwitchSurveyButton />
      </PermissionsProvider>
    )
    await screen.findByText('Editor content')
    renders.length = 0

    fireEvent.click(screen.getByText('Switch survey'))
    await waitFor(() => expect(mockGetUserPermissions).toHaveBeenCalledTimes(2))
    await screen.findByText('Editor content')

    const switchedRenders = renders.filter(
      ({ surveyId }) => surveyId === '999999'
    )
    expect(switchedRenders.length).toBeGreaterThan(0)
    switchedRenders.forEach(({ canUpdateSettings }) =>
      expect(canUpdateSettings).toBe(false)
    )
  })

  test('Should not show "no permission" to a read-only user for a moment after the switch', async () => {
    mockGetUserPermissions
      .mockImplementationOnce(respondWith(withSettings(true)))
      .mockImplementationOnce(respondWith(withSettings(false)))
    await renderProvider()
    // Watches every change of the page, as the message may only show briefly
    let sawNoPermission = false
    const observer = new MutationObserver((records) => {
      sawNoPermission ||= records.some((record) =>
        [...record.addedNodes].some((node) =>
          node.textContent?.includes(
            "You don't have permission to access this page."
          )
        )
      )
    })
    observer.observe(document.body, {
      childList: true,
      subtree: true,
      characterData: true,
    })

    fireEvent.click(screen.getByText('Switch survey'))
    await waitFor(() => expect(mockGetUserPermissions).toHaveBeenCalledTimes(2))
    await screen.findByText('Editor content')
    observer.disconnect()

    expect(sawNoPermission).toBe(false)
  })
})

describe('PermissionsProvider after a failed load', () => {
  beforeEach(() => {
    mockGetUserPermissions.mockReset()
  })

  test('Should show the editor again when a later reload succeeds', async () => {
    mockGetUserPermissions
      .mockImplementationOnce(failWith(new Error('Network error')))
      .mockImplementationOnce(respondWith(permissionsWithArchiveExport(true)))
    await renderWithProviders(
      <PermissionsProvider>
        <p>Editor content</p>
      </PermissionsProvider>
    )
    await screen.findByText(
      'Failed to load permissions. Please try again or contact support.'
    )

    await setAppState(STATES.PERMISSIONS_RELOAD_REQUEST, 40)

    expect(await screen.findByText('Editor content')).toBeInTheDocument()
  })
})

describe('DemoPermissionsProvider', () => {
  test('Should give the demo every permission before it renders', async () => {
    let createPermissionOnRender
    const Child = () => {
      createPermissionOnRender = queryClient.getQueryData([
        'appState',
        STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION,
      ])
      return null
    }
    await renderWithProviders(
      <DemoPermissionsProvider>
        <Child />
      </DemoPermissionsProvider>
    )

    expect(createPermissionOnRender).toBe(true)
    expect(
      queryClient.getQueryData([
        'appState',
        STATES.HAS_SURVEY_ACTIVATION_PERMISSION,
      ])
    ).toBe(true)
  })
})

describe('PermissionsProvider reload while the permissions load', () => {
  beforeEach(() => {
    mockGetUserPermissions.mockReset()
  })

  /**
   * Renders the provider, and requests a reload before its own load answered.
   * @param {number} reloadRequest The reload request, new for each test.
   * @returns {Promise<void>} Resolves once both requests answered.
   */
  const renderAndReloadDuringLoad = async (reloadRequest) => {
    await renderWithProviders(
      <PermissionsProvider>
        <p>Editor content</p>
      </PermissionsProvider>
    )
    await setAppState(STATES.PERMISSIONS_RELOAD_REQUEST, reloadRequest)
    await act(() => new Promise((resolve) => setTimeout(resolve, 150)))
  }

  test('Should keep the reloaded permissions when the earlier load answers later', async () => {
    mockGetUserPermissions
      // Loaded before e.g. an access mode switch was saved
      .mockImplementationOnce(
        respondWith(permissionsWithArchiveExport(false), 100)
      )
      .mockImplementationOnce(respondWith(permissionsWithArchiveExport(true)))

    await renderAndReloadDuringLoad(4)

    expect(mockGetUserPermissions).toHaveBeenCalledTimes(2)
    expect(getEffectivePermissions().surveyArchiveExport).toBe(true)
    expect(screen.getByText('Editor content')).toBeInTheDocument()
  })

  test('Should keep the reloaded permissions when the earlier load fails later', async () => {
    mockGetUserPermissions
      .mockImplementationOnce(
        () =>
          new Promise((resolve, reject) =>
            setTimeout(() => reject(new Error('Network error')), 100)
          )
      )
      .mockImplementationOnce(respondWith(permissionsWithArchiveExport(true)))

    await renderAndReloadDuringLoad(5)

    expect(screen.getByText('Editor content')).toBeInTheDocument()
    expect(
      screen.queryByText(
        'Failed to load permissions. Please try again or contact support.'
      )
    ).toBeNull()
  })

  test('Should still apply the earlier load when the reload fails', async () => {
    mockGetUserPermissions
      .mockImplementationOnce(
        respondWith(permissionsWithArchiveExport(false), 100)
      )
      .mockImplementationOnce(failWith(new Error('Network error')))

    await renderAndReloadDuringLoad(6)

    // Not left checking the permissions forever
    expect(screen.getByText('Editor content')).toBeInTheDocument()
    expect(getEffectivePermissions().surveyArchiveExport).toBe(false)
  })
})

describe('PermissionsProvider on the results pages', () => {
  beforeEach(() => {
    mockGetUserPermissions.mockReset()
    mockPathname = '/responses/123/results/responses'
  })

  afterEach(() => {
    mockPathname = null
  })

  test('Should show the results to users who may read the responses', async () => {
    mockGetUserPermissions.mockImplementationOnce(
      respondWith(permissionsWithResults({ responsesList: true }))
    )
    await renderProvider()

    expect(screen.getByText('Editor content')).toBeInTheDocument()
  })

  test('Should show the results to users who may only see the statistics', async () => {
    mockGetUserPermissions.mockImplementationOnce(
      respondWith(
        permissionsWithResults({ responsesRead: true, statisticsRead: true })
      )
    )
    await renderProvider()

    expect(screen.getByText('Editor content')).toBeInTheDocument()
  })

  test('Should not show the results to users who may only change the responses', async () => {
    // Neither the list nor the statistics would load for them
    mockGetUserPermissions.mockImplementationOnce(
      respondWith(
        permissionsWithResults({ responsesRead: true, responsesUpdate: true })
      )
    )
    await renderWithProviders(
      <PermissionsProvider>
        <p>Editor content</p>
      </PermissionsProvider>
    )

    expect(
      await screen.findByText("You don't have permission to access this page.")
    ).toBeInTheDocument()
  })

  test('Should not show the results to users who may only read the survey', async () => {
    mockGetUserPermissions.mockImplementationOnce(
      respondWith(permissionsWithResults({ responsesRead: false }))
    )
    await renderWithProviders(
      <PermissionsProvider>
        <p>Editor content</p>
      </PermissionsProvider>
    )

    expect(
      await screen.findByText("You don't have permission to access this page.")
    ).toBeInTheDocument()
    expect(screen.queryByText('Editor content')).toBeNull()
  })
})

describe('PermissionsProvider permission states', () => {
  beforeEach(() => {
    mockGetUserPermissions.mockReset()
  })

  // Read when e.g. the theme options open, maybe long after the load: Without
  // a component reading them until then, they must not be garbage collected
  test.each([true, false])(
    'Should keep a permission state no component reads yet (granted %s)',
    async (granted) => {
      mockGetUserPermissions.mockImplementation(
        respondWith(permissionsWithResults({ themeOptionsUpdate: granted }))
      )
      await renderProvider()

      const query = queryClient.getQueryCache().find({
        queryKey: ['appState', STATES.HAS_THEME_OPTIONS_UPDATE_PERMISSION],
        exact: true,
      })
      expect(query.state.data).toBe(granted)
      expect(query.gcTime).toBe(Infinity)
    }
  )
})

describe('PermissionsProvider question scripts', () => {
  beforeEach(() => {
    mockGetUserPermissions.mockReset()
  })

  test.each([true, false])(
    'Should tell whether the user may save question scripts (granted %s)',
    async (granted) => {
      mockGetUserPermissions.mockImplementation(
        respondWith(
          permissionsWithResults({
            surveyContentUpdate: true,
            scriptUpdate: granted,
          })
        )
      )
      await renderProvider()

      await waitFor(() =>
        expect(
          queryClient.getQueryData([
            'appState',
            STATES.HAS_SCRIPT_UPDATE_PERMISSION,
          ])
        ).toBe(granted)
      )
    }
  )
})
