import { useEffect, useState } from 'react'
import { EditorState } from '@uiw/react-codemirror'
import { EditorView } from '@codemirror/view'
import { isTrue } from 'helpers'

import { CodeEditor } from '../ContentEditor/CodeEditor/CodeEditor'
import { SettingLabel, useSettingLabelIds } from '../SettingLabel/SettingLabel'
import {
  expressionScriptDiagnostics,
  expressionScriptExtensions,
  expressionScriptTooltips,
} from './expressionScriptExtensions'

export const ExpressionScriptEditor = ({
  id = 'expression-script-editor',
  value = '',
  update,
  onChange,
  labelText,
  helpText = '',
  height = '120px',
  width = '100%',
  className = '',
  readOnly = false,
  activeDisabled = false,
  disabled = false,
  noPermissionDisabled = false,
  noAccessDisabled = false,
  hasSurveyUpdatePermission = true,
  ariaLabel,
  extensions = [],
  validateExpression,
  validationDelay = 400,
  withoutBraces = false,
}) => {
  const isWithoutBraces = isTrue(withoutBraces)
  const [diagnostics, setDiagnostics] = useState([])
  const settingIds = useSettingLabelIds(helpText)
  const isDisabled =
    readOnly ||
    activeDisabled ||
    disabled ||
    noAccessDisabled ||
    (noPermissionDisabled && !hasSurveyUpdatePermission)
  const handleChange = (newValue) => {
    onChange?.(newValue)
    update?.(newValue)
  }

  useEffect(() => {
    setDiagnostics([])
    if (!validateExpression || !value?.trim()) return undefined

    const abortController = new AbortController()
    const timeout = window.setTimeout(async () => {
      try {
        const result = await validateExpression(
          value,
          abortController.signal,
          isWithoutBraces ? { withoutBraces: true } : undefined
        )
        if (!abortController.signal.aborted) {
          setDiagnostics(result?.diagnostics ?? [])
        }
      } catch (error) {
        if (
          !abortController.signal.aborted &&
          error?.name !== 'CanceledError' &&
          error?.name !== 'AbortError'
        ) {
          setDiagnostics([
            {
              from: 0,
              to: value.length,
              severity: 'warning',
              message: t('Expression validation is temporarily unavailable.'),
            },
          ])
        }
      }
    }, validationDelay)

    return () => {
      window.clearTimeout(timeout)
      abortController.abort()
    }
  }, [isWithoutBraces, validateExpression, validationDelay, value])

  return (
    <div className={`expression-script-editor ${className}`}>
      {labelText && (
        <SettingLabel
          labelText={labelText}
          helpText={helpText}
          as="div"
          className="ui-label mb-1"
          helpId={settingIds.helpId}
        />
      )}
      <CodeEditor
        id={id}
        value={value ?? ''}
        height={height}
        width={width}
        className="text-start expression-script-codemirror"
        onChange={handleChange}
        extensions={[
          ...expressionScriptExtensions,
          ...expressionScriptDiagnostics(diagnostics, value ?? ''),
          expressionScriptTooltips(diagnostics),
          EditorView.lineWrapping,
          EditorState.readOnly.of(isDisabled),
          EditorView.editable.of(!isDisabled),
          EditorView.contentAttributes.of({
            'aria-label': ariaLabel || labelText || t('Expression script'),
            ...(settingIds.describedBy
              ? { 'aria-describedby': settingIds.describedBy }
              : {}),
            ...(isDisabled
              ? { 'aria-disabled': 'true', 'aria-readonly': 'true' }
              : {}),
          }),
          ...extensions,
        ]}
      />
    </div>
  )
}
