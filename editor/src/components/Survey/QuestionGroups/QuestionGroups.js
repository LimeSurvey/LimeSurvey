import { useLayoutEffect, useMemo, useRef, useState } from 'react'
import { useParams } from 'react-router-dom'

import {
  useBuffer,
  useFocused,
  useSurveyRequestTimestamp,
  useAppState,
  useQuestionGroupPermissions,
} from 'hooks'
import {
  createBufferOperation,
  DuplicateQuestion,
  DuplicateQuestionGroup,
  getReorganizedQuestionGroups,
  InsertElementAndIncrementProperty,
  isFocusInsideGroup,
  getGroupIndexForDeletion,
  STATES,
} from 'helpers'
import { ConfirmModal } from 'components/Modals'
import { useIsInViewport } from 'hooks/useInViewport'
import { getCanvasAnchorId } from 'helpers/canvasPosition'

import { getQuestionTypeInfo } from '../../QuestionTypes'

import { DraggedAwayFocusContext } from './draggedAwayFocus'
import { QuestionGroup } from './QuestionGroup'

const QUESTION_BATCH_SIZE = 10
const QUESTION_BATCH_ROOT_MARGIN = '400px 0px'

const QuestionBatchBoundary = ({ onReach }) => {
  const [ref] = useIsInViewport(null, {
    initialInView: false,
    rootMargin: QUESTION_BATCH_ROOT_MARGIN,
    onChange: (isInView) => {
      if (isInView && ref.current) onReach(ref.current)
    },
  })

  return <div ref={ref} aria-hidden="true" style={{ height: 1 }} />
}

