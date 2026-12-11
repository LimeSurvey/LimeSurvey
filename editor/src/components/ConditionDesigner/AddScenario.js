import React from 'react'

import { Button } from 'components'
import { AddIcon } from 'components/icons'
import { useAppState } from 'hooks'
import { STATES } from 'helpers'

/**
 * Renders the condition designer heading with the button to add a scenario.
 * The button is hidden for users without the content create permission.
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
          {/* Adding is hidden, not disabled, without the permission */}
          {hasCreatePermission && (
            <div className="d-flex align-items-center">
              <Button
                variant="secondary"
                className="add-condition-button d-flex align-items-center justify-content-center"
                onClick={() => onShowPanel(null, true)}
                ariaLabel={t('New logic')}
              >
                <AddIcon className="text-white fill-current" />
              </Button>
              <span className="d-inline fw-bolder" aria-hidden="true">
                {t('New logic')}
              </span>
            </div>
          )}
        </div>
      </div>
    </>
  )
}
