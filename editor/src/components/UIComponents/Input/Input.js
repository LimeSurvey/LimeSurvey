import { useEffect, useRef } from 'react'
import { Form } from 'react-bootstrap'

import { useFieldLock } from 'hooks/useFieldLock'

import { TooltipContainer } from '../../TooltipContainer/TooltipContainer'

// Input types whose value readOnly doesn't lock
const TYPES_WITHOUT_READ_ONLY = ['checkbox', 'radio', 'range', 'color', 'file']

export const Input = ({
  value = null,
  defaultValue = '',
  dataTestId,
  onChange = () => {},
  onBlur = () => {},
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
  max = Infinity,
  min = -Infinity,
  className = '',
  iconClassName = '',
  style = {},
  errorMessage,
  inputClass = '',
  labelClass = '',
  labelTooltip = '',
  showClassWhenValue = false,
  update = () => {},
  activeDisabled = false,
  noPermissionDisabled = false,
  noAccessDisabled = false,
  autoComplete = true,
  allowEmpty = true,
  focus,
}) => {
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
  // Locked only for a missing permission: Read-only keeps the text copyable.
  // Browsers ignore readOnly on these types, so they stay disabled
  const canBeReadOnly = !TYPES_WITHOUT_READ_ONLY.includes(type)
  const inputReadOnly = isReadOnly && canBeReadOnly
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
          <TooltipContainer tip={labelTooltip} showTip={!!labelTooltip}>
            <Form.Label className={`ui-label ${labelClass}`}>
              {labelText}
            </Form.Label>
          </TooltipContainer>
        )}
        <TooltipContainer tip={toolTip} showTip={inputLocked}>
          <Form.Control
            pattern="[A-Z0-9]+"
            disabled={inputDisabled}
            readOnly={inputReadOnly}
            id={id}
            ref={inputRef}
            data-testid={dataTestId}
            placeholder={placeholder}
            onChange={handleOnChange}
            defaultValue={defaultValue !== '' ? defaultValue : value}
            type={type}
            role={role}
            rows={rows}
            as={role}
            onBlur={handleOnBlur}
            style={{
              paddingRight: Icon && paddinRight,
              paddingLeft: leftIcons && paddingLeft,
            }}
            className={`form-control ${
              showClassWhenValue ? (value ? inputClass : '') : inputClass
            }`}
            autoComplete={autoComplete ? 1 : 0}
            autoFocus={focus}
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
