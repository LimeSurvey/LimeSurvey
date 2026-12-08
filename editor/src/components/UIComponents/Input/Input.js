import { useEffect, useRef } from 'react'
import { Form } from 'react-bootstrap'

import { useAppState } from 'hooks'
import { STATES } from 'helpers'
import { getTooltipMessages } from 'helpers/options'

import { TooltipContainer } from '../../TooltipContainer/TooltipContainer'
import { SettingLabel, useSettingLabelIds } from '../SettingLabel/SettingLabel'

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
}) => {
  const settingIds = useSettingLabelIds(helpText || labelTooltip)
  const inputId = id || settingIds.fieldId
  const inputRef = inputRefProp ? inputRefProp : useRef(null)
  const [hasSurveyUpdatePermission] = useAppState(
    STATES.HAS_SURVEY_UPDATE_PERMISSION
  )

  const permissionDisabled =
    (!hasSurveyUpdatePermission && noPermissionDisabled) || noAccessDisabled
  const inputDisabled = activeDisabled || disabled || permissionDisabled

  const toolTip = activeDisabled
    ? getTooltipMessages().ACTIVE_DISABLED
    : permissionDisabled
      ? getTooltipMessages().NO_PERMISSION
      : ''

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
        <TooltipContainer tip={toolTip} showTip={inputDisabled}>
          <Form.Control
            pattern="[A-Z0-9]+"
            disabled={inputDisabled}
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
            className={`form-control ${
              showClassWhenValue ? (value ? inputClass : '') : inputClass
            }`}
            autoComplete={autoComplete ? 1 : 0}
            autoFocus={focus}
            maxLength={maxLength}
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
