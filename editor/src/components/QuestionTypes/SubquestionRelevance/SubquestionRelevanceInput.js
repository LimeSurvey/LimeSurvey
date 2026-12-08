import classNames from 'classnames'
import { useParams } from 'react-router-dom'
import { format } from 'util'

import { ExpandIcon } from 'components/icons'
import { htmlPopup, RemoveHTMLTagsInString } from 'helpers'
import { useExpressionScriptValidation } from 'hooks'

import { CONDITION_POPUP_CLASS } from 'components/ConditionDesigner/utils/conditionAlertHelpers'

import {
  SUBQUESTION_RELEVANCE_TITLE_ID,
  SubquestionRelevanceOverlay,
} from './SubquestionRelevanceOverlay'

export const SubquestionRelevanceInput = ({
  questionId,
  code,
  label,
  relevance,
  onUpdate,
  className = '',
}) => {
  const { surveyId } = useParams()
  const validateExpression = useExpressionScriptValidation(surveyId, questionId)

  const plainLabel = RemoveHTMLTagsInString(label).trim()

  const openEditor = () =>
    htmlPopup({
      html: (
        <SubquestionRelevanceOverlay
          code={code}
          label={plainLabel}
          relevance={relevance}
          onApply={onUpdate}
          validateExpression={validateExpression}
        />
      ),
      showCloseButton: true,
      showConfirmButton: false,
      width: '1156px',
      popupClass: CONDITION_POPUP_CLASS,
      didOpen: (popup) => {
        popup.setAttribute('aria-labelledby', SUBQUESTION_RELEVANCE_TITLE_ID)
        popup.querySelector('.cm-content')?.focus()
      },
    })

  return (
    <div className={classNames('subquestion-relevance-container', className)}>
      <input
        className="subquestion-relevance"
        type="text"
        placeholder="1"
        autoComplete="off"
        spellCheck={false}
        aria-label={
          plainLabel
            ? format(t('Relevance equation for %s: %s'), code, plainLabel)
            : format(t('Relevance equation for %s'), code)
        }
        title={relevance || undefined}
        value={relevance ?? ''}
        onChange={(e) => onUpdate(e.target.value)}
      />
      <button
        type="button"
        className="subquestion-relevance-expand"
        aria-label={t('Expand relevance equation')}
        onClick={openEditor}
      >
        <ExpandIcon />
      </button>
    </div>
  )
}
