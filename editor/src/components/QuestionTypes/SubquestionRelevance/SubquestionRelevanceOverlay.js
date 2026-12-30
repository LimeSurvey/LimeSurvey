import { useState } from 'react'
import { foldGutter, foldService } from '@codemirror/language'
import { autocompletion } from '@codemirror/autocomplete'

import { ExpressionScriptEditor } from 'components/UIComponents/ExpressionScriptEditor/ExpressionScriptEditor'
import { Button } from 'components/UIComponents/Buttons/Button'
import { SwalAlert } from 'helpers'

export const SUBQUESTION_RELEVANCE_TITLE_ID =
  'subquestion-relevance-overlay-title'

export const SubquestionRelevanceOverlay = ({
  code,
  label,
  relevance,
  onApply,
  validateExpression,
}) => {
  const [content, setContent] = useState(relevance ?? '')
  const [beforeCode, afterCode = ''] = (
    label ? t('Relevance equation for %s: %s') : t('Relevance equation for %s')
  ).split(/%s(.*)/s)

  return (
    <div className="condition-designer-overlay subquestion-relevance-overlay">
      <div className="condition-designer-overlay-title">
        <h2 id={SUBQUESTION_RELEVANCE_TITLE_ID}>
          {beforeCode}
          <span className="subquestion-relevance-overlay-code">{code}</span>
          {afterCode.replace('%s', () => label)}
        </h2>
      </div>
      <p className="condition-designer-overlay-message">
        {t(
          'This subquestion is only shown when this equation’s condition is met. Leave “1” to always show it.'
        )}
      </p>
      <div className="text-start condition-designer-overlay-textarea-container">
        <ExpressionScriptEditor
          id="subquestion-relevance-editor"
          value={content}
          height="50vh"
          width="100%"
          className="text-start expression-script-codemirror"
          ariaLabel={t('Relevance equation')}
          onChange={setContent}
          validateExpression={validateExpression}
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
          {t('Cancel')}
        </Button>
        <Button
          variant="primary"
          className="condition-designer-overlay-primary-button"
          disabled={content.trim() === (relevance ?? '').trim()}
          onClick={() => {
            SwalAlert.close()
            onApply(content.trim())
          }}
        >
          {t('Apply')}
        </Button>
      </div>
    </div>
  )
}
