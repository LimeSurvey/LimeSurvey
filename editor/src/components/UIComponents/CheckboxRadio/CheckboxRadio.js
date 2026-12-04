import React, { useState } from 'react'
import { Form } from 'react-bootstrap'
import classNames from 'classnames'

import { useAppState } from '../../../hooks'
import { STATES } from '../../../helpers'
import { TooltipContainer } from '../../TooltipContainer/TooltipContainer'
import { useFieldLock } from 'hooks/useFieldLock'

export const CheckboxRadio = ({
  id,
  labelText = '',
  options = [],
  className = '',
  optionClassName = '',
  dataTestId = '',
  onChange = () => {},
  update = () => {},
  activeDisabled = false,
  noPermissionDisabled = false,
  noAccessDisabled = false,
  isCheckbox = true,
  groupName = '',
  value,
  hasReset = true,
}) => {
  const [isSurveyActive] = useAppState(STATES.IS_SURVEY_ACTIVE)
  const [optionsValues, setOptionsValues] = useState(value)
  const {
    isDisabled: disabled,
    isPermissionLocked,
    toolTip,
  } = useFieldLock({
    activeDisabled: isSurveyActive && activeDisabled,
    noPermissionDisabled,
    noAccessDisabled,
  })

  const handleOnChange = (selectedOption) => {
    const selectedOptionsValues = {
      ...optionsValues,
      [selectedOption.target.value]: selectedOption.target.checked,
    }
    setOptionsValues(selectedOptionsValues)
    onChange(selectedOptionsValues)
    update(selectedOptionsValues)
  }

  const handleReset = () => {
    if (disabled) {
      return
    }
    let falsifiedOptions = {}
    Object.keys(optionsValues).forEach((key) => {
      falsifiedOptions[key] = false
    })
    setOptionsValues(falsifiedOptions)
    onChange(falsifiedOptions)
    update(falsifiedOptions)
  }

  return (
    <div
      className={classNames(`checkbox-radio-component ${className}`)}
      data-testid={dataTestId}
    >
      {labelText && <Form.Label htmlFor="select">{labelText}</Form.Label>}
      <TooltipContainer tip={toolTip} showTip={disabled}>
        <Form
          id={id}
          className={classNames(
            `checkbox-radio-component-form ${optionClassName}`
          )}
          onChange={handleOnChange}
        >
          {options.map((option, index) => (
            <Form.Check
              disabled={disabled}
              key={`${option.value}-${index}`}
              type={isCheckbox ? 'checkbox' : 'radio'}
              id={`${option.value}-${index}`}
              name={groupName}
              label={option.label}
              value={option.value}
              checked={value[option.value]}
            />
          ))}
          {/* Users who may not change the field don't see the reset at all */}
          {hasReset && !isPermissionLocked && (
            <button
              type="button"
              className="reset"
              disabled={disabled}
              onClick={handleReset}
            >
              {t('Reset')}
            </button>
          )}
        </Form>
      </TooltipContainer>
    </div>
  )
}
