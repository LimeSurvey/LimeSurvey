import { useState } from 'react'
import { useParams } from 'react-router-dom'
import classNames from 'classnames'

import { useAppState, useFocused } from 'hooks'
import { STATES } from 'helpers'
import { SideBarRow } from 'components/SideBar/SideBarRow'
import { QuestionListIcon } from 'components/icons'

import { SurveyLogicModal } from './SurveyLogicModal'

/**
 * Renders a question row in the survey structure, with its menu.
 * @param {Object} props Component properties.
 * @param {Object} props.question The question.
 * @param {string} props.language The language to show the question text in.
 * @param {Object} props.provided The drag and drop props of the row.
 * @param {Function} props.duplicateQuestion Duplicates the question.
 * @param {Function} props.deleteQuestion Deletes the question.
 * @param {number} props.groupIndex The index of the question's group.
 * @param {number} props.questionIndex The index of the question in its group.
 * @param {Object} props.snapshot The drag and drop state of the row.
 * @param {Object} props.focused The focused entity.
 * @param {boolean} props.isSurveyActive Whether the survey is active.
 * @param {boolean} props.areCodesVisible Whether the question codes are shown.
 * @param {Function} props.toggleQuestionCodes Shows or hides the question codes.
 * @returns {JSX.Element} The question row.
 */
export const RowQuestion = ({
  question,
  language,
  provided,
  duplicateQuestion,
  deleteQuestion,
  groupIndex,
  questionIndex,
  snapshot,
  focused,
  isSurveyActive,
  areCodesVisible = false,
  toggleQuestionCodes,
}) => {
  const { setFocused } = useFocused()
  const { surveyId } = useParams()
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

  // Each action is hidden, not disabled, without its own permission: A copy is
  // a new question, and the questions after it move down, so duplicating needs
  // the create and the update permission. Deleting needs the delete permission.
  const canDuplicate = !!hasCreatePermission && !!hasSurveyUpdatePermission
  const questionActions =
    canDuplicate || hasDeletePermission
      ? [
          {
            type: 'header',
            label: t('Question actions'),
          },
          canDuplicate && {
            type: 'item',
            label: t('Duplicate question'),
            icon: 'ri-file-copy-2-line',
            onClick: duplicateQuestion,
            testId: 'duplicate-button',
            disabled: { state: isSurveyActive },
          },
          hasDeletePermission && {
            type: 'item',
            label: t('Delete question'),
            icon: 'ri-delete-bin-fill',
            onClick: deleteQuestion,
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
        'focus-element': snapshot.isDragging,
        'opacity-25': question.attributes?.hide_question?.value,
      })}
    >
      <SideBarRow
        titlePlaceholder={t("What's your question?")}
        provided={provided}
        menuToggleId="meatball-menu-button"
        title={question.l10ns[language]?.question}
        isFocused={focused?.qid === question?.qid}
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
        ]}
        icon={<QuestionListIcon />}
        code={question.title}
        testId={`sidebar-row-question`}
        onRowClick={() =>
          setFocused({ ...question }, groupIndex, questionIndex)
        }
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
}
