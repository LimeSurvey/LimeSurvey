import { memo, useState } from 'react'
import classNames from 'classnames'

import { useAppState } from 'hooks'
import { STATES } from 'helpers'
import { SideBarRow } from 'components/SideBar/SideBarRow'
import { QuestionListIcon } from 'components/icons'
import { hasSubquestions, hasTempId } from 'helpers'

import { SurveyLogicModal } from './SurveyLogicModal'

/**
 * Structure row of a question, with its menu. Memoized, so it only renders
 * again when its own props change: Not on every pointer move of a drag, and
 * not for changes to other questions, the focus or the URL. That needs props
 * that keep their identity, so the handlers get the question and its index as
 * arguments instead of being created for each row. The question actions are
 * hidden without their permissions.
 * @param {Object} props Component properties.
 * @param {Object} props.question The question.
 * @param {string} props.language The language to show the question text in.
 * @param {number|string} props.surveyId The survey of the question.
 * @param {Object} props.dragHandleProps The drag handle props of the row.
 * @param {number} props.questionIndex The index of the question in its group.
 * @param {boolean} props.isDragging Whether the row is being dragged.
 * @param {boolean} props.isFocused Whether the question is focused.
 * @param {boolean} props.isSurveyActive Whether the survey is active.
 * @param {boolean} props.areCodesVisible Whether the question codes are shown.
 * @param {boolean} props.isWaitingForSave Whether changes are still being saved.
 * @param {Function} props.onSelect Focuses the question, called with the question and its index.
 * @param {Function} props.duplicateQuestion Duplicates the question, called with the question and its index.
 * @param {Function} props.deleteQuestion Deletes the question, called with its index.
 * @param {Function} props.exportQuestion Downloads the question as a file, called with the question.
 * @param {Function} props.toggleQuestionCodes Shows or hides the question codes.
 * @returns {JSX.Element} The question row.
 */
export const RowQuestion = memo(function RowQuestion({
  question,
  language,
  surveyId,
  dragHandleProps,
  questionIndex,
  isDragging = false,
  isFocused = false,
  isSurveyActive,
  areCodesVisible = false,
  isWaitingForSave = false,
  /* (question, questionIndex) */
  onSelect,
  /* (question, questionIndex) */
  duplicateQuestion,
  /* (questionIndex) */
  deleteQuestion,
  /* (question) */
  exportQuestion,
  toggleQuestionCodes,
  isRelevanceVisible = false,
  toggleSubquestionRelevance,
}) {
  const [showLogicModal, setShowLogicModal] = useState(false)
  const [hasSurveyUpdatePermission] = useAppState(
    STATES.HAS_SURVEY_UPDATE_PERMISSION
  )
  const [hasDeletePermission] = useAppState(
    STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION
  )
  const [hasCreatePermission] = useAppState(
    STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION
  )
  const [hasExportPermission] = useAppState(STATES.HAS_SURVEY_EXPORT_PERMISSION)

  // Each action is hidden, not disabled, without its own permission: A copy is
  // a new question, and the questions after it move down, so duplicating needs
  // the create and the update permission. Deleting needs the delete permission.
  const canDuplicate = !!hasCreatePermission && !!hasSurveyUpdatePermission
  // The file is built from the saved question
  const isExportDisabled = isWaitingForSave || hasTempId(String(question.qid))
  const questionActions =
    canDuplicate || hasDeletePermission || hasExportPermission
      ? [
          {
            type: 'header',
            label: t('Question actions'),
          },
          canDuplicate && {
            type: 'item',
            label: t('Duplicate question'),
            icon: 'ri-file-copy-2-line',
            onClick: () => duplicateQuestion(question, questionIndex),
            testId: 'duplicate-button',
            disabled: { state: isSurveyActive },
          },
          hasExportPermission && {
            type: 'item',
            label: t('Export question'),
            icon: 'ri-download-2-line',
            onClick: () => exportQuestion(question),
            testId: 'export-button',
            disabled: {
              state: isExportDisabled,
              tooltip: t('Waiting for changes to be saved...'),
            },
          },
          hasDeletePermission && {
            type: 'item',
            label: t('Delete question'),
            icon: 'ri-delete-bin-fill',
            onClick: () => deleteQuestion(questionIndex),
            className: 'text-danger',
            testId: 'delete-button',
            disabled: { state: isSurveyActive },
          },
          { type: 'divider' },
        ].filter(Boolean)
      : []

  return (
    <div
      className={classNames({
        'focus-element': isDragging,
        'opacity-25': question.attributes?.hide_question?.value,
      })}
    >
      <SideBarRow
        titlePlaceholder={t("What's your question?")}
        provided={{ dragHandleProps }}
        menuToggleId="meatball-menu-button"
        title={question.l10ns[language]?.question}
        isFocused={isFocused}
        menuItems={[
          ...questionActions,
          {
            type: 'item',
            label: t('Check logic'),
            onClick: () => setShowLogicModal(true),
            testId: 'show-logic-button',
            hideIconSpace: true,
          },
          {
            type: 'item',
            // The label and icon show the action, not the current state
            label: areCodesVisible
              ? t('Hide question codes')
              : t('Show question codes'),
            onClick: toggleQuestionCodes,
            testId: 'toggle-question-codes-button',
            trailingIcon: areCodesVisible ? 'ri-eye-off-line' : 'ri-eye-line',
          },
          ...(hasSubquestions(question.type)
            ? [
                {
                  type: 'item',
                  label: isRelevanceVisible
                    ? t('Hide subquestion relevance')
                    : t('Show subquestion relevance'),
                  onClick: toggleSubquestionRelevance,
                  testId: 'toggle-subquestion-relevance-button',
                  trailingIcon: isRelevanceVisible
                    ? 'ri-eye-off-line'
                    : 'ri-eye-line',
                },
              ]
            : []),
        ]}
        icon={<QuestionListIcon />}
        code={question.title}
        testId={`sidebar-row-question`}
        onRowClick={() => onSelect(question, questionIndex)}
      />
      <SurveyLogicModal
        show={showLogicModal}
        onHide={() => setShowLogicModal(false)}
        sid={surveyId}
        qid={question.qid}
        language={language}
      />
    </div>
  )
})
