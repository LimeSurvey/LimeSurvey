import { useEffect, useLayoutEffect, useRef, useState } from 'react'
import { DragDropContext, Draggable, Droppable } from '@hello-pangea/dnd'
import classNames from 'classnames'
import { cloneDeep } from 'lodash'
import Button from 'react-bootstrap/Button'
import { useNavigate, useParams } from 'react-router-dom'

import { queryClient } from 'queryClient'

import {
  arrayDeleteItem,
  DuplicateQuestionGroup,
  IsElementOnScreen,
  ScrollToElement,
  moveQuestionGroup,
  createBufferOperation,
  getReorganizedQuestionGroups,
  STATES,
  MoveQuestion,
  getReorganizedQuestions,
  InsertElementAndIncrementProperty,
  DuplicateQuestion,
  runWithSyncQueryNotifications,
  isFocusInsideGroup,
  getGroupIndexForDeletion,
  captureCanvasPosition,
  getFocusedCanvasElementId,
  restoreCanvasPosition,
} from 'helpers'
import {
  useFocused,
  useAppState,
  useBuffer,
  useEventCallback,
  useSurvey,
  useSurveyRequestTimestamp,
  useQuestionGroupPermissions,
} from 'hooks'
import { SideBarHeader } from 'components/SideBar'
import { CloseIcon } from 'components/icons'
import { ConfirmModal } from 'components/Modals'
import { TooltipContainer } from 'components/TooltipContainer/TooltipContainer'

import { getQuestionTypeInfo } from '../QuestionTypes'
import { RowPinned } from './RowPinned'
import { RowQuestionGroup } from './RowQuestionGroup'
import { arrayInsertItem } from '../../helpers/arrayInsertItem'

