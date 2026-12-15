import React from 'react'
import {
  act,
  render,
  screen,
  fireEvent,
  waitFor,
  within,
} from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'

import { queryClient } from 'queryClient'
import { PublicSurveyAlias } from '../PublicSurveyAlias'
import surveyData from 'helpers/data/survey-detail.json'
import { ACCESS_MODES, ARCHIVE_BASE_TABLE_TOKENS, STATES, Toast } from 'helpers'

import {
  getSurveyAccessModeOptions,
  SURVEY_ARCHIVED_TOKENS_QUERY_KEY,
} from './surveyAccessModeHandler'

global.t = (key) => key

// The component's subscriptions live in the app's query client, not in this
// test's client: Collect them here instead
const mockSubscribeToOperationFinish = jest.fn()
jest.mock('hooks/useOperationCallback', () => ({
  useOperationCallback: () => ({
    subscribeToOperationFinish: mockSubscribeToOperationFinish,
    triggerCallbacks: jest.fn(),
  }),
}))
jest.mock('helpers', () => {
  const original = jest.requireActual('helpers')
  return {
    ...original,
    Toast: jest.fn(),
  }
})

describe('PublicSurveyAlias - Access Mode Change', () => {
  const mockSurvey = surveyData.survey
  const mockUpdate = jest.fn()
  const mockOnSurveyAccessModeChange = jest.fn()
  const mockSetLink = jest.fn()
  const mockCreateBufferOperation = jest.fn(() => ({
    accessMode: jest.fn(() => ({
      update: jest.fn(),
    })),
  }))
  const mockAddToBuffer = jest.fn()

  beforeEach(() => {
    jest.clearAllMocks()
    queryClient.setQueryData([SURVEY_ARCHIVED_TOKENS_QUERY_KEY], {})
  })

  const testQueryClient = new QueryClient()
  // The access mode is a survey setting, and switching it creates or deletes
  // the participant table: The user has all these permissions
  const grantAll = () =>
    [
      'has_survey_settings_update_permission',
      'has_tokens_create_permission',
      'has_tokens_delete_permission',
    ].forEach((state) =>
      testQueryClient.setQueryData(['appState', state], true)
    )
  grantAll()
  const renderComponent = (props = {}) => {
    return render(
      <QueryClientProvider client={testQueryClient}>
        <PublicSurveyAlias
          survey={mockSurvey}
          update={mockUpdate}
          language={'en'}
          setLink={mockSetLink}
          currentSurveyAccessMode={mockSurvey.access_mode}
          onSurveyAccessModeChange={mockOnSurveyAccessModeChange}
          createBufferOperation={mockCreateBufferOperation}
          addToBuffer={mockAddToBuffer}
          {...props}
        />
      </QueryClientProvider>
    )
  }

  describe('Initial Rendering', () => {
    describe('Open Access Mode', () => {
      beforeEach(() => {
        renderComponent()
      })

      it('should render the dropdown with correct initial selection', () => {
        expect(
          screen.getByRole('button', {
            name: new RegExp(t('Anyone with link'), 'i'),
          })
        ).toBeInTheDocument()
      })

      it('should show the correct description text', () => {
        expect(
          screen.getByText(t('Anyone with the link to this survey can access.'))
        ).toBeInTheDocument()
      })
    })

    describe('Closed Access Mode', () => {
      beforeEach(() => {
        renderComponent({
          survey: {
            ...mockSurvey,
            access_mode: ACCESS_MODES.CLOSED,
          },
          currentSurveyAccessMode: ACCESS_MODES.CLOSED,
        })
      })

      it('should show closed access mode in dropdown', () => {
        expect(screen.getByText(t('Link with access code'))).toBeInTheDocument()
      })

      it('should show the correct description text', () => {
        expect(
          screen.getByText(
            t(
              'Only participants with a personalized link or a general link with access code can access.'
            )
          )
        ).toBeInTheDocument()
      })
    })
  })

  describe('Access Mode Change', () => {
    it('should show dropdown options when clicked', async () => {
      renderComponent()

      const dropdownToggle = screen.getByText(t('Anyone with link'))
      fireEvent.click(dropdownToggle)

      await waitFor(() => {
        expect(screen.getByText(t('Link with access code'))).toBeInTheDocument()
      })
    })

    it('should change to closed access mode when selected', async () => {
      renderComponent()

      // Open dropdown
      const dropdownToggle = screen.getByText(t('Anyone with link'))
      fireEvent.click(dropdownToggle)

      // Select closed mode
      const closedOption = await screen.findByText(t('Link with access code'))
      fireEvent.click(closedOption)

      await waitFor(() => {
        expect(mockOnSurveyAccessModeChange).toHaveBeenCalledWith(
          ACCESS_MODES.CLOSED
        )
        expect(mockUpdate).toHaveBeenCalled()
        expect(mockAddToBuffer).toHaveBeenCalled()
      })
    })

    it('should load the permissions again once the new access mode is saved', async () => {
      // Its own copy: Switching changes the access mode of the given survey
      renderComponent({
        survey: { ...mockSurvey, access_mode: ACCESS_MODES.OPEN_TO_ALL },
        currentSurveyAccessMode: ACCESS_MODES.OPEN_TO_ALL,
      })

      fireEvent.click(screen.getByText(t('Anyone with link')))
      fireEvent.click(await screen.findByText(t('Link with access code')))

      // App state setters write to the app's query client
      await waitFor(() =>
        expect(mockSubscribeToOperationFinish).toHaveBeenCalledWith(
          expect.objectContaining({ entity: 'accessMode', operation: 'update' })
        )
      )
      expect(
        queryClient.getQueryData(['appState', 'permissions_reload_request'])
      ).toBeFalsy()

      // Only for this switch, not e.g. for a switch back sent before it
      const { id, match } = mockSubscribeToOperationFinish.mock.calls[0][0]
      expect(id).toBe(mockSurvey.sid)
      expect(match({ props: { accessMode: ACCESS_MODES.CLOSED } })).toBe(true)
      expect(match({ props: { accessMode: ACCESS_MODES.OPEN_TO_ALL } })).toBe(
        false
      )

      // The save succeeded
      act(() => mockSubscribeToOperationFinish.mock.calls[0][0].callback())

      expect(
        queryClient.getQueryData(['appState', 'permissions_reload_request'])
      ).toBeTruthy()
    })

    it('should load the permissions again when a failed switch is saved later', async () => {
      const mockUnsubscribe = jest.fn()
      mockSubscribeToOperationFinish.mockReturnValue(mockUnsubscribe)
      queryClient.setQueryData(['appState', 'permissions_reload_request'], null)
      renderComponent({
        survey: { ...mockSurvey, access_mode: ACCESS_MODES.OPEN_TO_ALL },
        currentSurveyAccessMode: ACCESS_MODES.OPEN_TO_ALL,
      })

      fireEvent.click(screen.getByText(t('Anyone with link')))
      fireEvent.click(await screen.findByText(t('Link with access code')))
      await waitFor(() =>
        expect(mockSubscribeToOperationFinish).toHaveBeenCalled()
      )
      const subscription = mockSubscribeToOperationFinish.mock.calls[0][0]
      // Kept after a failed save: The switch is sent again
      expect(subscription.once).toBe(false)

      // The save failed, and the switch stays queued, marked as an error
      queryClient.setQueryData(
        [STATES.BUFFER],
        [
          {
            id: mockSurvey.sid,
            op: 'update',
            entity: 'accessMode',
            props: { accessMode: ACCESS_MODES.CLOSED },
            error: true,
          },
        ]
      )
      act(() => subscription.onError({}))
      expect(mockUnsubscribe).not.toHaveBeenCalled()
      expect(
        queryClient.getQueryData(['appState', 'permissions_reload_request'])
      ).toBeFalsy()

      // Sent again and saved
      queryClient.setQueryData([STATES.BUFFER], [])
      act(() => subscription.callback())
      expect(mockUnsubscribe).toHaveBeenCalledTimes(1)
      expect(
        queryClient.getQueryData(['appState', 'permissions_reload_request'])
      ).toBeTruthy()
    })

    it('should keep the subscription of a later switch when an earlier one is saved', async () => {
      const unsubscribeFirst = jest.fn()
      const unsubscribeSecond = jest.fn()
      mockSubscribeToOperationFinish
        .mockReturnValueOnce(unsubscribeFirst)
        .mockReturnValueOnce(unsubscribeSecond)
      queryClient.setQueryData(['appState', 'permissions_reload_request'], null)
      const survey = { ...mockSurvey, access_mode: ACCESS_MODES.OPEN_TO_ALL }
      const { rerender } = renderComponent({
        survey,
        currentSurveyAccessMode: ACCESS_MODES.OPEN_TO_ALL,
      })

      // A switch, and a switch back while the first one is being saved
      fireEvent.click(screen.getByText(t('Anyone with link')))
      fireEvent.click(await screen.findByText(t('Link with access code')))
      await waitFor(() =>
        expect(mockSubscribeToOperationFinish).toHaveBeenCalledTimes(1)
      )
      // As the sharing page passes the switched mode on
      rerender(
        <QueryClientProvider client={testQueryClient}>
          <PublicSurveyAlias
            survey={survey}
            update={mockUpdate}
            language={'en'}
            setLink={mockSetLink}
            currentSurveyAccessMode={ACCESS_MODES.CLOSED}
            onSurveyAccessModeChange={mockOnSurveyAccessModeChange}
            createBufferOperation={mockCreateBufferOperation}
            addToBuffer={mockAddToBuffer}
          />
        </QueryClientProvider>
      )
      fireEvent.click(screen.getAllByText(t('Link with access code'))[0])
      fireEvent.click(await screen.findByText(t('Anyone with link')))
      await waitFor(() =>
        expect(mockSubscribeToOperationFinish).toHaveBeenCalledTimes(2)
      )
      const [first, second] = mockSubscribeToOperationFinish.mock.calls.map(
        ([subscription]) => subscription
      )
      const hasTokensKey = ['accessModeQueuedSwitchHasTokens', mockSurvey.sid]

      // The first switch is saved: Only its own subscription ends
      act(() => first.callback())
      expect(unsubscribeFirst).toHaveBeenCalledTimes(1)
      expect(unsubscribeSecond).not.toHaveBeenCalled()
      expect(queryClient.getQueryData(hasTokensKey)).not.toBeUndefined()

      // The second one is saved later, and ends its own
      act(() => second.callback())
      expect(unsubscribeSecond).toHaveBeenCalledTimes(1)
      expect(queryClient.getQueryData(hasTokensKey)).toBeUndefined()
    })

    // A language change renders the sharing overview again
    it('should end a switch saved after the selector was rendered again', async () => {
      const mockUnsubscribe = jest.fn()
      mockSubscribeToOperationFinish.mockReturnValue(mockUnsubscribe)
      const props = {
        survey: { ...mockSurvey, access_mode: ACCESS_MODES.OPEN_TO_ALL },
        currentSurveyAccessMode: ACCESS_MODES.OPEN_TO_ALL,
      }
      const { unmount } = renderComponent(props)

      fireEvent.click(screen.getByText(t('Anyone with link')))
      fireEvent.click(await screen.findByText(t('Link with access code')))
      await waitFor(() =>
        expect(mockSubscribeToOperationFinish).toHaveBeenCalled()
      )
      unmount()
      renderComponent(props)

      act(() => mockSubscribeToOperationFinish.mock.calls[0][0].callback())

      expect(mockUnsubscribe).toHaveBeenCalledTimes(1)
      expect(
        queryClient.getQueryData([
          'accessModeQueuedSwitchHasTokens',
          mockSurvey.sid,
        ])
      ).toBeUndefined()
    })

    // E.g. the permission was taken away meanwhile: Sending it again can't help
    it('should take back a switch the server refused without the permission', async () => {
      const mockUnsubscribe = jest.fn()
      mockSubscribeToOperationFinish.mockReturnValue(mockUnsubscribe)
      queryClient.setQueryData(['appState', 'permissions_reload_request'], null)
      const survey = {
        ...mockSurvey,
        access_mode: ACCESS_MODES.OPEN_TO_ALL,
        hasTokens: false,
      }
      renderComponent({
        survey,
        currentSurveyAccessMode: ACCESS_MODES.OPEN_TO_ALL,
      })

      fireEvent.click(screen.getByText(t('Anyone with link')))
      fireEvent.click(await screen.findByText(t('Link with access code')))
      await waitFor(() =>
        expect(mockSubscribeToOperationFinish).toHaveBeenCalled()
      )
      mockUpdate.mockClear()

      // Kept in the queue, marked as an error, as every failed change
      const refused = {
        id: mockSurvey.sid,
        op: 'update',
        entity: 'accessMode',
        props: { accessMode: ACCESS_MODES.CLOSED },
        error: true,
      }
      queryClient.setQueryData([STATES.BUFFER], [refused])
      act(() =>
        mockSubscribeToOperationFinish.mock.calls[0][0].onError({
          ...refused,
          code: 403,
        })
      )

      expect(queryClient.getQueryData([STATES.BUFFER])).toEqual([])
      // Only what the switch changed: The survey captured with the switch
      // would write older values over changes made since
      expect(mockUpdate).toHaveBeenLastCalledWith({
        access_mode: ACCESS_MODES.OPEN_TO_ALL,
        hasTokens: false,
      })
      expect(mockUnsubscribe).toHaveBeenCalledTimes(1)
      expect(
        queryClient.getQueryData(['appState', 'permissions_reload_request'])
      ).toBeTruthy()
      await waitFor(() =>
        expect(screen.getByTestId('access-mode-toggle')).toHaveTextContent(
          t('Anyone with link')
        )
      )
    })

    it('should stop waiting for a switch the server refused', async () => {
      const mockUnsubscribe = jest.fn()
      mockSubscribeToOperationFinish.mockReturnValue(mockUnsubscribe)
      renderComponent({
        survey: { ...mockSurvey, access_mode: ACCESS_MODES.OPEN_TO_ALL },
        currentSurveyAccessMode: ACCESS_MODES.OPEN_TO_ALL,
      })

      fireEvent.click(screen.getByText(t('Anyone with link')))
      fireEvent.click(await screen.findByText(t('Link with access code')))
      await waitFor(() =>
        expect(mockSubscribeToOperationFinish).toHaveBeenCalled()
      )

      // Refused: Dropped from the queue, so it won't be sent again
      queryClient.setQueryData([STATES.BUFFER], [])
      act(() => mockSubscribeToOperationFinish.mock.calls[0][0].onError({}))

      expect(mockUnsubscribe).toHaveBeenCalledTimes(1)
      expect(
        queryClient.getQueryData([
          'accessModeQueuedSwitchHasTokens',
          mockSurvey.sid,
        ])
      ).toBeUndefined()
    })

    it('should change to open access mode when selected', async () => {
      renderComponent({
        survey: {
          ...mockSurvey,
          access_mode: ACCESS_MODES.CLOSED,
        },
        currentSurveyAccessMode: ACCESS_MODES.CLOSED,
      })

      // Open dropdown
      const dropdownToggle = screen.getByText(t('Link with access code'))
      fireEvent.click(dropdownToggle)

      // Select open mode
      const openOption = await screen.findByText(t('Anyone with link'))
      fireEvent.click(openOption)

      await waitFor(() => {
        expect(mockOnSurveyAccessModeChange).toHaveBeenCalledWith(
          ACCESS_MODES.OPEN_TO_ALL
        )
        expect(mockUpdate).toHaveBeenCalled()
        expect(mockAddToBuffer).toHaveBeenCalled()
      })
    })
  })

  describe('Access Mode Options', () => {
    it('should display all access mode options in dropdown', async () => {
      renderComponent()

      // 1. Find the dropdown toggle button
      const dropdownToggle = screen.getByRole('button', {
        name: new RegExp(
          `${t('Anyone with link')}|${t('Link with access code')}`,
          'i'
        ),
      })

      // 2. Click to open the dropdown
      await userEvent.click(dropdownToggle)

      // 3. Verify dropdown options appear using the actual DOM structure
      await waitFor(() => {
        // Get the dropdown menu div (adjust selector based on your actual rendered HTML)
        const dropdownMenu = document.querySelector('.dropdown-menu.show')
        expect(dropdownMenu).toBeInTheDocument()

        // Get all dropdown items
        const dropdownItems = dropdownMenu.querySelectorAll(
          '.survey-access-mode-dropdown-item'
        )
        expect(dropdownItems.length).toBe(2) // Should have 2 options

        // Verify each option exists
        const options = getSurveyAccessModeOptions()
        Object.values(options).forEach((option, index) => {
          const item = dropdownItems[index]
          expect(item).toHaveTextContent(option.label)
          expect(item).toHaveTextContent(option.description)
        })
      })
    })

    it('should show checkmark next to currently selected option', async () => {
      renderComponent()

      // Open dropdown
      const dropdownToggle = screen.getByRole('button', {
        name: new RegExp(
          `${t('Anyone with link')}|${t('Link with access code')}`,
          'i'
        ),
      })
      await userEvent.click(dropdownToggle)

      // Verify checkmark appears only for selected option
      const options = getSurveyAccessModeOptions()
      const selectedKey =
        mockSurvey.access_mode === ACCESS_MODES.CLOSED
          ? options.closed.key
          : options.open.key

      await waitFor(() => {
        // Get all dropdown menu items
        const menuItems = screen.getAllByRole('menuitem')

        Object.entries(options).forEach(([key, option], index) => {
          const optionElement = menuItems[index]

          // Verify the option contains both label and description
          expect(
            within(optionElement).getByText(option.label)
          ).toBeInTheDocument()
          expect(
            within(optionElement).getByText(option.description)
          ).toBeInTheDocument()

          // Check for checkmark
          const checkmark = within(optionElement).queryByTestId('check-icon')
          if (key === selectedKey) {
            expect(checkmark).toBeInTheDocument()
          } else {
            expect(checkmark).toBeNull()
          }
        })
      })
    })
  })

  describe('Toast Messages on Access Mode Change', () => {
    const clickToChangeAccessMode = async (getByTestId, optionText) => {
      fireEvent.click(getByTestId('access-mode-toggle'))

      const openOption = await screen.findByRole('menuitem', {
        name: new RegExp(optionText, 'i'),
      })
      fireEvent.click(openOption)
    }

    const assertToastCalledWithTestId = (testId) => {
      const toastCall = Toast.mock.calls[0][0]
      expect(toastCall.message.props['data-testid']).toBe(testId)
    }

    describe('(open => closed)', () => {
      it('should not show toast if there is an active table', async () => {
        const { getByTestId } = renderComponent({
          survey: {
            ...mockSurvey,
            access_mode: ACCESS_MODES.CLOSED,
            hasTokens: true,
          },
          currentSurveyAccessMode: ACCESS_MODES.OPEN_TO_ALL,
        })

        await clickToChangeAccessMode(getByTestId, t('Link with access code'))

        await waitFor(() => {
          expect(Toast).not.toHaveBeenCalled()
        })
      })

      it('should not show toast if no active or archived table', async () => {
        queryClient.setQueryData([SURVEY_ARCHIVED_TOKENS_QUERY_KEY], {})

        const { getByTestId } = renderComponent({
          survey: {
            ...mockSurvey,
            access_mode: ACCESS_MODES.CLOSED,
            hasTokens: false,
          },
          currentSurveyAccessMode: ACCESS_MODES.OPEN_TO_ALL,
        })

        await clickToChangeAccessMode(getByTestId, t('Link with access code'))

        await waitFor(() => {
          expect(Toast).not.toHaveBeenCalled()
        })
      })

      it('should show toast if no active table but there are archived tables', async () => {
        queryClient.setQueryData([SURVEY_ARCHIVED_TOKENS_QUERY_KEY], {
          0: {
            types: [ARCHIVE_BASE_TABLE_TOKENS],
            count: 5,
            timestamp: Date.now(),
            hastokens: false,
          },
        })

        const { getByTestId } = renderComponent({
          survey: {
            ...mockSurvey,
            access_mode: ACCESS_MODES.CLOSED,
            hasTokens: false,
          },
          currentSurveyAccessMode: ACCESS_MODES.OPEN_TO_ALL,
        })

        await clickToChangeAccessMode(getByTestId, t('Link with access code'))

        await waitFor(() => {
          expect(Toast).toHaveBeenCalledWith(
            expect.objectContaining({
              'message': expect.anything(),
              'data-testid': 'toast-access-mode-changed',
            })
          )
        })

        assertToastCalledWithTestId('toast-no-participants-closed-mode')
      })
    })

    describe('(closed => open)', () => {
      it('should not show toast if participant table is empty', async () => {
        queryClient.setQueryData([SURVEY_ARCHIVED_TOKENS_QUERY_KEY], {
          0: {
            types: [],
            count: 0,
            timestamp: 0,
            hastokens: false,
          },
        })

        const { getByTestId } = renderComponent({
          survey: {
            ...mockSurvey,
            access_mode: ACCESS_MODES.OPEN_TO_ALL,
            hasTokens: true,
          },
          currentSurveyAccessMode: ACCESS_MODES.CLOSED,
        })

        fireEvent.click(getByTestId('access-mode-toggle'))
        await clickToChangeAccessMode(getByTestId, t('Anyone with link'))

        await waitFor(() => {
          expect(Toast).not.toHaveBeenCalled()
        })
      })

      it('should show toast if participant table is not empty', async () => {
        queryClient.setQueryData([SURVEY_ARCHIVED_TOKENS_QUERY_KEY], {
          0: {
            types: [],
            count: 0,
            timestamp: 0,
            hastokens: true,
          },
        })

        const { getByTestId } = renderComponent({
          survey: {
            ...mockSurvey,
            access_mode: ACCESS_MODES.OPEN_TO_ALL,
            hasTokens: true,
          },
          currentSurveyAccessMode: ACCESS_MODES.CLOSED,
        })

        fireEvent.click(getByTestId('access-mode-toggle'))
        await clickToChangeAccessMode(getByTestId, t('Anyone with link'))

        await waitFor(() => {
          expect(Toast).toHaveBeenCalledWith(
            expect.objectContaining({
              'message': expect.anything(),
              'data-testid': 'toast-access-mode-changed',
            })
          )
        })

        assertToastCalledWithTestId('toast-open-mode-with-participants')
      })
    })
  })

  describe('Participant permissions', () => {
    afterEach(() => grantAll())

    it('should not offer closing an open survey without the participant create permission', async () => {
      testQueryClient.setQueryData(
        ['appState', 'has_tokens_create_permission'],
        false
      )
      // Earlier tests change the shared survey: Start from an open survey
      renderComponent({
        survey: { ...mockSurvey, access_mode: ACCESS_MODES.OPEN_TO_ALL },
        currentSurveyAccessMode: ACCESS_MODES.OPEN_TO_ALL,
      })

      fireEvent.click(screen.getByText(t('Anyone with link')))

      await waitFor(() =>
        expect(
          screen.getAllByText(t('Anyone with link')).length
        ).toBeGreaterThan(0)
      )
      expect(screen.queryByText(t('Link with access code'))).toBeNull()
    })

    it('should tell a user without the settings permission why the access mode is locked', async () => {
      testQueryClient.setQueryData(
        ['appState', 'has_survey_settings_update_permission'],
        false
      )
      renderComponent({
        survey: { ...mockSurvey, access_mode: ACCESS_MODES.OPEN_TO_ALL },
        currentSurveyAccessMode: ACCESS_MODES.OPEN_TO_ALL,
      })

      // Announced as unavailable
      expect(screen.getByTestId('access-mode-toggle')).toHaveAttribute(
        'aria-disabled',
        'true'
      )
      await userEvent.hover(screen.getByTestId('access-mode-toggle'))

      expect(await screen.findByText('No permission.')).toBeInTheDocument()
      // A block around the row: The row takes no mouse events, so the
      // wrapper must cover all of it to get the hover
      expect(
        screen.getByTestId('access-mode-heading').children[1].tagName
      ).toBe('DIV')
    })

    describe('without the participant delete permission', () => {
      const queuedClose = {
        id: mockSurvey.sid,
        op: 'update',
        entity: 'accessMode',
        props: { accessMode: ACCESS_MODES.CLOSED },
      }
      // The save queue is read from this test's client, and changed in the app's
      const setQueue = (operations) =>
        [testQueryClient, queryClient].forEach((client) =>
          client.setQueryData([STATES.BUFFER], operations)
        )
      // React Query tells the components on the next tick
      const waitForQueueUpdate = () =>
        act(() => new Promise((resolve) => setTimeout(resolve, 0)))
      const openMenu = (label) =>
        fireEvent.click(screen.getByRole('button', { name: new RegExp(label) }))
      const getOpenOption = () =>
        screen.queryByRole('menuitem', { name: /Anyone with link/ })

      const mockUnsubscribe = jest.fn()
      // The selector as the pages render it, and its rendering
      let selector
      let view

      beforeEach(async () => {
        mockSubscribeToOperationFinish.mockReturnValue(mockUnsubscribe)
        testQueryClient.setQueryData(
          ['appState', 'has_tokens_delete_permission'],
          false
        )
        mockAddToBuffer.mockImplementation(() => setQueue([queuedClose]))
        // The pages pass the access mode of the survey, which a switch changes.
        // Without a participant table: Earlier tests change the shared survey
        const survey = {
          ...mockSurvey,
          access_mode: ACCESS_MODES.OPEN_TO_ALL,
          hasTokens: false,
        }
        selector = () => (
          <QueryClientProvider client={testQueryClient}>
            <PublicSurveyAlias
              survey={survey}
              update={mockUpdate}
              language={'en'}
              setLink={mockSetLink}
              currentSurveyAccessMode={survey.access_mode}
              onSurveyAccessModeChange={() => {}}
              createBufferOperation={mockCreateBufferOperation}
              addToBuffer={mockAddToBuffer}
            />
          </QueryClientProvider>
        )
        view = render(selector())
        openMenu(t('Anyone with link'))
        fireEvent.click(
          screen.getByRole('menuitem', { name: /Link with access code/ })
        )
        view.rerender(selector())
        await waitForQueueUpdate()
      })

      afterEach(() => {
        mockAddToBuffer.mockReset()
        setQueue([])
      })

      it('should let the user go back to open while closing is not sent yet', async () => {
        // The survey still has its participant table: Going back changes
        // nothing, so there is no hint to remove it
        queryClient.setQueryData([SURVEY_ARCHIVED_TOKENS_QUERY_KEY], {
          tokens: { types: [], timestamp: 0, hastokens: true },
        })
        Toast.mockClear()
        mockUpdate.mockClear()
        openMenu(t('Link with access code'))
        fireEvent.click(getOpenOption())

        // The survey had no participant table before the switch, whatever
        // the participant lookup says now
        expect(mockUpdate).toHaveBeenLastCalledWith(
          expect.objectContaining({
            access_mode: ACCESS_MODES.OPEN_TO_ALL,
            hasTokens: false,
          })
        )
        // The queued switch is discarded, and no switch back is queued
        expect(queryClient.getQueryData([STATES.BUFFER])).toEqual([])
        expect(mockAddToBuffer).toHaveBeenCalledTimes(1)
        expect(mockSubscribeToOperationFinish).toHaveBeenCalledTimes(1)
        // The discarded switch won't be saved: Its permission reload goes too
        expect(mockUnsubscribe).toHaveBeenCalledTimes(1)
        expect(Toast).not.toHaveBeenCalled()
        await waitFor(() =>
          expect(
            screen.getByRole('button', { name: /Anyone with link/ })
          ).toBeInTheDocument()
        )
      })

      // E.g. after a language change, which renders the sharing overview again
      it('should restore the participant table state after the selector is shown again', async () => {
        queryClient.setQueryData([SURVEY_ARCHIVED_TOKENS_QUERY_KEY], {
          tokens: { types: [], timestamp: 0, hastokens: true },
        })
        view.unmount()
        render(selector())
        await waitForQueueUpdate()
        mockUpdate.mockClear()
        openMenu(t('Link with access code'))
        fireEvent.click(getOpenOption())

        expect(mockUpdate).toHaveBeenLastCalledWith(
          expect.objectContaining({
            access_mode: ACCESS_MODES.OPEN_TO_ALL,
            hasTokens: false,
          })
        )
        // The discarded switch won't be saved: Its permission reload goes
        // too, although another selector queued it
        expect(mockUnsubscribe).toHaveBeenCalledTimes(1)
      })

      // Taken back maybe long after queuing: Nothing reads it until then
      it('should keep the participant table state until the switch is taken back', () => {
        const snapshot = queryClient.getQueryCache().find({
          queryKey: ['accessModeQueuedSwitchHasTokens', mockSurvey.sid],
          exact: true,
        })

        expect(snapshot.state.data).toBe(false)
        expect(snapshot.gcTime).toBe(Infinity)
      })

      it('should drop the participant table state once the switch is saved', () => {
        act(() => mockSubscribeToOperationFinish.mock.calls[0][0].callback())

        expect(
          queryClient.getQueryData([
            'accessModeQueuedSwitchHasTokens',
            mockSurvey.sid,
          ])
        ).toBeUndefined()
      })

      it('should queue a switch back if closing was sent while the user chose open', () => {
        // Sent by the save in the meantime: Only the app's queue knows yet
        queryClient.setQueryData([STATES.BUFFER], [])
        openMenu(t('Link with access code'))
        fireEvent.click(getOpenOption())

        expect(mockAddToBuffer).toHaveBeenCalledTimes(2)
        expect(mockSubscribeToOperationFinish).toHaveBeenCalledTimes(2)
      })

      it('should keep showing closed if the switch back is refused', async () => {
        // Sent in the meantime, and the queue refuses the switch back: The
        // survey stays closed on the server
        queryClient.setQueryData([STATES.BUFFER], [])
        mockAddToBuffer.mockImplementation(() => false)
        mockUpdate.mockClear()
        openMenu(t('Link with access code'))
        fireEvent.click(getOpenOption())

        expect(mockAddToBuffer).toHaveBeenCalledTimes(2)
        expect(mockUpdate).not.toHaveBeenCalled()
        expect(mockSubscribeToOperationFinish).toHaveBeenCalledTimes(1)
        await waitFor(() =>
          expect(
            screen.getByRole('button', { name: /Link with access code/ })
          ).toBeInTheDocument()
        )
      })

      it('should not offer open again once closing is sent', async () => {
        // Sending takes the change out of the queue
        setQueue([])
        await waitForQueueUpdate()
        openMenu(t('Link with access code'))

        expect(getOpenOption()).toBeNull()
      })
    })
  })
})