export const QuestionGroups = ({
  language,
  questionGroups = [],
  update,
  surveySettings,
}) => {
  const { focused = {}, setFocused, unFocus, sidebarJump } = useFocused()
  const { addToBuffer } = useBuffer()
  const [deleteState, setDeleteState] = useState({
    show: false,
    index: null,
    gid: null,
  })
  const { surveyId } = useParams()
  const { clearSurveyRequestTimestamp } = useSurveyRequestTimestamp()
  const [, setSurveyRefreshRequired] = useAppState(
    STATES.SURVEY_REFRESH_REQUIRED
  )
  const [isSurveyActive] = useAppState(STATES.IS_SURVEY_ACTIVE, false)
  const { mayDuplicate, mayDelete } = useQuestionGroupPermissions()
  const canDeleteGroups = !isSurveyActive && mayDelete
  const canDuplicateGroups = !isSurveyActive && mayDuplicate

  const [range, setRange] = useState({ start: 0, end: QUESTION_BATCH_SIZE })
  // Kept here so a collapsed group stays collapsed after it is unloaded.
  const [collapsedGroups, setCollapsedGroups] = useState(() => new Set())
  const setGroupOpen = (groupKey, isOpen) =>
    setCollapsedGroups((current) => {
      if (current.has(groupKey) === !isOpen) return current
      const next = new Set(current)
      isOpen ? next.delete(groupKey) : next.add(groupKey)
      return next
    })
  const prependAnchor = useRef(null)
  const handledJump = useRef()
  // The focused entity a reorder moved out of the loaded questions.
  const draggedAwayFocus = useRef(null)
  const { groups, itemCount, questionItems } = useMemo(() => {
    let itemCount = 0
    const questionItems = []
    const groups = questionGroups.map((group) => {
      const firstItem = itemCount
      const firstQuestionNumber = questionItems.length
      group.questions.forEach((_, index) =>
        questionItems.push(firstItem + index)
      )
      // An empty group still needs a position so its header can be reached.
      itemCount += Math.max(1, group.questions.length)
      return { firstItem, endItem: itemCount, firstQuestionNumber }
    })
    return { groups, itemCount, questionItems }
  }, [questionGroups])

  const focusedGroupIndex = questionGroups.findIndex(
    ({ gid }) => String(gid) === String(focused.gid)
  )
  const focusedGroup = groups[focusedGroupIndex]
  const focusedQuestionIndex = questionGroups[
    focusedGroupIndex
  ]?.questions.findIndex(({ qid }) => String(qid) === String(focused.qid))
  const focusedItem = focusedGroup
    ? focusedGroup.firstItem + Math.max(0, focusedQuestionIndex)
    : -1

  const canObserve = typeof IntersectionObserver !== 'undefined'
  let start = canObserve ? Math.min(range.start, Math.max(0, itemCount - 1)) : 0
  let end = canObserve ? Math.min(range.end, itemCount) : itemCount
  const isFocusOutsideRange =
    focusedItem !== -1 && (focusedItem < start || focusedItem >= end)

  // Returns the batches around a question, or around a group without one.
  const getRangeAround = (group, questionIndex) => {
    if (questionIndex >= 0) {
      const index = group.firstQuestionNumber + questionIndex
      return {
        start: questionItems[index - QUESTION_BATCH_SIZE] ?? 0,
        end: (questionItems[index + QUESTION_BATCH_SIZE] ?? itemCount - 1) + 1,
      }
    }
    return {
      start: Math.max(0, group.firstItem - QUESTION_BATCH_SIZE),
      end: Math.min(itemCount, group.firstItem + QUESTION_BATCH_SIZE + 1),
    }
  }

  const focusKey = focused.qid ?? `group-${focused.gid}`
  const anchorId = getCanvasAnchorId()
  const isNewJump =
    sidebarJump !== undefined && sidebarJump !== handledJump.current
  const { WELCOME_SCREEN, END_SCREEN } = getQuestionTypeInfo()
  const isWelcomeJump = isNewJump && focused.info?.type === WELCOME_SCREEN.type
  const isEndJump = isNewJump && focused.info?.type === END_SCREEN.type

  // A reorder that moves the focused item is not a request to navigate to it.
  const shouldCenter =
    canObserve &&
    (isWelcomeJump ||
      isEndJump ||
      (focusedItem !== -1 &&
        (isNewJump ||
          (isFocusOutsideRange &&
            !anchorId &&
            draggedAwayFocus.current?.key !== focusKey))))

  // The question a reorder keeps in place must stay loaded.
  let anchorRange
  if (canObserve && anchorId && !shouldCenter) {
    questionGroups.some((group, groupIndex) => {
      const questionIndex = group.questions.findIndex(
        ({ qid }) => `${qid}-question` === anchorId
      )
      const isAnchor =
        questionIndex >= 0 || `question-group-${group.gid}` === anchorId
      if (!isAnchor) return false
      const item = groups[groupIndex].firstItem + Math.max(0, questionIndex)
      if (item < start || item >= end) {
        anchorRange = getRangeAround(groups[groupIndex], questionIndex)
      }
      return true
    })
  }

  // Load only the batch next to the screen, not everything on the way there.
  if (shouldCenter && isWelcomeJump) {
    start = 0
    end = Math.min(itemCount, QUESTION_BATCH_SIZE)
  } else if (shouldCenter && isEndJump) {
    start = Math.max(0, itemCount - QUESTION_BATCH_SIZE)
    end = itemCount
  } else if (shouldCenter || anchorRange) {
    const range =
      anchorRange ?? getRangeAround(focusedGroup, focusedQuestionIndex)
    start = range.start
    end = range.end
  }

  useLayoutEffect(() => {
    if (focusedItem === -1 || (focusedItem >= start && focusedItem < end)) {
      draggedAwayFocus.current = null
    } else if (anchorId) {
      draggedAwayFocus.current = { key: focusKey, sidebarJump }
    }
  })

  useLayoutEffect(() => {
    if (shouldCenter) handledJump.current = sidebarJump
    if (shouldCenter || anchorRange) setRange({ start, end })
  }, [shouldCenter, Boolean(anchorRange), sidebarJump, start, end])

  useLayoutEffect(() => {
    const anchor = prependAnchor.current
    prependAnchor.current = null
    if (anchor?.element.isConnected) {
      const offset = anchor.element.getBoundingClientRect().top - anchor.top
      if (offset) window.scrollBy({ top: offset, behavior: 'instant' })
    }
  }, [start])

  const loadPreviousQuestions = (boundary) => {
    const group = boundary.nextElementSibling
    const element = group?.querySelector('[id$="-question"]') || group
    if (element) {
      prependAnchor.current = {
        element,
        top: element.getBoundingClientRect().top,
      }
    }
    setRange((current) => ({
      ...current,
      start: Math.max(0, start - QUESTION_BATCH_SIZE),
    }))
  }

  const handleUpdate = (index, questionGroup) => {
    update([
      ...questionGroups.slice(0, index),
      questionGroup,
      ...questionGroups.slice(index + 1),
    ])
  }

  const handleGroupDeletion = (index) => {
    if (!canDeleteGroups) return
    setDeleteState({ show: true, index, gid: questionGroups[index]?.gid })
  }

  const handleConfirmGroupDeletion = () => {
    const index = getGroupIndexForDeletion(questionGroups, deleteState.gid)
    if (!canDeleteGroups || index === -1) {
      setDeleteState({ show: false, index: null, gid: null })
      return
    }
    const updatedQuestionGroups = [...questionGroups]
    updatedQuestionGroups.splice(index, 1)
    update(updatedQuestionGroups)

    const operation = createBufferOperation(questionGroups[index].gid)
      .questionGroup()
      .delete()

    addToBuffer(operation)

    if (isFocusInsideGroup(focused, questionGroups[index])) {
      unFocus()
    }

    setDeleteState({ show: false, index: null, gid: null })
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
    update(updatedQuestionGroups)
    setFocused(duplicatedQuestionGroup, index + 1)

    clearSurveyRequestTimestamp(surveyId)
    setSurveyRefreshRequired(true)
  }

  return (
    <DraggedAwayFocusContext.Provider value={draggedAwayFocus}>
      <div>
        <ConfirmModal
          show={deleteState.show}
          onHide={() => setDeleteState({ show: false, index: null, gid: null })}
          onConfirm={handleConfirmGroupDeletion}
          title={t('Delete question group')}
          description={t(
            'Are you sure you want to delete this question group? This action cannot be reverted.'
          )}
          confirmButtonText={t('Delete group')}
          id="delete-question-group-modal"
        />
        {start > 0 && (
          <QuestionBatchBoundary
            key={`before-${start}`}
            onReach={loadPreviousQuestions}
          />
        )}
        {questionGroups.map((questionGroup, index) => {
          const { firstItem, endItem, firstQuestionNumber } = groups[index]
          if (firstItem >= end || endItem <= start) return null
          const groupKey = questionGroup.appKey || questionGroup.gid

          return (
            <div key={`questionGroup-${groupKey}`}>
              <QuestionGroup
                isOpen={!collapsedGroups.has(groupKey)}
                onOpenChange={(isOpen) => setGroupOpen(groupKey, isOpen)}
                language={language}
                questionGroup={questionGroup}
                update={(questionGroup) => handleUpdate(index, questionGroup)}
                duplicateGroup={() =>
                  handleQuestionGroupDuplication(questionGroup, index)
                }
                groupIndex={index}
                deleteGroup={() => handleGroupDeletion(index)}
                firstQuestionNumber={firstQuestionNumber}
                firstVisibleQuestion={Math.max(0, start - firstItem)}
                endVisibleQuestion={end - firstItem}
                surveySettings={surveySettings}
              />
            </div>
          )
        })}
        {end < itemCount && (
          <QuestionBatchBoundary
            key={`after-${end}`}
            onReach={() =>
              setRange((current) => ({
                ...current,
                end: end + QUESTION_BATCH_SIZE,
              }))
            }
          />
        )}
      </div>
    </DraggedAwayFocusContext.Provider>
  )
}
