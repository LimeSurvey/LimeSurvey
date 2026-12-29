import React from 'react'
import { Button } from 'react-bootstrap'
import classNames from 'classnames'

import { TooltipContainer } from 'components/TooltipContainer/TooltipContainer'

export const ExpandCollapseAllButton = ({
  isExpanded,
  onClick,
  expandLabel,
  collapseLabel,
  testId,
}) => (
  <TooltipContainer
    tip={isExpanded ? t('Collapse all') : t('Expand all')}
    placement="left"
  >
    <Button
      variant=""
      className="p-0 d-flex btn-header-icon"
      data-testid={testId}
      aria-label={isExpanded ? collapseLabel : expandLabel}
      onClick={onClick}
    >
      <i
        className={classNames(
          'fs-5 lh-1',
          isExpanded ? 'ri-contract-up-down-line' : 'ri-expand-up-down-line'
        )}
      />
    </Button>
  </TooltipContainer>
)
