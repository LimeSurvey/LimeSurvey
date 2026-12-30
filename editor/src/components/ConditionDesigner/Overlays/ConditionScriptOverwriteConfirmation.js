import { foldGutter, foldService } from '@codemirror/language'
import { autocompletion } from '@codemirror/autocomplete'

import { Button, ExpressionScriptEditor } from 'components/UIComponents'
import { SwalAlert } from 'helpers'

import { makeExpressionReadable } from '../utils'

export const ConditionScriptOverwriteConfirmation = ({
  script,
  onConfirmChanges,
  onCancelChanges = () => {},
}) => {
  return (
    <div className="condition-designer-overlay">
      <div className="condition-designer-overlay-title">
        <h2>{t('Overwriting condition from ExpressionScript')}</h2>
      </div>
      <div className="condition-designer-overlay-message">
        {t(
          'The condition created inside the builder will replace your existing condition written in ExpressionScript mode. This action cannot be undone. Do you want to apply your changes?'
        )}
      </div>
      <div className="condition-designer-overlay-message mt-3">
        <p>{t('This script will be overwritten:')}</p>

        <div className="text-start condition-designer-overlay-textarea-container mt-1">
          <ExpressionScriptEditor
            id="expression-script-editor"
            value={makeExpressionReadable(script)}
            height="150px"
            width="100%"
            className="text-start expression-script-codemirror"
            readOnly
            extensions={[
              foldService.of(() => null),
              autocompletion({ override: [] }),
              foldGutter({ openText: '', closedText: '' }),
            ]}
          />
        </div>
      </div>
      <div className="condition-designer-overlay-actions d-flex justify-content-end">
        <Button
          variant="secondary"
          className="condition-designer-overlay-secondary-button"
          onClick={() => {
            SwalAlert.close()
            onCancelChanges()
          }}
        >
          {t('Cancel')}
        </Button>
        <Button
          variant="primary"
          className="condition-designer-overlay-primary-button"
          onClick={() => {
            SwalAlert.close()
            onConfirmChanges()
          }}
        >
          {t('Save changes')}
        </Button>
      </div>
    </div>
  )
}
