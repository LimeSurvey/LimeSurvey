import { useEffect, useState } from 'react'
import { Button } from 'react-bootstrap'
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
import { Section } from 'components/Survey/Section'

import { QuestionGroup } from './QuestionGroup'

const GROUP_BATCH_SIZE = 10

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
  const groupCount = questionGroups.length
  const focusedGroupIndex = questionGroups.findIndex(
    ({ gid }) => gid === focused.gid
  )

  // Resolve sidebar jumps before rendering so the destination can scroll on mount.
  let start = Math.min(range.start, Math.max(0, groupCount - GROUP_BATCH_SIZE))
  let end = Math.min(range.end, groupCount)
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
        <Section className="d-flex justify-content-center my-3">
          <Button
            variant="outline-secondary"
            onClick={() =>
              setRange({ start: Math.max(0, start - GROUP_BATCH_SIZE), end })
            }
          >
            <span aria-hidden="true">+ </span>
            {t('Show previous groups')}
          </Button>
        </Section>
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
        <Section className="d-flex justify-content-center my-3">
          <Button
            variant="outline-secondary"
            onClick={() => setRange({ start, end: end + GROUP_BATCH_SIZE })}
          >
            <span aria-hidden="true">+ </span>
            {t('Show next groups')}
          </Button>
        </Section>
      )}
    </div>
  )
}
