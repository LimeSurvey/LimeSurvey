// Import shared mocks
import 'tests/mocks'

import { act } from 'react'
import { renderWithProviders } from 'tests/testUtils'
import { SurveyStructure } from './SurveyStructure'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import surveyData from 'helpers/data/survey-detail.json'
import { queryClient } from 'queryClient'
import { STATES } from 'helpers'

// Wrap DragDropContext so tests can trigger its drag callbacks directly
let mockDragDropContextProps
jest.mock('@hello-pangea/dnd', () => {
  const actual = jest.requireActual('@hello-pangea/dnd')
  const { createElement } = jest.requireActual('react')

  return {
    ...actual,
    DragDropContext: (props) => {
      mockDragDropContextProps = props
      return createElement(actual.DragDropContext, props)
    },
  }
})

// React Query notifies subscribers on a setTimeout(0), so wait a tick for the re-render
const setAppState = (key, value) =>
  act(async () => {
    queryClient.setQueryData(['appState', key], value)
    await new Promise((resolve) => setTimeout(resolve, 0))
  })

const getAllGroupsContainer = () =>
  document.querySelector('[data-rfd-droppable-id="all-groups"]')

const getDragHandles = (prefix) =>
  document.querySelectorAll(`[data-rfd-drag-handle-draggable-id^="${prefix}"]`)

const getGroupRows = () =>
  screen.getAllByTestId('survey-structure-question-group')

const dropItem = (type, droppableId, fromIndex, toIndex) =>
  act(() => {
    mockDragDropContextProps.onDragEnd({
      type,
      source: { droppableId, index: fromIndex },
      destination: { droppableId, index: toIndex },
    })
  })

