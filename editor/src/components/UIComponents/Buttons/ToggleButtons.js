import classNames from 'classnames'
import { Fragment, useEffect, useId, useState } from 'react'
import { ToggleButton, ButtonGroup } from 'react-bootstrap'

import {
  getOnOffOptions,
  getTooltipMessages,
  ONOFF_BOOLEAN,
} from 'helpers/options'
import { TooltipContainer } from 'components/TooltipContainer/TooltipContainer'
import { useAreaUpdatePermission } from 'providers/PermissionArea'

import { SettingLabel, useSettingLabelIds } from '../SettingLabel/SettingLabel'

const getTwoConditions = () => getOnOffOptions(ONOFF_BOOLEAN)

const getThreeConditions = () => [
  { name: 'Yes', value: '1' },
  { name: 'Maybe', value: '0' },
  { name: 'No', value: '-1' },
]

// TODO this component will replace current ToggleButtons
export const ToggleButtons = ({
  id,
  toggleOptions,
  value = '',
  defaultValue,
  labelText,
  helpText = '',
  onOffToggle = true,
  name,
  height,
  isSecondary = false,
  onChange = () => {},
  update = () => {},
  activeDisabled = false,
  theme = 'light',
  noPermissionDisabled = false,
  noAccessDisabled = false,
  optionTextClassName = '',
  disabled,
  overlayMessage,
}) => {
  const [options, setOptions] = useState([])
  // Radios without a common name are separate tab stops and can't be changed
  // with the arrow keys
  const fallbackName = useId()
  // Groups without an id would share their inputs' ids, and a click on a
  // label would then reach the first group's radio
  const optionIdBase = `toggleButton-${id || fallbackName}`
  const settingIds = useSettingLabelIds(helpText)
  // The permission of the field's area, by default the survey content
  const hasSurveyUpdatePermission = useAreaUpdatePermission()
  const isPermissionMissing =
    (!hasSurveyUpdatePermission && noPermissionDisabled) || noAccessDisabled
  const isDisabled = disabled || activeDisabled || isPermissionMissing
  // Deactivating the survey wouldn't unlock it: A missing permission comes first
  const toolTip = overlayMessage
    ? overlayMessage
    : activeDisabled && !isPermissionMissing
      ? getTooltipMessages().ACTIVE_DISABLED
      : getTooltipMessages().NO_PERMISSION

  useEffect(() => {
    const translateOptions = (opts) => {
      return opts
    }

    if (toggleOptions) {
      setOptions(translateOptions(toggleOptions))
    } else {
      if (onOffToggle) {
        setOptions(translateOptions(getTwoConditions()))
      } else {
        setOptions(translateOptions(getThreeConditions()))
      }
    }
  }, [onOffToggle, toggleOptions])

  /**
   * Applies the clicked option, unless it is locked: The option's label
   * still gets clicks when its input is disabled.
   * @param {Object} option The clicked option.
   * @returns {void}
   */
  const handleChange = (option) => {
    if (isDisabled || option.disabled) {
      return
    }
    onChange(option.value)
    // if option.value is string like "yes", we have to pass same value to API
    update(option.value)
  }

  const isChecked = (option) =>
    value === option.value ||
    (value === undefined && option.value === false) ||
    ((value === '' || value === undefined) && defaultValue === option.value)

  return (
    <TooltipContainer tip={toolTip} showTip={isDisabled}>
      <div
        className={classNames('lime-toggle-btn-group', theme, {
          isSecondary,
        })}
      >
        {labelText && (
          <SettingLabel
            labelText={labelText}
            helpText={helpText}
            id={settingIds.labelId}
            helpId={settingIds.helpId}
          />
        )}
        <ButtonGroup
          id={id}
          aria-labelledby={labelText ? settingIds.labelId : undefined}
          aria-describedby={settingIds.describedBy}
        >
          {options.map((option, index) => (
            <Fragment key={`toggleButton-${id}-option-${index}`}>
              {option.control ?? (
                <ToggleButton
                  data-testid={`toggleButton-${id}-option-${index}`}
                  // The label is the visible button, but only the hidden input
                  // gets disabled: Lock the label for screen readers
                  aria-disabled={!!(isDisabled || option.disabled)}
                  // The radio is the tab stop and tells its state: A focusable
                  // label would be a second stop for the same option
                  tabIndex={-1}
                  id={`${optionIdBase}-option-${index}`}
                  name={name || id || labelText || fallbackName}
                  variant="outline-lime-toggle"
                  value={option.value}
                  checked={isChecked(option)}
                  // On the radio: It gets the keyboard's changes, and a click
                  // on its label too
                  onChange={() => handleChange(option)}
                  // A click on the selected option changes no radio, but is
                  // still applied, e.g. to save a value that is only shown as
                  // the default. Other clicks are left to onChange, else they
                  // would be applied twice
                  onClick={() => isChecked(option) && handleChange(option)}
                  className="toggle-button"
                  disabled={isDisabled || option.disabled}
                  type="radio"
                >
                  <div
                    style={{ height: height && height }}
                    className={`d-flex gap-2 justify-content-center align-items-center ${optionTextClassName}`}
                  >
                    {option.icon && (
                      <option.icon
                        size={24}
                        // The text colour of the button, which also follows the admin theme and the dark mode
                        color="currentColor"
                      />
                    )}
                    {option.name}
                  </div>
                </ToggleButton>
              )}
            </Fragment>
          ))}
        </ButtonGroup>
      </div>
    </TooltipContainer>
  )
}

// Shows the lock tooltip itself, so Setting doesn't add a second one
ToggleButtons.handlesLockTooltip = true
