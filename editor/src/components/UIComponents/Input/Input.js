import classNames from 'classnames'
import { useEffect, useRef } from 'react'
import { Form } from 'react-bootstrap'

import { useFieldLock } from 'hooks/useFieldLock'

import { TooltipContainer } from '../../TooltipContainer/TooltipContainer'
import { SettingLabel, useSettingLabelIds } from '../SettingLabel/SettingLabel'

// Input types whose value readOnly doesn't lock
const TYPES_WITHOUT_READ_ONLY = ['checkbox', 'radio', 'range', 'color', 'file']

export const Input = ({
  value = null,
  defaultValue = '',
  dataTestId,
  onChange = () => {},
  onBlur = () => {},
  onKeyDown = () => {},
  inputRef: inputRefProp = null,
  type = 'text',
  role = 'input',
  rows = 1,
  placeholder = t('Enter here'),
  id = '',
  Icon,
  leftIcons,
  labelText,
  paddinRight = '40px',
  paddingLeft = '40px',
  disabled = false,
  readOnly = false,
  max = Infinity,
  min = -Infinity,
  className = '',
  iconClassName = '',
  style = {},
  errorMessage,
  inputClass = '',
  labelClass = '',
  labelTooltip = '',
  helpText = '',
  showClassWhenValue = false,
  update = () => {},
  activeDisabled = false,
  noPermissionDisabled = false,
  noAccessDisabled = false,
  autoComplete = true,
  allowEmpty = true,
  focus,
  maxLength,
  // Extra attributes for the input itself, e.g. aria-label or a combobox role
  ariaProps = {},
}) => {
  const settingIds = useSettingLabelIds(helpText || labelTooltip)
  const inputId = id || settingIds.fieldId
  const inputRef = inputRefProp ? inputRefProp : useRef(null)
  const {
    isDisabled: inputLocked,
    isReadOnly,
    toolTip,
  } = useFieldLock({
    activeDisabled,
    disabled,
    noPermissionDisabled,
    noAccessDisabled,
  })
  // Locked only for a missing permission, or only shown: Read-only keeps the
  // text copyable. Browsers ignore readOnly on these types, so they stay disabled
  const canBeReadOnly = !TYPES_WITHOUT_READ_ONLY.includes(type)
  const inputReadOnly =
    canBeReadOnly && (isReadOnly || (readOnly && !inputLocked))
  const inputDisabled = inputLocked && !inputReadOnly

  useEffect(() => {
    if (!inputRef?.current) {
      return
    }

    inputRef.current.value = value ?? defaultValue
  }, [inputRef, value])

  const handleOnChange = (event) => {
    const value = event.target.value

    if (value === '' && allowEmpty) {
      onChange(event)
      update(event.target.value)
    } else if (+value > max) {
      event.target.value = max
    } else if (+value < min) {
      event.target.value = min
    } else {
      event.target.value = value
    }

    onChange(event)
    update(event.target.value)
  }

  const handleOnBlur = (event) => {
    onBlur(event)
  }

  return (
    <>
      <Form.Group
        style={{
          position: Icon && 'relative',
          ...style,
        }}
        className={`qe-input-group ${className}`}
      >
        {leftIcons && typeof leftIcons === 'string' && (
          <img
            style={{ left: 0, right: '100%' }}
            src={leftIcons}
            className="qe-input-icon-left"
            alt="input icon"
          />
        )}
        {leftIcons && typeof leftIcons !== 'string' && (
          <span className="qe-input-icon-left">{leftIcons}</span>
        )}
        {labelText && (
          <SettingLabel
            labelText={labelText}
            helpText={helpText || labelTooltip}
            className={`ui-label ${labelClass}`}
            htmlFor={inputId}
            helpId={settingIds.helpId}
          />
        )}
        <TooltipContainer tip={toolTip} showTip={inputLocked}>
          <Form.Control
            pattern="[A-Z0-9]+"
            disabled={inputDisabled}
            readOnly={inputReadOnly}
            id={inputId}
            aria-describedby={settingIds.describedBy}
            ref={inputRef}
            data-testid={dataTestId}
            placeholder={placeholder}
            onChange={handleOnChange}
            defaultValue={defaultValue !== '' ? defaultValue : value}
            type={type}
            role={role}
            rows={rows}
            onKeyDown={onKeyDown}
            as={role}
            onBlur={handleOnBlur}
            style={{
              paddingRight: Icon && paddinRight,
              paddingLeft: leftIcons && paddingLeft,
            }}
            className={classNames(
              'form-control',
              showClassWhenValue ? (value ? inputClass : '') : inputClass,
              // Looks locked, though read-only keeps the text copyable
              { 'permission-locked': inputLocked && inputReadOnly }
            )}
            autoComplete={autoComplete ? 1 : 0}
            autoFocus={focus}
            maxLength={maxLength}
            {...ariaProps}
          />
        </TooltipContainer>
        {Icon && typeof Icon === 'string' && (
          <img
            src={Icon}
            className={`qe-input-icon-right ${iconClassName}`}
            alt="input icon"
          />
        )}
        {Icon && typeof Icon !== 'string' && (
          <span className={`qe-input-icon-right ${iconClassName}`}>{Icon}</span>
        )}
      </Form.Group>
      {errorMessage && (
        <div className={'text-nowrap d-block m-1'}>
          <Form.Text
            style={{ fontSize: '14px', fontWeight: '500' }}
            className="text-danger"
          >
            {errorMessage}
          </Form.Text>
        </div>
      )}
    </>
  )
}

// Shows the lock tooltip itself, so Setting doesn't add a second one
Input.handlesLockTooltip = true