describe('SurveyStructure', () => {
  const Survey = surveyData.survey

  afterEach(async () => {
    await setAppState(STATES.IS_SURVEY_ACTIVE, false)
    await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, true)
  })

  test('Should have the Header and Footer', async () => {
    await renderWithProviders(<SurveyStructure />)

    const header = await screen.findByTestId('survey-structure-header')
    const footer = await screen.findByTestId('survey-structure-footer')

    expect(header).toBeDefined()
    expect(footer).toBeDefined()
  })

  test('Welcome row is selected by click and by keyboard', async () => {
    await renderWithProviders(<SurveyStructure />)

    const header = await screen.findByTestId('survey-structure-header')
    const footer = await screen.findByTestId('survey-structure-footer')
    expect(header).not.toHaveAttribute('aria-current')

    header.focus()
    await userEvent.keyboard('{Enter}')
    await waitFor(() => expect(header).toHaveAttribute('aria-current', 'true'))

    await userEvent.click(footer)
    await waitFor(() => expect(footer).toHaveAttribute('aria-current', 'true'))
    expect(header).not.toHaveAttribute('aria-current')
  })

  test('Should have all of the survey question groups', async () => {
    await renderWithProviders(<SurveyStructure />)

    const questionGroups = await screen.findAllByTestId(
      'survey-structure-question-group'
    )

    expect(questionGroups.length).toBe(Survey?.questionGroups.length)
  })

  test('Should use the default cursor on the groups container', async () => {
    await renderWithProviders(<SurveyStructure />)

    expect(getAllGroupsContainer()).toHaveStyle({ cursor: 'auto' })
  })

  // Reordering is a change of the survey content: Without the permission,
  // the rows can't be picked up at all, instead of snapping back on drop
  test('Should let the groups and questions be dragged with survey update permission', async () => {
    await renderWithProviders(<SurveyStructure />)
    await userEvent.click(
      within(getGroupRows()[0]).getByTestId('sidebar-row-toggler-button')
    )

    await waitFor(() =>
      expect(getDragHandles('question-').length).toBeGreaterThan(0)
    )
    expect(getDragHandles('questionGroupStructure-').length).toBe(
      Survey.questionGroups.length
    )
  })

  test('Should not let the groups and questions be dragged without survey update permission', async () => {
    await renderWithProviders(<SurveyStructure />)
    await userEvent.click(
      within(getGroupRows()[0]).getByTestId('sidebar-row-toggler-button')
    )
    await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, false)

    await waitFor(() =>
      expect(getDragHandles('questionGroupStructure-')).toHaveLength(0)
    )
    expect(getDragHandles('question-')).toHaveLength(0)
    // The rows are still there, only not draggable
    expect(getGroupRows()).toHaveLength(Survey.questionGroups.length)
  })

  // The rows can't be picked up then: Nothing is being dropped, e.g. in the
  // gap between two groups
  test('Should use the default cursor without survey update permission', async () => {
    await renderWithProviders(<SurveyStructure />)
    await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, false)

    expect(getAllGroupsContainer()).toHaveStyle({ cursor: 'auto' })
  })

  test('Should show not-allowed cursor while dragging a question out of its group on an active survey', async () => {
    await renderWithProviders(<SurveyStructure />)
    await setAppState(STATES.IS_SURVEY_ACTIVE, true)

    act(() => {
      mockDragDropContextProps.onDragUpdate({
        source: { droppableId: 'g0', index: 0 },
        destination: { droppableId: 'g1', index: 0 },
      })
    })

    expect(getAllGroupsContainer()).toHaveStyle({ cursor: 'not-allowed' })

    act(() => {
      mockDragDropContextProps.onDragEnd({
        source: { droppableId: 'g0', index: 0 },
        destination: null,
      })
    })

    expect(getAllGroupsContainer()).toHaveStyle({ cursor: 'auto' })
  })

  test('A group expanded by hand stays expanded after it is moved', async () => {
    await renderWithProviders(<SurveyStructure />)
    const movedGroupName = Survey.questionGroups[2].l10ns.en.groupName
    const toggler = within(getGroupRows()[2]).getByTestId(
      'sidebar-row-toggler-button'
    )
    await userEvent.click(toggler)
    expect(toggler).toHaveAttribute('aria-expanded', 'true')

    await dropItem('group', 'all-groups', 2, 0)

    const firstRow = getGroupRows()[0]
    expect(firstRow).toHaveTextContent(movedGroupName)
    expect(
      within(firstRow).getByTestId('sidebar-row-toggler-button')
    ).toHaveAttribute('aria-expanded', 'true')

    await dropItem('group', 'all-groups', 0, 2)
  })

  test('Reordering questions moves the existing rows instead of rebuilding them', async () => {
    await renderWithProviders(<SurveyStructure />)
    await userEvent.click(
      within(getGroupRows()[0]).getByTestId('sidebar-row-toggler-button')
    )
    const getQuestionRows = () =>
      within(
        document.querySelector('[data-rfd-droppable-id="g0"]')
      ).getAllByTestId('sidebar-row-question')
    const [firstRow] = getQuestionRows()

    await dropItem('question', 'g0', 0, 2)

    expect(getQuestionRows()[2]).toBe(firstRow)

    await dropItem('question', 'g0', 2, 0)
  })

  describe('Expand and collapse all groups', () => {
    const getToggleAllButton = () =>
      screen.findByTestId('btn-toggle-all-groups')

    const getGroupTogglers = () =>
      getGroupRows().map((row) =>
        within(row).getByTestId('sidebar-row-toggler-button')
      )

    const expectAllGroupsExpanded = (isExpanded) =>
      waitFor(() =>
        getGroupTogglers().forEach((toggler) =>
          expect(toggler).toHaveAttribute('aria-expanded', String(isExpanded))
        )
      )

    test('names the close button', async () => {
      await renderWithProviders(<SurveyStructure />)
      expect(await screen.findByTestId('btn-close-structure')).toHaveAttribute(
        'aria-label',
        'Close structure'
      )
    })

    test('expands every group, then collapses every group', async () => {
      await renderWithProviders(<SurveyStructure />)
      const toggleAll = await getToggleAllButton()
      expect(toggleAll).toHaveAttribute('aria-label', 'Expand all groups')

      await userEvent.click(toggleAll)
      await expectAllGroupsExpanded(true)
      expect(toggleAll).toHaveAttribute('aria-label', 'Collapse all groups')

      await userEvent.click(toggleAll)
      await expectAllGroupsExpanded(false)
      expect(toggleAll).toHaveAttribute('aria-label', 'Expand all groups')
    })

    test('expands the rest when only some groups are open', async () => {
      await renderWithProviders(<SurveyStructure />)
      const toggleAll = await getToggleAllButton()
      await userEvent.click(toggleAll)
      await userEvent.click(toggleAll)

      await userEvent.click(getGroupTogglers()[0])
      expect(getGroupTogglers()[0]).toHaveAttribute('aria-expanded', 'true')
      expect(toggleAll).toHaveAttribute('aria-label', 'Expand all groups')

      await userEvent.click(toggleAll)
      await expectAllGroupsExpanded(true)
    })

    test('collapses the group of the focused question too, and focusing opens it again', async () => {
      await renderWithProviders(<SurveyStructure />)
      const toggleAll = await getToggleAllButton()
      await userEvent.click(toggleAll)
      await expectAllGroupsExpanded(true)
      await userEvent.click(
        within(
          document.querySelector('[data-rfd-droppable-id="g0"]')
        ).getAllByTestId('sidebar-row-question')[0]
      )

      await userEvent.click(toggleAll)
      await expectAllGroupsExpanded(false)

      await userEvent.click(
        within(getGroupRows()[1]).getByText(
          Survey.questionGroups[1].l10ns.en.groupName
        )
      )
      await waitFor(() =>
        expect(getGroupTogglers()[1]).toHaveAttribute('aria-expanded', 'true')
      )
      expect(getGroupTogglers()[0]).toHaveAttribute('aria-expanded', 'false')
    })

    test('reopens a collapsed group when the focus comes back to it from outside the groups', async () => {
      await renderWithProviders(<SurveyStructure />)
      const groupName = Survey.questionGroups[0].l10ns.en.groupName

      await userEvent.click(within(getGroupRows()[0]).getByText(groupName))
      await waitFor(() =>
        expect(getGroupTogglers()[0]).toHaveAttribute('aria-expanded', 'true')
      )
      await userEvent.click(getGroupTogglers()[0])
      expect(getGroupTogglers()[0]).toHaveAttribute('aria-expanded', 'false')

      await userEvent.click(
        await screen.findByTestId('survey-structure-header')
      )
      await userEvent.click(within(getGroupRows()[0]).getByText(groupName))
      await waitFor(() =>
        expect(getGroupTogglers()[0]).toHaveAttribute('aria-expanded', 'true')
      )
    })

    const setGroupAppKeys = (appKeys) =>
      act(async () => {
        queryClient.setQueryData([STATES.SURVEY], ({ survey }) => ({
          survey: {
            ...survey,
            questionGroups: survey.questionGroups.map((questionGroup, index) =>
              index < appKeys.length
                ? { ...questionGroup, appKey: appKeys[index] }
                : questionGroup
            ),
          },
        }))
        await new Promise((resolve) => setTimeout(resolve, 0))
      })

    const restoreSurvey = (survey) =>
      act(async () => {
        queryClient.setQueryData([STATES.SURVEY], survey)
      })

    test('keeps a new focused group open when a refresh drops its appKey', async () => {
      await renderWithProviders(<SurveyStructure />)
      const originalSurvey = queryClient.getQueryData([STATES.SURVEY])

      await setGroupAppKeys(['new-group'])
      await userEvent.click(
        within(getGroupRows()[0]).getByText(
          Survey.questionGroups[0].l10ns.en.groupName
        )
      )
      await waitFor(() =>
        expect(getGroupTogglers()[0]).toHaveAttribute('aria-expanded', 'true')
      )

      await setGroupAppKeys([undefined])
      await waitFor(() =>
        expect(getGroupTogglers()[0]).toHaveAttribute('aria-expanded', 'true')
      )

      await restoreSurvey(originalSurvey)
    })

    test('keeps new groups expanded when a refresh drops their appKeys', async () => {
      await renderWithProviders(<SurveyStructure />)
      const originalSurvey = queryClient.getQueryData([STATES.SURVEY])

      await setGroupAppKeys(['new-group-1', 'new-group-2'])
      const toggleAll = await getToggleAllButton()
      await userEvent.click(toggleAll)
      await expectAllGroupsExpanded(true)

      await setGroupAppKeys([undefined, undefined])
      await expectAllGroupsExpanded(true)
      expect(toggleAll).toHaveAttribute('aria-label', 'Collapse all groups')

      await restoreSurvey(originalSurvey)
    })
  })

  describe('Dropping does not move the focus to the dragged item', () => {
    const getFocusState = () =>
      queryClient.getQueryData([STATES.FOCUSED_ENTITY])

    const dropQuestionInGroup = (fromGroup, fromIndex, toGroup, toIndex) =>
      act(() => {
        mockDragDropContextProps.onDragEnd({
          type: 'question',
          source: { droppableId: `g${fromGroup}`, index: fromIndex },
          destination: { droppableId: `g${toGroup}`, index: toIndex },
        })
      })

    test('A dropped question or group does not take the focus', async () => {
      await renderWithProviders(<SurveyStructure />)
      const welcome = await screen.findByTestId('survey-structure-header')
      await userEvent.click(welcome)
      await waitFor(() =>
        expect(welcome).toHaveAttribute('aria-current', 'true')
      )

      await dropItem('question', 'g0', 0, 2)
      await dropItem('group', 'all-groups', 1, 3)

      const currentRows = [
        ...document.querySelectorAll('[aria-current="true"]'),
      ].map((row) => row.getAttribute('data-testid'))
      expect(currentRows).toEqual(['survey-structure-header'])
      expect(getFocusState().focused.qid).toBeUndefined()

      await dropItem('group', 'all-groups', 3, 1)
      await dropItem('question', 'g0', 2, 0)
    })

    test('The focused question keeps the focus, with its new group, when it is dragged', async () => {
      await renderWithProviders(<SurveyStructure />)
      const question = Survey.questionGroups[0].questions[0]
      const destinationGid = Survey.questionGroups[1].gid
      await userEvent.click(
        within(getGroupRows()[0]).getByTestId('sidebar-row-toggler-button')
      )
      await userEvent.click(
        within(
          document.querySelector('[data-rfd-droppable-id="g0"]')
        ).getAllByTestId('sidebar-row-question')[0]
      )
      await waitFor(() =>
        expect(getFocusState().focused.qid).toBe(question.qid)
      )

      await dropQuestionInGroup(0, 0, 1, 1)

      expect(getFocusState()).toEqual(
        expect.objectContaining({
          focused: expect.objectContaining({
            qid: question.qid,
            gid: destinationGid,
          }),
          groupIndex: 1,
          questionIndex: 1,
        })
      )

      await dropQuestionInGroup(1, 1, 0, 0)
    })
  })
})

