import { useState } from 'react'
import { foldGutter, foldService } from '@codemirror/language'
import { autocompletion } from '@codemirror/autocomplete'

import { ExpressionScriptEditor } from 'components/UIComponents'
import { QUESTION_RELEVANCE_DEFAULT_VALUE, SwalAlert } from 'helpers'
import { Button } from 'components'

import {
  isValidRelevanceValue,
  makeExpressionReadable,
  clean,
  getConditionState,
  getCurrentQuestionInfo,
  runIfConditionUnchanged,
  showConditionOverwriteConfirmationOverlay,
  showConditionPopup,
} from '../utils'

/**
 * Renders the popup to edit a question's condition expression.
 * @param {Object} props Component properties.
 * @param {Object} props.question The question with its condition expression.
 * @param {Function} props.onApply Saves the changed expression, returns whether it was applied.
 * @param {Function} props.validateExpression Validates the expression while it is typed.
 * @param {boolean} props.readOnly Whether the expression can only be viewed. The popup
 *   is rendered outside the app's providers, so the caller passes the permission.
 * @param {string} [props.draft] The expression to show instead of the question's,
 *   e.g. a draft whose saving was refused.
 * @returns {JSX.Element} The expression popup.
 */
export const ExpressionScriptEditorOverlay = ({
  question,
  onApply,
  validateExpression,
  readOnly = false,
  draft,
}) => {
  const expressionScript =
    question?.relevance === QUESTION_RELEVANCE_DEFAULT_VALUE
      ? ''
      : question?.relevance || ''

  const [content, setContent] = useState(
    draft ?? makeExpressionReadable(expressionScript)
  )
  const [cleanContent, setCleanContent] = useState(clean(content))

  const handleChange = (newContent) => {
    setCleanContent(clean(newContent))
    setContent(newContent)
  }

  const handleApplyClick = () => {
    // The popup can stay open while the survey is refreshed: decide on the
    // question's scenarios as they are now, not when the popup opened
    const currentQuestion =
      getCurrentQuestionInfo(question?.qid).question ?? question
    if (currentQuestion?.scenarios?.length > 0) {
      // The confirmation only applies to the scenarios it was shown for
      const shownCondition = getConditionState(currentQuestion)
      showConditionOverwriteConfirmationOverlay({
        onConfirm: () => {
          SwalAlert.close()
          runIfConditionUnchanged(currentQuestion.qid, shownCondition, () => {
            // Refused, e.g. without the permission: The confirmation replaced
            // the editor, so show it again with the draft
            if (!onApply(cleanContent)) {
              showExpressionScriptEditorPopup({
                question,
                onApply,
                validateExpression,
                readOnly,
                draft: content,
              })
            }
          })
        },
      })
    } else if (onApply(cleanContent)) {
      // Applied, or nothing to apply. A refused change, e.g. without the
      // permission, keeps the draft open.
      SwalAlert.close()
    }
  }

  return (
    <div className="condition-designer-overlay">
      <div className="condition-designer-overlay-title">
        <h2>{t('Condition code')}</h2>
      </div>
      {!readOnly && (
        <p className="condition-designer-overlay-message">
          {t('Edit or copy large conditions')}
        </p>
      )}
      <div className="text-start condition-designer-overlay-textarea-container">
        <ExpressionScriptEditor
          id="expression-script-editor"
          value={content}
          height="50vh"
          width="100%"
          className="text-start expression-script-codemirror"
          onChange={handleChange}
          validateExpression={validateExpression}
          readOnly={readOnly}
          extensions={[
            foldService.of(() => null),
            autocompletion({ override: [] }),
            foldGutter({ openText: '', closedText: '' }),
          ]}
        />
      </div>
      <div className="condition-designer-overlay-actions d-flex justify-content-end">
        <Button
          variant="secondary"
          className="condition-designer-overlay-secondary-button"
          onClick={() => SwalAlert.close()}
        >
          {readOnly ? t('Close') : t('Cancel')}
        </Button>
        {!readOnly && (
          <Button
            variant="primary"
            className="condition-designer-overlay-primary-button"
            disabled={isValidRelevanceValue(cleanContent, question)}
            onClick={() => handleApplyClick()}
          >
            {t('Apply')}
          </Button>
        )}
      </div>
    </div>
  )
}

/**
 * Opens the popup to edit a question's condition expression.
 * @param {Object} props The popup's properties, see ExpressionScriptEditorOverlay.
 * @returns {void}
 */
export const showExpressionScriptEditorPopup = (props) => {
  showConditionPopup({
    html: <ExpressionScriptEditorOverlay {...props} />,
    showCloseButton: false,
    width: '1156px',
  })
}
