import React from 'react'
import { Card } from 'react-bootstrap'
import { PlusLg } from 'react-bootstrap-icons'

import { getSiteUrl, STATES } from 'helpers'
import { useAppState } from 'hooks'

/**
 * Renders the card that leads to the survey's participant list. It is hidden
 * without a right the participant list page accepts.
 * @param {Object} props Component properties.
 * @param {string|number} props.surveyId The survey's id.
 * @returns {?JSX.Element} The card, or nothing without permission.
 */
export const ParticipantsListCard = ({ surveyId }) => {
  const [hasParticipantsAccess] = useAppState(
    STATES.HAS_PARTICIPANTS_ACCESS_PERMISSION
  )

  if (!hasParticipantsAccess) {
    return null
  }

  const handleParticipantListNav = () => {
    window.open(
      getSiteUrl(`/admin/tokens/sa/index/surveyid/${surveyId}`),
      '_self'
    )
  }

  return (
    <div className="col-md-3 d-flex align-items-stretch">
      <Card className="card h-100 w-100">
        <h5 className="med16-c">{t('Participant lists')}</h5>
        <p className="reg14 mb-5">
          {t('Setup participant lists and invite participants via email.')}
        </p>
        <span
          onClick={handleParticipantListNav}
          className="text-primary cursor-pointer med14-c"
        >
          <PlusLg className={'icon-align'} />
          {t('Create participant list')}
        </span>
      </Card>
    </div>
  )
}
