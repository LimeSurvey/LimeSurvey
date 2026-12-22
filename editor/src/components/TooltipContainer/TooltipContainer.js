import React, { useId, useMemo } from 'react'
import { OverlayTrigger, Tooltip } from 'react-bootstrap'

/**
 * Shows a tooltip when the mouse is over its children.
 * @param {Object} props The component props.
 * @param {React.ReactNode} props.children The content with the tooltip.
 * @param {number[]} [props.offset=[0, 10]] The offset of the tooltip.
 * @param {React.ReactNode} props.tip The tooltip text.
 * @param {string} [props.placement='top'] Where the tooltip opens.
 * @param {boolean} [props.showTip=true] Whether the tooltip is shown.
 * @param {string} [props.tooltipClassName=''] The class of the tooltip.
 * @param {string} [props.as='span'] The element around the children: A div
 *   for block content, e.g. a row that takes no mouse events itself.
 * @returns {JSX.Element} The children with the tooltip.
 */
export const TooltipContainer = ({
  children,
  offset = [0, 10],
  tip,
  placement = 'top',
  showTip = true,
  tooltipClassName = '',
  as: Wrapper = 'span',
}) => {
  const id = useId()
  const overlay = useMemo(
    () => (
      <Tooltip id={`tooltip-${id}`} className={tooltipClassName}>
        {tip}
      </Tooltip>
    ),
    [tip, tooltipClassName]
  )

  return (
    <OverlayTrigger
      placement={placement}
      offset={offset}
      overlay={showTip && tip ? overlay : <></>}
    >
      <Wrapper>{children}</Wrapper>
    </OverlayTrigger>
  )
}
