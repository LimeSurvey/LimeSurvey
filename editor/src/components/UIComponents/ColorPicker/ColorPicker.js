import React, { useCallback, useEffect, useState, useRef } from 'react'

import { useFieldLock } from 'hooks/useFieldLock'
import { TooltipContainer } from 'components/TooltipContainer/TooltipContainer'

import { PopoverPicker } from './PopoverPicker'

/**
 * Renders a color swatch that opens a color picker, and saves the picked color debounced.
 * @param {Object} props Component properties.
 * @param {Function} props.onChange Called with the picked color.
 * @param {Function} props.update Saves the picked color.
 * @param {string} props.value The current color as hex.
 * @param {string} props.mainText The setting's title, used as the swatch's accessible name.
 * @param {boolean} props.activeDisabled Whether the picker is locked because the survey is active.
 * @param {boolean} props.disabled Whether the picker is disabled for another reason.
 * @param {boolean} props.noPermissionDisabled Whether the picker is locked without survey update permission.
 * @param {boolean} props.noAccessDisabled Whether the picker is locked because the user has no access to it.
 * @returns {JSX.Element} The color picker.
 */
const ColorPicker = ({
  onChange = () => {},
  update = () => {},
  value,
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
  const [color, setColor] = useState(value)
  const timerRef = useRef(null)

  const debounceColorUpdate = useCallback(
    (newColor) => {
      if (timerRef.current) {
        clearTimeout(timerRef.current)
      }
      timerRef.current = setTimeout(() => {
        onChange(newColor)
        update(newColor)
        timerRef.current = null
      }, 400)
    },
    [onChange, update]
  )

  const onColorChange = useCallback(
    (newColor) => {
      setColor(newColor)
      debounceColorUpdate(newColor)
    },
    [debounceColorUpdate]
  )

  useEffect(() => {
    setColor(value)
  }, [value])

  useEffect(() => {
    return () => {
      if (timerRef.current) {
        clearTimeout(timerRef.current)
        timerRef.current = null
      }
    }
  }, [])

  return (
    <TooltipContainer tip={toolTip} showTip={isDisabled && !!toolTip}>
      <PopoverPicker
        color={color}
        onChange={onColorChange}
        disabled={isDisabled}
        ariaLabel={mainText || t('Select an option')}
      />
    </TooltipContainer>
  )
}

export default ColorPicker
