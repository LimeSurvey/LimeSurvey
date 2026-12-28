import { useParams } from 'react-router-dom'
import React, { useEffect, useState } from 'react'
import classNames from 'classnames'

import {
  useAppState,
  useBuffer,
  useExpressionScriptValidation,
  useSurvey,
} from 'hooks'
import { QUESTION_RELEVANCE_DEFAULT_VALUE, STATES } from 'helpers'
import { SideBarHeader } from 'components/SideBar'
import { Button, ExpressionScriptEditor } from 'components/UIComponents'
import { ArrowLeftIcon } from 'components/icons'

import { handleConditionScriptUpdate } from './handleConditionScriptUpdate'
import {
  getConditionState,
  isValidRelevanceValue,
  runIfConditionUnchanged,
  showConditionOverwriteConfirmationOverlay,
  showUnsavedChangesOverlay,
} from '../utils'

/**
 * Renders the panel to edit the question's condition expression. Without survey
 * update permission, the expression is shown read-only.
 * @param {Object} props Component properties.
 * @param {Object} props.question The question with its condition expression.
 * @param {Function} props.onNavigateBack Closes the panel.
 * @returns {JSX.Element} The expression panel.
 */
export const ExpressionScript = ({ question, onNavigateBack = () => {} }) => {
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

  const [content, setContent] = useState(
    question?.relevance === QUESTION_RELEVANCE_DEFAULT_VALUE
      ? ''
      : (question?.relevance ?? '')
  )

  // Reset the editor when the question's condition changes, e.g. another
  // session changed it and the survey was refreshed, so "Apply" can't write
  // the old script back
  useEffect(() => {
    setContent(
      question?.relevance === QUESTION_RELEVANCE_DEFAULT_VALUE
        ? ''
        : (question?.relevance ?? '')
    )
  }, [question?.qid, question?.relevance])

  const handleApply = () => {
    handleConditionScriptUpdate(
      content,
      question.qid,
      addToBuffer,
      update,
      onNavigateBack
    )
  }

  const shouldShowUnsavedAlert = () => {
    const savedScript = (question.relevance ?? '').trim()
    if (
      content.trim() === '' &&
      savedScript === QUESTION_RELEVANCE_DEFAULT_VALUE
    )
      return false

    return savedScript !== content.trim()
  }

  const handleApplyClick = () => {
    if ((question?.scenarios ?? []).length > 0) {
      // The confirmation only applies to the scenarios it was shown for
      const shownCondition = getConditionState(question)
      showConditionOverwriteConfirmationOverlay({
        onConfirm: () =>
          runIfConditionUnchanged(question.qid, shownCondition, () =>
            handleApply(content)
          ),
        onCancel: onNavigateBack,
      })
    } else {
      handleApply(content)
    }
  }

  // The focused question was removed (e.g. its group was deleted)
  if (!question) {
    return null
  }

  return (
    <>
      <div
        className={classNames('survey-settings')}
        data-testid="condition-designer-expression-script"
        data-unapplied-changes={shouldShowUnsavedAlert()}
      >
        <SideBarHeader className="condition-designer-sidebar right-side-bar-header primary">
          <div className="d-flex gap-2 fw-bold">
            <Button
              className="d-flex align-items-center p-0"
              variant="btn bg-transparent border-0 shadow-none p-0"
              onClick={() => {
                shouldShowUnsavedAlert()
                  ? showUnsavedChangesOverlay(
                      onNavigateBack,
                      t(
                        'You are about to go back without saving your changes. Do you want to proceed?'
                      )
                    )
                  : onNavigateBack()
              }}
            >
              <ArrowLeftIcon className={`text-black`} />
            </Button>
            <span className="text-start">{t('Expression script')}</span>
          </div>
        </SideBarHeader>
      </div>

      <div className="expression-script-container">
        <div className="expression-script-header">
          <p>{t('All scenarios')}</p>
        </div>
        <div
          className="expression-script-body"
          style={{ maxWidth: '800px', margin: '0 auto' }}
        >
          <span className="expression-script-label mb-1">
            {t('Expression script')}
          </span>
          <div className="d-flex justify-content-center mb-3 px-3">
            <ExpressionScriptEditor
              id={`expression-script-panel-${question.qid}`}
              ariaLabel={t('Expression script')}
              className="expression-script-panel-editor"
              height="230px"
              onChange={setContent}
              value={content}
              validateExpression={validateExpression}
              readOnly={!hasSurveyUpdatePermission}
            />
          </div>
        </div>
      </div>

      {hasSurveyUpdatePermission && (
        <div className="p-2 m-2 d-flex justify-content-center">
          <Button
            onClick={handleApplyClick}
            variant={
              isValidRelevanceValue(content, question) ? 'secondary' : 'primary'
            }
            disabled={isValidRelevanceValue(content, question)}
          >
            {t('Apply')}
          </Button>
        </div>
      )}
    </>
  )
}