/** Sidebar tree of question groups and questions with drag-and-drop reordering. */
export const SurveyStructure = () => {
  const { surveyId } = useParams()
  const navigate = useNavigate()
  const { setFocused, unFocus, focused } = useFocused()
  const {
    survey: { questionGroups = [], language, showWelcome, sid } = {},
    update,
  } = useSurvey(surveyId)

  const { addToBuffer } = useBuffer()
  const { clearSurveyRequestTimestamp } = useSurveyRequestTimestamp()
  const [, setSurveyRefreshRequired] = useAppState(
    STATES.SURVEY_REFRESH_REQUIRED
  )

  const [hasSurveyUpdatePermission] = useAppState(
    STATES.HAS_SURVEY_UPDATE_PERMISSION
  )

  const [isSurveyActive] = useAppState(STATES.IS_SURVEY_ACTIVE, false)
  const { mayDuplicate, mayDelete } = useQuestionGroupPermissions()
  const canDeleteGroups = !isSurveyActive && mayDelete
  const canDuplicateGroups = !isSurveyActive && mayDuplicate
  const [isDraggingOutOfGroup, setIsDraggingOutOfGroup] = useState(false)
  const [deleteGroupState, setDeleteGroupState] = useState({
    show: false,
    questionGroup: null,
    index: null,
  })
  const [openGroups, setOpenGroups] = useState({})
  const appKeysByGidRef = useRef({})

  questionGroups.forEach((questionGroup) => {
    if (questionGroup.appKey) {
      appKeysByGidRef.current[questionGroup.gid] = questionGroup.appKey
    }
  })

  const getGroupOpenKey = (questionGroup) =>
    questionGroup.appKey ||
    appKeysByGidRef.current[questionGroup.gid] ||
    questionGroup.gid

  const areAllGroupsExpanded =
    questionGroups.length > 0 &&
    questionGroups.every(
      (questionGroup) => !!openGroups[getGroupOpenKey(questionGroup)]
    )

  const openedForFocusRef = useRef(null)

  useEffect(() => {
    const focusedGroup = questionGroups.find(
      (questionGroup) => questionGroup.gid === focused?.gid
    )
    if (!focusedGroup) {
      openedForFocusRef.current = null
      return
    }

    const groupOpenKey = getGroupOpenKey(focusedGroup)
    const focusKey = `${groupOpenKey}-${focused?.qid}`
    if (openedForFocusRef.current === focusKey) return

    openedForFocusRef.current = focusKey
    setOpenGroups((previousState) => ({
      ...previousState,
      [groupOpenKey]: true,
    }))
  }, [focused?.gid, focused?.qid, questionGroups])

  const handleToggleAllGroups = () => {
    const shouldExpandAll = !areAllGroupsExpanded

    setOpenGroups(
      questionGroups.reduce((acc, questionGroup) => {
        acc[getGroupOpenKey(questionGroup)] = shouldExpandAll
        return acc
      }, {})
    )
  }

  const handleUpdate = (questionGroups) => {
    // Only the groups: spreading this render's `survey` would write its older
    // top-level fields back over the current cache
    update({ questionGroups })
  }

  const handleClose = () => {
    navigate(`/survey/${sid}`)
  }

  const handleUpdateQuestionGroup = (questionGroup, index) => {
    const updatedQuestionGroups = [...questionGroups]
    updatedQuestionGroups[index] = questionGroup

    handleUpdate(updatedQuestionGroups)
  }

  const handleGroupDeletion = (questionGroup, index) => {
    if (!canDeleteGroups) return
    setDeleteGroupState({ show: true, questionGroup, index })
  }

  const handleConfirmGroupDeletion = () => {
    const index = getGroupIndexForDeletion(
      questionGroups,
      deleteGroupState.questionGroup?.gid
    )
    const questionGroup = questionGroups[index]
    if (!canDeleteGroups || !questionGroup) {
      setDeleteGroupState({ show: false, questionGroup: null, index: null })
      return
    }
    const [updatedQuestionGroups] = arrayDeleteItem(questionGroups, index)

    const operation = createBufferOperation(questionGroup.gid)
      .questionGroup()
      .delete()

    if (isFocusInsideGroup(focused, questionGroup)) {
      unFocus()
    }

    handleUpdate(updatedQuestionGroups)
    addToBuffer(operation)
    setDeleteGroupState({ show: false, questionGroup: null, index: null })
  }

  // Where the canvas was on screen before a drop, restored by the layout
  // effect below once the reorder is in the DOM
  const canvasPositionRef = useRef(null)

  /**
   * Returns the ids of the canvas elements a drop moves: The dragged
   * question, or the dragged group's header and its questions.
   */
  const getMovedCanvasElementIds = ({ type, source }) => {
    if (type === 'group') {
      const group = questionGroups[source.index]
      return group
        ? [
            `question-group-${group.gid}`,
            ...(group.questions ?? []).map(({ qid }) => `${qid}-question`),
          ]
        : []
    }
    const groupIndex = Number(source.droppableId.replace('g', ''))
    const question = questionGroups[groupIndex]?.questions?.[source.index]
    return question ? [`${question.qid}-question`] : []
  }

  /** Applies a drop without letting the canvas jump to the dragged item. */
  const handleDragEndKeepingCanvasInPlace = (dropResult) => {
    const position = dropResult.destination
      ? captureCanvasPosition(
          getFocusedCanvasElementId(
            focused,
            getQuestionTypeInfo().WELCOME_SCREEN,
            getQuestionTypeInfo().END_SCREEN
          ),
          getMovedCanvasElementIds(dropResult)
        )
      : null
    canvasPositionRef.current = position

    runWithSyncQueryNotifications(() => handleOnDragEnd(dropResult))

    // A drop that changes nothing renders nothing, so the layout effect does
    // not run: Resume the browser's scroll anchoring anyway
    if (position) {
      requestAnimationFrame(() => {
        if (canvasPositionRef.current === position) {
          canvasPositionRef.current = null
          restoreCanvasPosition(position)
        }
      })
    }
  }

  // Runs after the drop's re-render is in the DOM, before it is painted
  useLayoutEffect(() => {
    const position = canvasPositionRef.current
    if (position) {
      canvasPositionRef.current = null
      restoreCanvasPosition(position)
    }
  })

  const handleOnDragEnd = (dropResult) => {
    setIsDraggingOutOfGroup(false)
    const { source, destination, type } = dropResult
    // Dropped outside the list or no permission
    if (!destination || !hasSurveyUpdatePermission) {
      return
    }

    const currentIndex = dropResult.source.index
    const newIndex = dropResult.destination.index

    // Handle group reordering
    let reordered = reorderGroup(type, currentIndex, newIndex)

    if (!reordered) {
      // Handle moving question within the same group
      reordered = reorderQuestionWithinGroup(
        source,
        destination,
        currentIndex,
        newIndex
      )
    }

    if (!reordered) {
      // Handle moving question between groups
      reorderQuestionToNewGroup(source, destination)
    }
  }

  const onDragUpdate = (update) => {
    const { destination, source } = update
    if (!destination) {
      return
    }
    const isOutOfGroup =
      destination.droppableId !== source.droppableId && isSurveyActive
    setIsDraggingOutOfGroup(isOutOfGroup)
  }

  // A drop does not move the focus to the dragged item.
  // EditorContextController updates the stored position of whatever is
  // focused. When that is the moved question itself, its stored copy also
  // needs the new group, so it is refreshed here. Written to the cache
  // directly, like that sync does, because setFocused would also change the
  // URL and scroll the canvas to the question.
  const refreshFocusedQuestion = (movedQuestion, groupIndex, questionIndex) => {
    if (focused?.qid === undefined || focused.qid !== movedQuestion.qid) {
      return
    }
    queryClient.setQueryData([STATES.FOCUSED_ENTITY], {
      focused: cloneDeep(movedQuestion),
      groupIndex,
      questionIndex,
    })
  }

  const reorderGroup = (type, currentIndex, newIndex) => {
    if (type === 'group') {
      const reorderedQuestionGroups = moveQuestionGroup(
        questionGroups,
        currentIndex,
        newIndex
      )

      const operation = createBufferOperation()
        .questionGroupReorder()
        .update(getReorganizedQuestionGroups(reorderedQuestionGroups))
      addToBuffer(operation)
      handleUpdate(reorderedQuestionGroups)

      return true
    }

    return false
  }

  /** Moves a question inside its own group; returns false if source and destination groups differ. */
  const reorderQuestionWithinGroup = (
    source,
    destination,
    currentIndex,
    newIndex
  ) => {
    if (source.droppableId === destination.droppableId) {
      const groupIndex = Number(source.droppableId.replace('g', ''))
      const questions = questionGroups[groupIndex].questions
      const { movedQuestion, reorderedQuestions } = MoveQuestion(
        questions,
        currentIndex,
        newIndex
      )
      const sortOrder = groupIndex + 1
      const props = {
        [movedQuestion.gid]: {
          sortOrder: sortOrder,
          questions: getReorganizedQuestions(reorderedQuestions),
        },
      }
      const operation = createBufferOperation()
        .questionGroupReorder()
        .update(props)
      addToBuffer(operation)
      // New array and group objects, so the focus sync in
      // EditorContextController sees the change.
      const updatedQuestionGroups = [...questionGroups]
      updatedQuestionGroups[groupIndex] = {
        ...questionGroups[groupIndex],
        questions: reorderedQuestions,
      }
      handleUpdate(updatedQuestionGroups)
      refreshFocusedQuestion(movedQuestion, groupIndex, newIndex)
      return true
    }
    return false
  }

  /** Moves a question to another group; not allowed while the survey is active. */
  const reorderQuestionToNewGroup = (source, destination) => {
    if (!isSurveyActive) {
      const sourceGroupIndex = Number(source.droppableId.replace('g', ''))
      const destGroupIndex = Number(destination.droppableId.replace('g', ''))
      // remove question from source and add it to destination group
      const [sourceQuestions, [removedQuestion]] = arrayDeleteItem(
        questionGroups[sourceGroupIndex].questions,
        source.index
      )
      // The question and its subquestions now belong to the destination group.
      const destGid = questionGroups[destGroupIndex].gid
      const movedQuestion = {
        ...removedQuestion,
        gid: destGid,
        ...(Array.isArray(removedQuestion.subquestions) && {
          subquestions: removedQuestion.subquestions.map((subquestion) => ({
            ...subquestion,
            gid: destGid,
          })),
        }),
      }
      const destQuestions = arrayInsertItem(
        questionGroups[destGroupIndex].questions,
        destination.index,
        movedQuestion
      )

      // Refresh both affected groups. New array and group objects, so the
      // focus sync in EditorContextController sees the change.
      const updatedQuestionGroups = [...questionGroups]
      updatedQuestionGroups[sourceGroupIndex] = {
        ...questionGroups[sourceGroupIndex],
        questions: sourceQuestions,
      }
      updatedQuestionGroups[destGroupIndex] = {
        ...questionGroups[destGroupIndex],
        questions: destQuestions,
      }

      const operation = createBufferOperation()
        .questionGroupReorder()
        .update(getReorganizedQuestionGroups(updatedQuestionGroups))
      addToBuffer(operation)
      handleUpdate(updatedQuestionGroups)
      refreshFocusedQuestion(movedQuestion, destGroupIndex, destination.index)
    }
  }

  const handleQuestionGroupDuplication = (questionGroup, index) => {
    if (!canDuplicateGroups) return
    const duplicatedQuestionGroup = DuplicateQuestionGroup(questionGroup)

    const updatedQuestionGroups = InsertElementAndIncrementProperty(
      questionGroups,
      duplicatedQuestionGroup,
      index + 1,
      'sortOrder'
    )

    const operation = createBufferOperation(duplicatedQuestionGroup.gid)
      .questionGroup()
      .create({
        questionGroup: {
          ...duplicatedQuestionGroup,
          tempId: duplicatedQuestionGroup.gid,
        },
        questionGroupL10n: duplicatedQuestionGroup.l10ns,
      })

    handleUpdate(updatedQuestionGroups)
    addToBuffer(operation)

    duplicatedQuestionGroup.questions.map((question) => {
      const duplicatedQuestion = DuplicateQuestion(question)

      const operation = createBufferOperation(duplicatedQuestion.qid)
        .question()
        .create({
          question: { ...duplicatedQuestion, tempId: duplicatedQuestion.qid },
          questionL10n: { ...duplicatedQuestion.l10ns },
          attributes: { ...(duplicatedQuestion.attributes || {}) },
          answers: { ...(duplicatedQuestion.answers || []) },
          subquestions: { ...(duplicatedQuestion.subquestions || []) },
        })

      addToBuffer(operation)
    })

    const reorderOperation = createBufferOperation()
      .questionGroupReorder()
      .update(getReorganizedQuestionGroups(updatedQuestionGroups))

    addToBuffer(reorderOperation)

    setFocused(duplicatedQuestionGroup, index + 1)

    clearSurveyRequestTimestamp(surveyId)
    setSurveyRefreshRequired(true)
  }

  const getQuestionGroupDragStyle = (draggableStyle) => ({
    userSelect: 'none',
    margin: questionGroups.length > 0 ? `0 0 18px 0` : '',
    ...draggableStyle,
  })

  const scrollToElement = (id) => {
    const element = document.getElementById(id)

    if (!element) {
      return
    }

    const isElementOnScreen = IsElementOnScreen(element)

    if (!isElementOnScreen) {
      ScrollToElement(element)
    }
  }

  // Same functions on every render, so the memoized group rows only render
  // again when their own props change (the drag library also renders the rows
  // on every pointer move)
  const handleGroupUpdate = useEventCallback(handleUpdateQuestionGroup)
  const handleGroupDuplicate = useEventCallback(handleQuestionGroupDuplication)
  const handleGroupDelete = useEventCallback(handleGroupDeletion)
  const handleGroupTitleClick = useEventCallback((questionGroup, index) => {
    setFocused(questionGroup, index, undefined, false)
    scrollToElement(`question-group-${questionGroup.gid}`)
    setFocused({ ...questionGroup }, index)
  })
  const handleGroupToggle = useEventCallback((questionGroup, isOpen) => {
    setOpenGroups((previousState) => ({
      ...previousState,
      [getGroupOpenKey(questionGroup)]: isOpen,
    }))
  })

  return (
    <div
      data-testid="editor-structure-panel"
      className="d-flex"
      style={{ height: '100%' }}
    >
      <ConfirmModal
        show={deleteGroupState.show}
        onHide={() =>
          setDeleteGroupState({ show: false, questionGroup: null, index: null })
        }
        onConfirm={handleConfirmGroupDeletion}
        title={t('Delete question group')}
        description={t(
          'Are you sure you want to delete this question group? This action cannot be reverted.'
        )}
        confirmButtonText={t('Delete group')}
      />
      <div className="survey-structure">
        <div id="survey-menu" className="survey-menu">
          <SideBarHeader className="primary">
            <span role="heading" aria-level={2}>
              {t('Structure')}
            </span>
            <div className="d-flex align-items-center gap-2">
              {questionGroups.length > 0 && (
                <TooltipContainer
                  tip={
                    areAllGroupsExpanded ? t('Collapse all') : t('Expand all')
                  }
                  placement="bottom"
                >
                  <Button
                    variant="link"
                    className="p-0 text-black"
                    data-testid="btn-toggle-all-groups"
                    aria-label={
                      areAllGroupsExpanded ? t('Collapse all') : t('Expand all')
                    }
                    onClick={handleToggleAllGroups}
                  >
                    <i
                      className={classNames(
                        'fs-5 lh-1',
                        areAllGroupsExpanded
                          ? 'ri-collapse-vertical-line'
                          : 'ri-expand-vertical-line'
                      )}
                    />
                  </Button>
                </TooltipContainer>
              )}
              <Button
                variant="link"
                className="p-0 btn-close-lime"
                data-testid="btn-close-structure"
                aria-label={t('Close')}
                onClick={handleClose}
              >
                <CloseIcon className="text-black fill-current" />
              </Button>
            </div>
          </SideBarHeader>
          <RowPinned
            testId="survey-structure-header"
            title={t('Welcome')}
            disabled={!showWelcome}
            isFocused={
              focused?.info?.type === getQuestionTypeInfo().WELCOME_SCREEN.type
            }
            onRowClick={() => {
              scrollToElement('survey-header')
              setFocused({ info: getQuestionTypeInfo().WELCOME_SCREEN })
            }}
          />
          <DragDropContext
            onDragEnd={handleDragEndKeepingCanvasInPlace}
            onDragUpdate={onDragUpdate}
          >
            <Droppable
              key="all-groups"
              droppableId="all-groups"
              type="group"
              direction="vertical"
            >
              {(provided) => (
                <div
                  {...provided.droppableProps}
                  ref={provided.innerRef}
                  // Only while a question is dragged where it can't go:
                  // Without the permission, nothing can be picked up
                  style={{
                    cursor: isDraggingOutOfGroup ? 'not-allowed' : 'auto',
                  }}
                >
                  {questionGroups.map((questionGroup, index) => {
                    // Keyed by the group, not its position: A reorder moves
                    // the existing rows instead of rebuilding them.
                    const groupKey = `questionGroupStructure-${questionGroup.appKey || questionGroup.gid}`
                    const isGroupFocused =
                      focused?.gid === questionGroup.gid &&
                      focused?.qid === undefined

                    return (
                      <Draggable
                        index={index}
                        key={groupKey}
                        draggableId={groupKey}
                        // Reordering changes the survey content: Without the
                        // permission, the groups can't be picked up
                        isDragDisabled={!hasSurveyUpdatePermission}
                      >
                        {(provided, snapshot) => (
                          <div
                            data-ordervalue={questionGroup.sortOrder}
                            ref={provided.innerRef}
                            {...provided.draggableProps}
                            style={getQuestionGroupDragStyle(
                              provided.draggableProps.style
                            )}
                            className={classNames({
                              'focus-element': snapshot.isDragging,
                            })}
                          >
                            <RowQuestionGroup
                              questionGroup={questionGroup}
                              language={language}
                              surveyId={surveyId}
                              dragHandleProps={provided.dragHandleProps}
                              groupIndex={index}
                              isOpen={
                                !!openGroups[getGroupOpenKey(questionGroup)]
                              }
                              onToggle={handleGroupToggle}
                              isFocused={isGroupFocused}
                              isSurveyActive={isSurveyActive}
                              update={handleGroupUpdate}
                              duplicateGroup={handleGroupDuplicate}
                              deleteGroup={handleGroupDelete}
                              onTitleClick={handleGroupTitleClick}
                            />
                          </div>
                        )}
                      </Draggable>
                    )
                  })}
                  {provided.placeholder}
                </div>
              )}
            </Droppable>
          </DragDropContext>
          {questionGroups.length > 0 ? (
            <RowPinned
              testId="survey-structure-footer"
              title={t('End')}
              isFocused={
                focused?.info?.type === getQuestionTypeInfo().END_SCREEN.type
              }
              onRowClick={() => {
                scrollToElement('survey-footer-title')
                setFocused({ info: getQuestionTypeInfo().END_SCREEN })
              }}
            />
          ) : (
            <></>
          )}
        </div>
      </div>
    </div>
  )
}
