import classNames from 'classnames'
import { DropdownIcon } from 'components/icons'
import { TooltipContainer } from 'components/TooltipContainer/TooltipContainer'
import { useClickOutside } from 'hooks'
import { useFieldLock } from 'hooks/useFieldLock'
import React, { useMemo, useRef, useState } from 'react'

const hexToChar = (hex) => String.fromCharCode(parseInt(hex, 16))

const ensureHashPrefix = (color) =>
  color && !color.startsWith('#') ? `#${color}` : color

const IconPreview = ({
  library,
  value,
  className = '',
  colorSwatch = false,
}) => {
  if (colorSwatch) {
    return (
      <span
        className={classNames('swatch', className)}
        style={{
          backgroundColor: ensureHashPrefix(value),
          marginRight: 5,
        }}
      />
    )
  }

  const iconClass = library === 'remixicon' ? 'ri-' : 'fa t'
  return (
    <i className={classNames(iconClass, 'icon-preview', className)}>
      {hexToChar(value)}
    </i>
  )
}

const ConditionalWrapper = ({ condition, wrapper, children }) =>
  condition ? wrapper(children) : children

/**
 * Renders a theme option as a swatch that opens a list of icons or colors.
 * @param {Object} props Component properties.
 * @param {Array} props.options The options to choose from.
 * @param {string} props.value The selected option's value.
 * @param {Function} props.onChange Called with the selected value.
 * @param {Function} props.update Saves the selected value.
 * @param {Object} props.setting The theme option setting, with its attribute definition.
 * @param {string} props.mainText The setting's title, used as the swatch's accessible name.
 * @param {boolean} props.activeDisabled Whether the select is locked because the survey is active.
 * @param {boolean} props.disabled Whether the select is disabled for another reason.
 * @param {boolean} props.noPermissionDisabled Whether the select is locked without survey update permission.
 * @param {boolean} props.noAccessDisabled Whether the select is locked because the user has no access to it.
 * @returns {JSX.Element} The icon select.
 */
const ThemeOptionsIconSelect = ({
  options = [],
  value = '',
  onChange = () => {},
  update = () => {},
  setting = {},
  mainText,
  activeDisabled = false,
  disabled = false,
  noPermissionDisabled = false,
  noAccessDisabled = false,
}) => {
  const { isDisabled, toolTip } = useFieldLock({
    activeDisabled,
    disabled,
    noPermissionDisabled,
    noAccessDisabled,
  })
  const customSelectRef = useRef()
  const [isOpen, toggle] = useState(false)

  const library = setting?.attribute?.library || ''
  const colorSwatch = setting?.attribute?.colorSwatch || false
  const dropdownOptionsArray = setting?.attribute?.dropdownoptionsArray

  const effectiveValue = (option) =>
    option.value === 'inherit' ? option.parentValue : option.value

  const close = () => toggle(false)
  const open = () => toggle(true)

  useClickOutside(customSelectRef, close)

  const handleSelect = (newValue) => {
    onChange(newValue)
    update(newValue)
    close()
  }

  const getHexValue = (selectedOption) => {
    if (!selectedOption) return value
    const match = dropdownOptionsArray?.optgroup[0]?.option?.find(
      (opt) => opt.value === selectedOption.label
    )
    return match ? match.attributes.hexValue : selectedOption.value
  }

  const resolveValue = (option) =>
    colorSwatch ? getHexValue(option) : option.value

  const selectedDisplayValue = useMemo(
    () =>
      colorSwatch
        ? getHexValue(
            options.find((opt) => opt.value === value || opt.label === value)
          )
        : value,
    [colorSwatch, dropdownOptionsArray, options, value]
  )

  return (
    <div className="icon-select-container">
      <TooltipContainer tip={toolTip} showTip={isDisabled && !!toolTip}>
        <button
          type="button"
          className="swatch-container"
          onClick={open}
          disabled={isDisabled}
          aria-label={mainText || t('Select an option')}
          aria-expanded={isOpen && !isDisabled}
        >
          <ConditionalWrapper
            condition={!colorSwatch}
            wrapper={(children) => (
              <span className="icon-label-padding">{children}</span>
            )}
          >
            <IconPreview
              library={library}
              value={selectedDisplayValue}
              colorSwatch={colorSwatch}
            />
          </ConditionalWrapper>
          <DropdownIcon />
        </button>
      </TooltipContainer>
      {isOpen && !isDisabled && (
        <div className="icon-select-dropdown" ref={customSelectRef}>
          {options.map((option) => (
            <div
              key={option.value}
              className={classNames('icon-select-option', {
                selected: effectiveValue(option) === value,
              })}
              onClick={() => handleSelect(option.value)}
            >
              <IconPreview
                library={library}
                className="me-2"
                colorSwatch={colorSwatch}
                value={resolveValue(option)}
              />
              <span>{option.label}</span>
            </div>
          ))}
        </div>
      )}
    </div>
  )
}

export default ThemeOptionsIconSelect
