import { useEffect, useRef, useState } from 'react'
import { Form } from 'react-bootstrap'
import { Calendar3 } from 'react-bootstrap-icons'

import { Input } from '../Input/Input'

const DATE_PATTERN = /^\d{4}-\d{2}-\d{2}$/

// date_min/date_max hold a year, a date, a textual datetime or an expression, so the stored value is shown as text
export const DateLimitInput = ({
  value = '',
  update = () => {},
  validateExpression,
  validationDelay = 400,
  helpText,
  id = '',
  activeDisabled = false,
  noPermissionDisabled = false,
  hasSurveyUpdatePermission = true,
  ...props
}) => {
  const pickerRef = useRef(null)
  const [diagnostics, setDiagnostics] = useState([])
  const isDisabled =
    activeDisabled || (noPermissionDisabled && !hasSurveyUpdatePermission)

  useEffect(() => {
    setDiagnostics([])
    if (!validateExpression || !value?.trim()) return undefined

    const abortController = new AbortController()
    const timeout = window.setTimeout(async () => {
      try {
        const result = await validateExpression(value, abortController.signal, {
          dateLimit: true,
        })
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
  }, [validateExpression, validationDelay, value])

  const openPicker = () => {
    const picker = pickerRef.current
    if (!picker) return
    picker.value = DATE_PATTERN.test(value?.trim() ?? '') ? value.trim() : ''
    try {
      picker.showPicker()
    } catch {
      picker.click()
    }
  }

  return (
    <div className="date-limit-input position-relative">
      <Input
        {...props}
        id={id}
        value={value}
        update={update}
        placeholder={t('YYYY-MM-DD, year or expression')}
        activeDisabled={activeDisabled}
        noPermissionDisabled={noPermissionDisabled}
        Icon={
          <button
            type="button"
            className="btn btn-link p-0 border-0"
            onClick={openPicker}
            disabled={isDisabled}
            aria-label={t('Pick a date')}
            data-testid={id ? `${id}-calendar` : undefined}
          >
            <Calendar3 size={14} />
          </button>
        }
      />
      <input
        ref={pickerRef}
        type="date"
        tabIndex={-1}
        aria-hidden="true"
        className="position-absolute opacity-0 pe-none"
        style={{ width: 0, height: 0 }}
        onChange={(event) => event.target.value && update(event.target.value)}
      />
      <div aria-live="polite">
        {diagnostics.map((diagnostic, index) => (
          <Form.Text
            key={index}
            className={`d-block ${
              diagnostic.severity === 'error' ? 'text-danger' : 'text-warning'
            }`}
          >
            {diagnostic.message}
          </Form.Text>
        ))}
      </div>
      {helpText && (
        <Form.Text className="d-block text-muted">{helpText}</Form.Text>
      )}
    </div>
  )
}
