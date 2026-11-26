import { useParams } from 'react-router-dom'

import {
  useAppState,
  useBuffer,
  useExpressionScriptValidation,
  useSurvey,
} from 'hooks'
import { QUESTION_RELEVANCE_DEFAULT_VALUE, STATES } from 'helpers'
import { Button } from 'components/UIComponents'
import { CloseCircleIcon, ExpandIcon } from 'components/icons'
import { getTooltipMessages } from 'helpers/options'
import { TooltipContainer } from 'components/TooltipContainer/TooltipContainer'

import { ExpressionScriptEditorOverlay } from '../Overlays'
import { handleConditionScriptUpdate } from './handleConditionScriptUpdate'
import {
  showConditionPopup,
  showResetAllConditionsOverlay,
  showWarningMessage,
} from '../utils'

/**
 * Shows the question's condition expression and opens it in the expression
 * editor. Without survey update permission, an existing expression opens
 * read-only, an empty one doesn't open, and the expression can't be reset.
 * @param {Object} props Component properties.
 * @param {Object} props.question The question with its condition expression.
 * @param {Function} props.onShowPanel Opens the expression panel.
 * @param {Function} props.onNavigateBack Closes the condition designer panels.
 * @returns {JSX.Element|null} The expression box.
 */
export const ExpressionScriptInputBox = ({
  question,
  onShowPanel,
  onNavigateBack,
}) => {
  const { surveyId } = useParams()
  const { update } = useSurvey(surveyId)
  const { addToBuffer } = useBuffer()
  const [hasSurveyUpdatePermission] = useAppState(
    STATES.HAS_SURVEY_UPDATE_PERMISSION
  )

  const validateExpression = useExpressionScriptValidation(
    surveyId,
    question?.qid
  )
  const hasConditions = (question?.scenarios ?? []).length > 0

  const maybeShowConditionsOverwriteWarning = () => {
    if (hasConditions) {
      showWarningMessage(
        t(
          `Conditions written in ExpressionScript mode can't be displayed inside the visual condition builder.`
        ),
        'bottom-center'
      )
    }
  }

  const handleApply = (newExpressionScript) => {
    handleConditionScriptUpdate(
      newExpressionScript,
      question.qid,
      addToBuffer,
      update,
      onNavigateBack
    )
  }

  if (!question) {
    return null
  }

  const hasExpression =
    !!question.relevance &&
    question.relevance !== QUESTION_RELEVANCE_DEFAULT_VALUE
  const canOpen = hasSurveyUpdatePermission || hasExpression
  const noPermissionTip = getTooltipMessages().NO_PERMISSION

  return (
    <div className="condition-script-trigger">
      <span
        className="text-muted text-truncate"
        style={canOpen ? { cursor: 'pointer' } : {}}
        onClick={() => {
          if (!canOpen) {
            return
          }
          onShowPanel(null, false, true)
          if (hasSurveyUpdatePermission) {
            maybeShowConditionsOverwriteWarning()
          }
        }}
      >
        {question?.relevance === QUESTION_RELEVANCE_DEFAULT_VALUE
          ? t('Enter expression...')
          : question?.relevance || ''}
      </span>
      <div className="d-flex gap-2">
        <TooltipContainer tip={noPermissionTip} showTip={!canOpen}>
          <Button
            className="d-flex align-items-center p-0 text-secondary"
            variant="link"
            disabled={!canOpen}
            ariaLabel={t('Expand expression script')}
            onClick={() => {
              showConditionPopup({
                html: (
                  <ExpressionScriptEditorOverlay
                    question={question}
                    onApply={handleApply}
                    validateExpression={validateExpression}
                    readOnly={!hasSurveyUpdatePermission}
                  />
                ),
                showCloseButton: false,
                width: '1156px',
              })
              if (hasSurveyUpdatePermission) {
                maybeShowConditionsOverwriteWarning()
              }
            }}
          >
            <ExpandIcon />
          </Button>
        </TooltipContainer>
        {hasExpression && (
          <TooltipContainer
            tip={noPermissionTip}
            showTip={!hasSurveyUpdatePermission}
          >
            <Button
              className="d-flex align-items-center p-0"
              variant="link"
              disabled={!hasSurveyUpdatePermission}
              ariaLabel={t('Delete all conditions')}
              onClick={() => {
                showResetAllConditionsOverlay({
                  onConfirmDelete: () => handleApply('1'),
                })
              }}
            >
              <CloseCircleIcon />
            </Button>
          </TooltipContainer>
        )}
      </div>
    </div>
  )
}
