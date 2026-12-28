import { useEffect, useMemo, useRef, useState } from 'react'
import { Form } from 'react-bootstrap'
import { useTranslation } from 'react-i18next'
import Popover from '@mui/material/Popover'
import { AdapterDayjs } from '@mui/x-date-pickers/AdapterDayjs'
import { LocalizationProvider } from '@mui/x-date-pickers/LocalizationProvider'
import { DateCalendar } from '@mui/x-date-pickers/DateCalendar'

import { DateIcon } from 'components/icons'
import { dayJsHelper, getDayjsLocale } from 'helpers'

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
  const { i18n } = useTranslation()
  const adapterLocale = getDayjsLocale(i18n?.language)
  const anchorRef = useRef(null)
  const [isPickerOpen, setIsPickerOpen] = useState(false)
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

  const trimmedValue = value?.trim() ?? ''
  // A new object on every render would make the calendar jump back to the selected month
  const pickedDate = useMemo(
    () => (DATE_PATTERN.test(trimmedValue) ? dayJsHelper(trimmedValue) : null),
    [trimmedValue]
  )

  /**
   * Writes the date picked in the calendar to the setting and closes the calendar.
   *
   * @param {import('dayjs').Dayjs|null} date The date picked in the calendar
   * @param {string} selectionState MUI's selection state of the change
   * @param {string} selectedView The calendar view the change was made in
   * @returns {void}
   */
  const handlePick = (date, selectionState, selectedView) => {
    // Picking a year only switches to the day view
    if (!date?.isValid() || selectedView !== 'day') return
    update(date.format('YYYY-MM-DD'))
    setIsPickerOpen(false)
  }

  return (
    <div className="date-limit-input" ref={anchorRef}>
      <Input
        {...props}
        id={id}
        value={value}
        update={update}
        placeholder="yyyy-mm-dd"
        activeDisabled={activeDisabled}
        noPermissionDisabled={noPermissionDisabled}
        paddinRight="56px"
        iconClassName="date-limit-input-icon settings-buttons"
        Icon={
          <button
            type="button"
            className="settings-button"
            onClick={() => setIsPickerOpen(true)}
            disabled={isDisabled}
            aria-label={t('Pick a date')}
            aria-haspopup="dialog"
            aria-expanded={isPickerOpen}
            data-testid={id ? `${id}-calendar` : undefined}
          >
            <DateIcon className="fill-current" />
          </button>
        }
      />
      <Popover
        open={isPickerOpen}
        anchorEl={anchorRef.current?.querySelector('input')}
        onClose={() => setIsPickerOpen(false)}
        anchorOrigin={{ vertical: 'bottom', horizontal: 'left' }}
        transformOrigin={{ vertical: 'top', horizontal: 'left' }}
        slotProps={{
          paper: {
            'role': 'dialog',
            'aria-label': t('Pick a date'),
            'data-testid': id ? `${id}-calendar-popover` : undefined,
          },
        }}
      >
        {/* Without adapterLocale MUI builds the weeks in English but takes the weekday labels from the global dayjs locale */}
        <LocalizationProvider
          dateAdapter={AdapterDayjs}
          adapterLocale={adapterLocale}
        >
          <DateCalendar value={pickedDate} onChange={handlePick} />
        </LocalizationProvider>
      </Popover>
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
