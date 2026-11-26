import React from 'react'

import { Button } from 'components'
import { AddIcon } from 'components/icons'
import { useAppState } from 'hooks'
import { STATES } from 'helpers'
import { getTooltipMessages } from 'helpers/options'
import { TooltipContainer } from 'components/TooltipContainer/TooltipContainer'

/**
 * Renders the condition designer heading with the button to add a scenario.
 * The button is disabled for users without the content create permission.
 * @param {Object} props Component properties.
 * @param {Function} props.onShowPanel Opens the condition designer panel.
 * @returns {JSX.Element} The condition designer heading.
 */
export const AddScenario = ({ onShowPanel }) => {
  // A new scenario adds conditions: It needs the content create permission
  const [hasCreatePermission] = useAppState(
    STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION
  )

  return (
    <>
      <div className="mb-3">
        <hr className="mb-3" />
        <div>
          <p className="mb-3 fw-bolder">{t('Condition designer')}</p>
          <div className="d-flex align-items-center">
            <TooltipContainer
              tip={getTooltipMessages().NO_PERMISSION}
              showTip={!hasCreatePermission}
            >
              <Button
                variant="secondary"
                className="add-condition-button d-flex align-items-center justify-content-center"
                onClick={() => onShowPanel(null, true)}
                disabled={!hasCreatePermission}
                ariaLabel={t('New logic')}
              >
                <AddIcon className="text-white fill-current" />
              </Button>
            </TooltipContainer>
            <span className="d-inline fw-bolder" aria-hidden="true">
              {t('New logic')}
            </span>
          </div>
        </div>
      </div>
    </>
  )
}