describe('SurveyStructure group actions by permission', () => {
  afterEach(async () => {
    await setAppState(STATES.IS_SURVEY_ACTIVE, false)
    await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, true)
    await setAppState(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION, true)
    await setAppState(STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION, true)
  })

  const openFirstGroupMenu = async ({ update, create, del }) => {
    await renderWithProviders(<SurveyStructure />)
    await setAppState(STATES.IS_SURVEY_ACTIVE, false)
    await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, update)
    await setAppState(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION, create)
    await setAppState(STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION, del)
    const [toggle] = await screen.findAllByRole('button', {
      name: 'Question group menu',
    })
    await userEvent.click(toggle)
  }

  // Deleting a group only needs the content delete permission
  test('Should ask to delete a group with only the delete permission', async () => {
    await openFirstGroupMenu({ update: false, create: false, del: true })

    await userEvent.click(screen.getByText('Delete group'))

    expect(await screen.findByText('Delete question group')).toBeInTheDocument()
  })

  // Duplicating adds a group and copies its questions and their order, which
  // needs the update permission as well
  test('Should not offer duplicating a group without the update permission', async () => {
    await openFirstGroupMenu({ update: false, create: true, del: false })

    expect(screen.queryByText('Duplicate group')).toBeNull()
  })
})
