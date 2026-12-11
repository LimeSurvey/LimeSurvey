import classNames from 'classnames'
import React, { useId } from 'react'
import { Form } from 'react-bootstrap'

import { TooltipContainer } from 'components/TooltipContainer/TooltipContainer'
import { getTooltipMessages } from 'helpers'

/**
 * Renders a labelled text area with a character counter.
 * @param {Object} props Component properties.
 * @param {string} props.labelText The label of the text area.
 * @param {string} props.labelCommentText A hint shown after the label.
 * @param {string} props.value The text.
 * @param {function(string): void} props.onChange Called with the changed text.
 * @param {number} props.rows The visible rows.
 * @param {number} props.maxLength The most characters allowed.
 * @param {boolean} props.disabled Whether the text area is disabled.
 * @param {boolean} props.readOnly Whether the text is only shown: It can't be
 *   changed, but can still be selected and copied.
 * @param {string} props.overlayMessage The tooltip of a disabled or read-only
 *   text area, by default that the user has no permission.
 * @returns {JSX.Element} The text area.
 */
export const TextArea = ({
  labelText,
  labelCommentText,
  value,
  onChange = () => {},
  rows = 4,
  maxLength = 30,
  disabled = false,
  readOnly = false,
  overlayMessage,
}) => {
  // Each text area has its own id, for its label
  const id = useId()
  const toolTip = overlayMessage
    ? overlayMessage
    : getTooltipMessages().NO_PERMISSION

  return (
    <TooltipContainer
      tip={toolTip}
      showTip={disabled || readOnly}
      placement="bottom"
    >
      <div className="w-full">
        {labelText && (
          <Form.Label className="ui-label" htmlFor={id}>
            {labelText}{' '}
            {labelCommentText && (
              <span className="fw-normal ps-1">({labelCommentText})</span>
            )}
          </Form.Label>
        )}
        <div className="position-relative">
          <textarea
            id={id}
            // Read-only isn't faded: The text stays readable and selectable
            className={classNames('text-area-custom', { disabled })}
            value={value}
            onChange={(e) => onChange(e.target.value)}
            rows={rows}
            maxLength={maxLength}
            disabled={disabled}
            readOnly={readOnly}
          />
          <span className="textarea-length-text">
            {value?.length ?? 0} / {maxLength}
          </span>
        </div>
      </div>
    </TooltipContainer>
  )
}
