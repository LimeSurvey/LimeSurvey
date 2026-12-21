import { useEffect, useState } from 'react'
import { format, parse, isValid, isBefore, isAfter, startOfDay } from 'date-fns'
import { Calendar3 } from 'react-bootstrap-icons'
import classNames from 'classnames'

import { DATE_FORMAT } from 'helpers/dateRangeUtils'

const getExtraFormats = (dateFormat) =>
  dateFormat === DATE_FORMAT ? ['P', 'yyyy-MM-dd'] : ['yyyy-MM-dd']

const parseDate = (text, dateFormat, localeOptions) => {
  for (const pattern of [dateFormat, ...getExtraFormats(dateFormat)]) {
    const parsed = parse(text, pattern, new Date(), localeOptions)
    if (isValid(parsed)) return parsed
  }
  return new Date(NaN)
}

export const DateInput = ({
  value,
  dateFormat,
  minDate,
  maxDate,
  onCommit,
  onValidityChange = () => {},
  label,
  locale,
  onIconClick,
  iconLabel,
  isActive = false,
  readOnly = false,
}) => {
  const localeOptions = locale ? { locale } : undefined
  const formatted = value ? format(value, dateFormat, localeOptions) : ''
  const [text, setText] = useState(formatted)
  const [isInvalid, setIsInvalid] = useState(false)

  useEffect(() => {
    setText(formatted)
    setIsInvalid(false)
  }, [formatted])

  useEffect(() => {
    onValidityChange(!isInvalid)
  }, [isInvalid, onValidityChange])

  const commit = () => {
    if (text === formatted) return
    if (!text.trim()) {
      setIsInvalid(false)
      if (formatted) onCommit(undefined)
      else setText('')
      return
    }

    const parsed = parseDate(text.trim(), dateFormat, localeOptions)
    const inBounds =
      isValid(parsed) &&
      !isBefore(parsed, startOfDay(minDate)) &&
      !isAfter(parsed, maxDate)

    setIsInvalid(!inBounds)
    if (inBounds) onCommit(parsed)
  }

  return (
    <div
      className={classNames('date-range-input', {
        'is-active': isActive,
        'is-invalid': isInvalid,
      })}
    >
      <input
        type="text"
        aria-label={label}
        aria-invalid={isInvalid}
        title={isInvalid ? t('Invalid date.') : undefined}
        placeholder={t('Select a date')}
        value={text}
        {...(readOnly
          ? {
              'readOnly': true,
              'aria-haspopup': 'dialog',
              'onClick': onIconClick,
              'onKeyDown': (e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                  e.preventDefault()
                  onIconClick()
                }
              },
            }
          : {
              onChange: (e) => {
                setText(e.target.value)
                setIsInvalid(false)
              },
              onBlur: commit,
              onKeyDown: (e) => e.key === 'Enter' && commit(),
            })}
      />
      {onIconClick ? (
        <button
          type="button"
          className="date-range-input-icon"
          aria-label={iconLabel ?? t('Open calendar')}
          onClick={onIconClick}
        >
          <Calendar3 size={14} />
        </button>
      ) : (
        <span className="date-range-input-icon">
          <Calendar3 size={14} />
        </span>
      )}
    </div>
  )
}
