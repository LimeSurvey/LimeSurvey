import { useEffect, useLayoutEffect, useRef, useState } from 'react'
import { useParams } from 'react-router-dom'

import {
  useBuffer,
  useFocused,
  useSurveyRequestTimestamp,
  useAppState,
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

import { QuestionGroup } from './QuestionGroup'

const GROUP_BATCH_SIZE = 10
const GROUP_BATCH_ROOT_MARGIN = '400px 0px'

const QuestionGroupBatchBoundary = ({ onReach }) => {
  const [ref] = useIsInViewport(null, {
    initialInView: false,
    rootMargin: GROUP_BATCH_ROOT_MARGIN,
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
  const { focused = {}, setFocused, unFocus } = useFocused()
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
  const [hasSurveyUpdatePermission] = useAppState(
    STATES.HAS_SURVEY_UPDATE_PERMISSION
  )
  const canModifyGroups = !isSurveyActive && hasSurveyUpdatePermission

  const [range, setRange] = useState({ start: 0, end: GROUP_BATCH_SIZE })
  const prependAnchor = useRef(null)
  const groupCount = questionGroups.length
  const focusedGroupIndex = questionGroups.findIndex(
    ({ gid }) => gid === focused.gid
  )

  // Resolve sidebar jumps before rendering so the destination can scroll on mount.
  const canObserve = typeof IntersectionObserver !== 'undefined'
  let start = canObserve
    ? Math.min(range.start, Math.max(0, groupCount - GROUP_BATCH_SIZE))
    : 0
  let end = canObserve ? Math.min(range.end, groupCount) : groupCount
  const isFocusOutsideRange =
    focusedGroupIndex !== -1 &&
    (focusedGroupIndex < start || focusedGroupIndex >= end)
  if (isFocusOutsideRange) {
    start = Math.max(0, focusedGroupIndex - GROUP_BATCH_SIZE)
    end = Math.min(groupCount, focusedGroupIndex + GROUP_BATCH_SIZE + 1)
  }

  useEffect(() => {
    if (isFocusOutsideRange) {
      setRange({ start, end })
    }
  }, [isFocusOutsideRange, start, end])

  useLayoutEffect(() => {
    const anchor = prependAnchor.current
    prependAnchor.current = null
    if (anchor?.element.isConnected) {
      // Keep the first existing group in place when earlier groups are inserted.
      const offset = anchor.element.getBoundingClientRect().top - anchor.top
      if (offset) window.scrollBy({ top: offset, behavior: 'instant' })
    }
  }, [start])

  const loadPreviousGroups = (boundary) => {
    const element = boundary?.nextElementSibling
    if (element) {
      prependAnchor.current = {
        element,
        top: element.getBoundingClientRect().top,
      }
    }
    setRange((current) => ({
      ...current,
      start: Math.max(0, start - GROUP_BATCH_SIZE),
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
    if (!canModifyGroups) return
    setDeleteState({ show: true, index, gid: questionGroups[index]?.gid })
  }

  const handleConfirmGroupDeletion = () => {
    const index = getGroupIndexForDeletion(questionGroups, deleteState.gid)
    if (!canModifyGroups || index === -1) {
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
    if (!canModifyGroups) return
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

  let previousQuestionsTotal = questionGroups
    .slice(0, start)
    .reduce((total, group) => total + group.questions.length, 0)

  return (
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
        <QuestionGroupBatchBoundary
          key={`before-${start}`}
          onReach={loadPreviousGroups}
        />
      )}
      {questionGroups.slice(start, end).map((questionGroup, offset) => {
        const index = start + offset
        const firstQuestionNumber = previousQuestionsTotal
        previousQuestionsTotal += questionGroup.questions.length
        return (
          <div
            key={`questionGroup-${questionGroup.appKey || questionGroup.gid}`}
          >
            <QuestionGroup
              language={language}
              questionGroup={questionGroup}
              update={(questionGroup) => handleUpdate(index, questionGroup)}
              duplicateGroup={() =>
                handleQuestionGroupDuplication(questionGroup, index)
              }
              groupIndex={index}
              deleteGroup={() => handleGroupDeletion(index)}
              firstQuestionNumber={firstQuestionNumber}
              surveySettings={surveySettings}
            />
          </div>
        )
      })}
      {end < groupCount && (
        <QuestionGroupBatchBoundary
          key={`after-${end}`}
          onReach={() =>
            setRange((current) => ({
              ...current,
              end: end + GROUP_BATCH_SIZE,
            }))
          }
        />
      )}
    </div>
  )
}
